<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty(['identity_number_hash', 'role'])
                || ($user->isDirty('identity_number') && $user->identity_number !== $user->getOriginal('identity_number'))) {
                $user->eids_user_code = null;
                $user->eids_identity_verified_at = null;
            }
        });
    }

    public function hasValidEidsIdentity(): bool
    {
        $code = $this->eids_user_code;

        return $this->eids_identity_verified_at !== null
            && is_string($code)
            && \Illuminate\Support\Str::isUuid($code)
            && $code !== '00000000-0000-0000-0000-000000000000';
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'title',
        'photo_path',
        'email',
        'phone',
        'phone_verified_at',
        'two_factor_enabled',
        'identity_number',
        'identity_number_hash',
        'city',
        'district',
        'neighborhood',
        'listing_limit_override',
        'featured_listing_count',
        'password',
        'role',
        'account_status',
        'eids_user_code',
        'eids_identity_verified_at',
        'last_two_factor_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'two_factor_enabled' => 'boolean',
            'password' => 'hashed',
            'role' => UserRole::class,
            'account_status' => AccountStatus::class,
            'identity_number' => 'encrypted',
            'eids_user_code' => 'encrypted',
            'eids_identity_verified_at' => 'datetime',
            'last_two_factor_at' => 'datetime',
            'listing_limit_override' => 'integer',
            'featured_listing_count' => 'integer',
            'is_admin' => 'boolean',
        ];
    }

    public function businessProfile()
    {
        return $this->hasOne(BusinessProfile::class);
    }

    public function listings()
    {
        return $this->hasMany(Listing::class);
    }

    public function createdListings()
    {
        return $this->hasMany(Listing::class, 'created_by_id');
    }

    public function consultantAssignments()
    {
        return $this->hasMany(AgentConsultant::class, 'consultant_id');
    }

    public function agentAssignments()
    {
        return $this->hasMany(AgentConsultant::class, 'agent_id');
    }

    public function agents()
    {
        return $this->belongsToMany(User::class, 'agent_consultants', 'consultant_id', 'agent_id')
            ->wherePivot('status', 'active');
    }

    public function consultants()
    {
        return $this->belongsToMany(User::class, 'agent_consultants', 'agent_id', 'consultant_id')
            ->wherePivot('status', 'active');
    }

    public function consents()
    {
        return $this->hasMany(UserConsent::class);
    }

    public function isActive(): bool
    {
        return $this->account_status === AccountStatus::ACTIVE;
    }

    /** Ziyade Emlak'a (supervisor hesabına) bağlı danışman. Pasif danışman da bağlı sayılır. */
    public function isZiyadeConsultant(): bool
    {
        return $this->role === UserRole::CONSULTANT
            && $this->consultantAssignments()
                ->where('status', 'active')
                ->whereHas('agent', fn ($query) => $query->where('role', UserRole::SUPERVISOR->value))
                ->exists();
    }

    public static function ziyadeConsultants()
    {
        return static::query()
            ->where('role', UserRole::CONSULTANT->value)
            ->whereHas('consultantAssignments', fn ($query) => $query
                ->where('status', 'active')
                ->whereHas('agent', fn ($agent) => $agent->where('role', UserRole::SUPERVISOR->value)));
    }

    /** Site sahibi admin: rolü supervisor kalır; ayrıca is_admin ile işaretlenir (formdan atanamaz). */
    public function isAdmin(): bool
    {
        return $this->role === UserRole::SUPERVISOR && (bool) $this->is_admin;
    }

    /** Ziyade Emlak işletmesinin bağlı olduğu hesap: admin (yoksa ilk supervisor). */
    public static function ziyadeBusinessAccount(): ?self
    {
        return static::query()->where('role', UserRole::SUPERVISOR->value)->where('is_admin', true)->orderBy('id')->first()
            ?? static::query()->where('role', UserRole::SUPERVISOR->value)->orderBy('id')->first();
    }

    /** Danışman bağlanabilen hesap: emlak işletmesi veya Ziyade Emlak (supervisor). */
    public function isConsultantBusiness(): bool
    {
        return in_array($this->role, [UserRole::AGENT, UserRole::SUPERVISOR], true);
    }

    /** İşletme adı: Ziyade Emlak, işletme ticari unvanı veya hesap adı. */
    public function businessDisplayName(): string
    {
        if ($this->role === UserRole::SUPERVISOR) {
            return (string) config('consultants.ziyade_name', 'Ziyade Emlak');
        }

        return $this->businessProfile?->office_name ?: (string) $this->name;
    }

    /** Danışmanın şu an aktif olarak bağlı olduğu işletme hesabı. */
    public function activeBusiness(): ?self
    {
        return $this->consultantAssignments()->where('status', 'active')->with('agent.businessProfile')->latest('assigned_at')->first()?->agent;
    }

    public function isActiveConsultantOf(int|self|null $business): bool
    {
        $businessId = $business instanceof self ? $business->id : $business;

        return $businessId !== null
            && $this->role === UserRole::CONSULTANT
            && $this->consultantAssignments()->where('agent_id', $businessId)->where('status', 'active')->exists();
    }

    /** Danışman formla açılmış ve kişi kendi telefonunu doğrulamamışsa "Üyeliği yok" sayılır (yalnız admin görür). */
    public function hasNoMembership(): bool
    {
        return $this->role === UserRole::CONSULTANT && $this->phone_verified_at === null;
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->photo_path) : null;
    }

    // Panel Erişim Kontrolü
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->isActive() || ! $this->email_verified_at) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->role === UserRole::SUPERVISOR,
            'projects' => $this->role === UserRole::SUPERVISOR,
            'portal' => in_array($this->role, [UserRole::AGENT, UserRole::CONSULTANT, UserRole::INDIVIDUAL, UserRole::SUPERVISOR], true),
            'editor' => in_array($this->role, [UserRole::EDITOR, UserRole::SUPERVISOR], true),
            default => false,
        };
    }
}
