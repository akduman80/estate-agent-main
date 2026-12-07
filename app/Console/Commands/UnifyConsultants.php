<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\AgentConsultant;
use App\Models\Listing;
use App\Models\User;
use App\Services\ConsultantMembershipService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * "Ziyade Emlak Danışmanları"nı tek "Agent Danışmanları" yapısına taşır ve kararı kullanıcıya ait
 * durumları listeler. Varsayılan prova modudur (değişiklik geri alınır); --apply ile kaydeder.
 * Silme yapmaz, hesap açmaz, ilanların sahibini/yayın durumunu/EİDS bilgisini değiştirmez.
 */
class UnifyConsultants extends Command
{
    protected $signature = 'consultants:unify {--apply : Değişiklikleri kaydet (varsayılan: prova)}';

    protected $description = 'Ziyade Emlak danışmanlarını Agent Danışmanları yapısına taşır; öncesi/sonrası sayıları ve karar listelerini verir.';

    public function handle(ConsultantMembershipService $membership): int
    {
        $admin = User::ziyadeBusinessAccount();
        if (! $admin) {
            $this->error('Supervisor (admin) hesabı bulunamadı; işlem yapılmadı.');

            return self::FAILURE;
        }
        if (! $admin->is_admin) {
            $this->warn("Uyarı: is_admin işaretli hesap yok; en eski supervisor (#{$admin->id}) Ziyade Emlak hesabı sayıldı.");
        }

        $this->info(($this->option('apply') ? 'KAYIT MODU' : 'PROVA MODU (hiçbir şey kaydedilmez)')." — Ziyade Emlak hesabı: #{$admin->id} {$admin->name} <{$admin->email}>");
        $before = $this->stats($admin);

        DB::beginTransaction();
        try {
            $moved = $this->moveSupervisorLinks($admin, $membership);
            $after = $this->stats($admin);
            $this->option('apply') ? DB::commit() : DB::rollBack();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        $this->newLine();
        $this->table(['Ölçüm', 'Önce', 'Sonra'], collect($before)->map(fn ($value, $key) => [$key, $value, $after[$key]])->values()->all());
        $this->line("Başka supervisor hesabından Ziyade Emlak hesabına taşınan bağlantı: {$moved}");

        $this->report('Üyeliği yok (telefonu doğrulanmamış, danışman formuyla açılmış) — silinmedi, sitede kalır:',
            User::query()->where('role', UserRole::CONSULTANT->value)->whereNull('phone_verified_at')->orderBy('name')->get()
                ->map(fn (User $u) => [$u->id, $u->name, $u->phone, $u->email, $u->activeBusiness()?->businessDisplayName() ?? '-']),
            ['#', 'Ad Soyad', 'Telefon', 'E-posta', 'İşletme']);

        $this->report('Birden fazla işletmeye aktif bağlı danışmanlar (bağlantılar korundu, karar sizin):',
            AgentConsultant::query()->where('status', 'active')->select('consultant_id')->groupBy('consultant_id')->havingRaw('COUNT(*) > 1')
                ->pluck('consultant_id')->map(fn ($id) => User::find($id))->filter()
                ->map(fn (User $u) => [$u->id, $u->name, $u->consultantAssignments()->where('status', 'active')->with('agent.businessProfile')->get()->map(fn ($l) => $l->agent?->businessDisplayName())->join(', ')]),
            ['#', 'Ad Soyad', 'İşletmeler']);

        $this->report('Rolü Danışman olup hiçbir işletmeye bağlı olmayan hesaplar:',
            User::query()->where('role', UserRole::CONSULTANT->value)->whereDoesntHave('consultantAssignments', fn ($q) => $q->where('status', 'active'))
                ->get()->map(fn (User $u) => [$u->id, $u->name, $u->phone]),
            ['#', 'Ad Soyad', 'Telefon']);

        $this->report('Sahipliği belirsiz ilanlar (otomatik değiştirilmedi):', $this->ambiguousListings(),
            ['İlan #', 'Başlık', 'Sahibi', 'Giren', 'Neden']);

        return self::SUCCESS;
    }

    private function moveSupervisorLinks(User $admin, ConsultantMembershipService $membership): int
    {
        $links = AgentConsultant::query()->where('status', 'active')->where('agent_id', '!=', $admin->id)
            ->whereIn('agent_id', User::query()->where('role', UserRole::SUPERVISOR->value)->select('id'))
            ->with(['agent', 'consultant'])->get();

        foreach ($links as $link) {
            AgentConsultant::updateOrCreate(
                ['agent_id' => $admin->id, 'consultant_id' => $link->consultant_id],
                ['status' => 'active', 'assigned_at' => $link->assigned_at ?? now(), 'revoked_at' => null],
            );
            $link->update(['status' => 'revoked', 'revoked_at' => now()]);
            $membership->log('migrated', $link->consultant, $admin, null, $link->agent, null, 'Önceki supervisor hesabı #'.$link->agent_id);
        }

        return $links->count();
    }

    /** @return array<string, int> */
    private function stats(User $admin): array
    {
        $active = AgentConsultant::query()->where('status', 'active');

        return [
            'Danışman rolündeki hesap' => User::query()->where('role', UserRole::CONSULTANT->value)->count(),
            'Aktif danışman bağlantısı' => (clone $active)->count(),
            'Ziyade Emlak (admin) danışmanı' => (clone $active)->where('agent_id', $admin->id)->count(),
            'Başka supervisor hesabına bağlı' => (clone $active)->where('agent_id', '!=', $admin->id)
                ->whereIn('agent_id', User::query()->where('role', UserRole::SUPERVISOR->value)->select('id'))->count(),
            'Emlak işletmesine bağlı' => (clone $active)->whereIn('agent_id', User::query()->where('role', UserRole::AGENT->value)->select('id'))->count(),
            'Fotoğraflı danışman' => User::query()->where('role', UserRole::CONSULTANT->value)->whereNotNull('photo_path')->count(),
            'Toplam ilan' => Listing::query()->count(),
            'Danışman atanmış ilan' => Listing::query()->whereNotNull('assigned_consultant_id')->count(),
            'Yayındaki ilan' => Listing::query()->where('is_active', true)->count(),
        ];
    }

    private function ambiguousListings()
    {
        return Listing::query()->with(['user', 'creator'])
            ->whereNotNull('created_by_id')->whereColumn('created_by_id', '!=', 'user_id')
            ->whereNotIn('created_by_id', User::query()->where('role', UserRole::SUPERVISOR->value)->select('id'))
            ->get()
            ->filter(fn (Listing $l) => ! AgentConsultant::query()->where('agent_id', $l->user_id)->where('consultant_id', $l->created_by_id)->exists())
            ->map(fn (Listing $l) => [$l->id, mb_strimwidth((string) $l->title, 0, 40, '…'), $l->user?->name ?? '#'.$l->user_id,
                $l->creator?->name ?? '#'.$l->created_by_id, 'Giren kişi ile ilan sahibi arasında danışman kaydı yok'])
            ->values();
    }

    private function report(string $title, $rows, array $headers): void
    {
        $this->newLine();
        $this->line($title);
        $rows = collect($rows)->values();
        $rows->isEmpty() ? $this->line('  (yok)') : $this->table($headers, $rows->all());
    }
}
