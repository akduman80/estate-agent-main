<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Pages\SahibindenImport as ImportPage;
use App\Models\AgentConsultant;
use App\Models\Listing;
use App\Models\SahibindenImportLink;
use App\Models\User;
use App\Services\SahibindenImport;
use App\Services\SahibindenImportFile;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SahibindenImportTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private SahibindenImport $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        Storage::fake('local');
        Storage::fake('public');
        Http::preventStrayRequests();
        $this->actor = User::factory()->create(['role' => UserRole::SUPERVISOR, 'account_status' => AccountStatus::ACTIVE]);
        $this->actingAs($this->actor);
        $this->service = app(SahibindenImport::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function row(array $overrides = []): array
    {
        return array_replace(['external_id' => '1234567890', 'title' => 'İzinli aktarım testi',
            'description' => 'Özgün açıklama', 'price' => '1250000.50', 'currency' => 'TRY',
            'category' => 'Daire', 'type' => 'Satılık', 'city_id' => 'Osmaniye', 'district_id' => 'Merkez',
            'neighborhood_id' => 'Yaverpaşa', 'square_meters' => '100', 'advisor' => 'Danışman A', 'photos' => [], 'features' => []], $overrides);
    }

    private function mappings(): array
    {
        return ['Danışman A' => ['owner_id' => $this->actor->id, 'advisor_id' => $this->actor->id]];
    }

    private function runImport(array $row, string $action = 'create', array $fields = [], ?array $preview = null, array $photos = []): array
    {
        return $this->service->execute([$row], $this->mappings(), [['action' => $action, 'fields' => $fields]],
            $preview ?? $this->service->preview([$row], $this->mappings(), $this->actor), $photos, $this->actor);
    }

    public function test_draft_import_ignores_security_fields_and_is_idempotent(): void
    {
        $row = $this->row(['eids_status' => 'verified', 'eids_exempt' => true, 'publication_status' => 'approved',
            'is_active' => true, 'user_id' => 999, 'approved_by' => 1]);
        $this->assertSame('created_draft', $this->runImport($row)[0]['result']);
        $listing = Listing::firstOrFail();
        $this->assertFalse($listing->is_active);
        $this->assertSame('draft', $listing->publication_status);
        $this->assertSame('pending', $listing->eids_status);
        $this->assertFalse($listing->eids_exempt);
        $this->assertNull($listing->approved_by);
        $this->assertSame($this->actor->id, $listing->user_id);
        $this->assertSame('failed', $this->runImport($row)[0]['result']);
        $this->assertSame(1, Listing::count());
        $this->assertSame(0, Listing::published()->count());
        $this->assertCount(2, Storage::disk('local')->allFiles('sahibinden-imports'));
        Http::assertNothingSent();
    }

    public function test_possible_legacy_match_blocks_creation(): void
    {
        $this->runImport($this->row());
        $other = $this->row(['external_id' => '9876543210']);
        $this->assertSame('review', $this->service->preview([$other], $this->mappings(), $this->actor)[0]['state']);
        $this->assertSame('failed', $this->runImport($other)[0]['result']);
        $this->assertSame(1, Listing::count());
    }

    public function test_extended_title_is_reviewed_but_distinct_numbered_properties_can_be_created(): void
    {
        $this->runImport($this->row(['title' => 'Merkezi konumda ferah satılık daire fırsatı']));
        $extended = $this->row(['external_id' => '9876543210', 'title' => 'Merkezi konumda ferah satılık daire fırsatı ek açıklama']);
        $this->assertSame('review', $this->service->preview([$extended], $this->mappings(), $this->actor)[0]['state']);
        $one = $this->row(['external_id' => '9876543211', 'title' => 'Rahime Hatun mahallesi 575 m2 satılık arsa', 'category' => 'Arsa']);
        $two = $this->row(['external_id' => '9876543212', 'title' => 'Rahime Hatun mahallesi 459 m2 satılık arsa', 'category' => 'Arsa']);
        $this->assertSame('created_draft', $this->runImport($one)[0]['result']);
        $this->assertSame('created_draft', $this->runImport($two)[0]['result']);
    }

    public function test_duplicate_source_rows_are_reported_and_not_inserted_twice(): void
    {
        $rows = [$this->row(), $this->row()];
        $preview = $this->service->preview($rows, $this->mappings(), $this->actor);
        $this->assertSame('duplicate', $preview[1]['state']);
        $results = $this->service->execute($rows, $this->mappings(), [['action' => 'create'], ['action' => 'create']], $preview, [], $this->actor);
        $this->assertSame(['created_draft', 'failed'], array_column($results, 'result'));
        $this->assertSame(1, Listing::count());
    }

    public function test_price_update_requires_explicit_field_selection_and_stale_preview_is_rejected(): void
    {
        $this->runImport($this->row());
        $changed = $this->row(['price' => '42', 'description' => 'Değişen açıklama']);
        $preview = $this->service->preview([$changed], $this->mappings(), $this->actor);
        $this->assertArrayHasKey('price', $preview[0]['differences']);
        $this->assertSame('updated_draft', $this->runImport($changed, 'update', ['price'], $preview)[0]['result']);
        $this->assertEquals(42, Listing::first()->price);
        $this->assertSame('Özgün açıklama', Listing::first()->description);
        $this->assertSame('failed', $this->runImport($changed, 'update', ['description'], $preview)[0]['result']);
    }

    public function test_published_listing_is_reported_but_not_changed(): void
    {
        $this->runImport($this->row());
        Listing::first()->forceFill(['publication_status' => 'approved', 'published_at' => now(), 'is_active' => true])->save();
        $before = Listing::first()->getRawOriginal();
        $this->assertSame('failed', $this->runImport($this->row(['price' => '99']), 'update', ['price'])[0]['result']);
        $this->assertSame($before, Listing::first()->getRawOriginal());
    }

    public function test_consultant_assignment_uses_existing_agent_relationship(): void
    {
        $owner = User::factory()->create(['role' => UserRole::AGENT, 'account_status' => AccountStatus::ACTIVE]);
        $advisor = User::factory()->create(['role' => UserRole::CONSULTANT, 'account_status' => AccountStatus::ACTIVE]);
        $mapping = ['Danışman A' => ['owner_id' => $owner->id, 'advisor_id' => $advisor->id]];
        $preview = $this->service->preview([$this->row()], $mapping, $this->actor);
        $this->assertNotNull($preview[0]['assignment_error']);
        AgentConsultant::create(['agent_id' => $owner->id, 'consultant_id' => $advisor->id, 'status' => 'active']);
        $preview = $this->service->preview([$this->row()], $mapping, $this->actor);
        $result = $this->service->execute([$this->row()], $mapping, [['action' => 'create']], $preview, [], $this->actor);
        $this->assertSame('created_draft', $result[0]['result']);
        $this->assertSame($owner->id, Listing::first()->user_id);
        $this->assertSame($advisor->id, Listing::first()->created_by_id);
    }

    public function test_all_photos_required_and_media_is_kept_on_public_r2_compatible_disk(): void
    {
        $row = $this->row(['photos' => ['ev.jpg']]);
        $this->assertSame('failed', $this->runImport($row)[0]['result']);
        $this->assertSame(0, Listing::count());
        $path = 'listings/images/'.$this->actor->id.'/photo.jpg';
        Storage::disk('public')->put($path, 'fixture');
        $result = $this->runImport($row, photos: ['ev.jpg' => $path]);
        $this->assertSame('created_draft', $result[0]['result']);
        $this->assertSame($path, Listing::first()->images()->first()->image_path);
        $this->assertTrue(Storage::disk('public')->exists($path));
    }

    public function test_foreign_photo_path_rolls_back_new_listing(): void
    {
        Storage::disk('public')->put('listings/images/999/foreign.jpg', 'fixture');
        $result = $this->runImport($this->row(['photos' => ['ev.jpg']]), photos: ['ev.jpg' => 'listings/images/999/foreign.jpg']);
        $this->assertSame('failed', $result[0]['result']);
        $this->assertSame(0, Listing::count());
        $this->assertTrue(Storage::disk('public')->exists('listings/images/999/foreign.jpg'));
    }

    public function test_non_supervisor_cannot_import_or_access_page(): void
    {
        $this->actor->update(['role' => UserRole::AGENT]);
        $this->assertFalse(ImportPage::canAccess());
        $this->expectException(HttpException::class);
        $this->service->preview([$this->row()], [], $this->actor);
    }

    public function test_json_csv_and_xml_preserve_turkish_text_and_photos(): void
    {
        $row = $this->row(['photos' => ['ev.jpg']]);
        $parser = app(SahibindenImportFile::class);
        $this->assertSame([$row], $parser->parse(json_encode(['listings' => [$row]]), 'json'));
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, array_keys($row), ',', '"', '');
        fputcsv($stream, array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, array_values($row)), ',', '"', '');
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        $this->assertSame([$row], $parser->parse($csv, 'csv'));
        $xml = '<listings><listing>';
        foreach ($row as $key => $value) {
            $xml .= $key === 'photos' ? '<photos><photo>ev.jpg</photo></photos>' : '<'.$key.'>'.htmlspecialchars(is_array($value) ? json_encode($value) : $value, ENT_XML1).'</'.$key.'>';
        }
        $this->assertSame([$row], $parser->parse($xml.'</listing></listings>', 'xml'));
    }

    public function test_xml_external_entities_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(SahibindenImportFile::class)->parse('<!DOCTYPE listings [<!ENTITY x SYSTEM "file:///etc/passwd">]><listings/>', 'xml');
    }

    public function test_confirmed_legacy_link_does_not_modify_existing_listing_or_images(): void
    {
        $this->runImport($this->row());
        SahibindenImportLink::query()->delete();
        $listing = Listing::first();
        $before = $listing->getRawOriginal();
        $preview = $this->service->preview([$this->row()], $this->mappings(), $this->actor);
        $this->assertSame('review', $preview[0]['state']);
        $result = $this->service->execute([$this->row()], $this->mappings(),
            [['action' => 'link', 'listing_id' => $listing->id]], $preview, [], $this->actor);
        $this->assertSame('linked_existing', $result[0]['result']);
        $this->assertSame($before, $listing->fresh()->getRawOriginal());
        $this->assertSame('common', $this->service->preview([$this->row()], $this->mappings(), $this->actor)[0]['state']);
    }

    public function test_source_link_survives_normal_listing_edit_and_raw_payload_is_private(): void
    {
        $this->runImport($this->row());
        Listing::first()->update(['title' => 'Düzenlenmiş ilan', 'extra_fields' => []]);
        $preview = $this->service->preview([$this->row()], $this->mappings(), $this->actor);
        $this->assertSame('common', $preview[0]['state']);
        $link = SahibindenImportLink::first();
        $this->assertStringNotContainsString('Özgün açıklama', $link->getRawOriginal('source_payload'));
        $this->assertArrayNotHasKey('source_payload', $link->toArray());
    }

    public function test_photo_comparison_uses_bytes_and_append_never_deletes_existing_photos(): void
    {
        $path = 'listings/images/'.$this->actor->id.'/one.jpg';
        Storage::disk('public')->put($path, 'first photo');
        $row = $this->row(['photos' => ['one.jpg']]);
        $this->runImport($row, photos: ['one.jpg' => $path]);
        $preview = $this->service->preview([$row], $this->mappings(), $this->actor, ['one.jpg' => $path]);
        $this->assertSame('Aynı içerik ve sıra (SHA-256)', $preview[0]['differences']['photos']['comparison']);
        $second = 'listings/images/'.$this->actor->id.'/two.jpg';
        Storage::disk('public')->put($second, 'second photo');
        $changed = $this->row(['photos' => ['two.jpg']]);
        $preview = $this->service->preview([$changed], $this->mappings(), $this->actor, ['two.jpg' => $second]);
        $this->assertStringContainsString('farklı', $preview[0]['differences']['photos']['comparison']);
        $this->assertSame('updated_draft', $this->runImport($changed, 'update', ['photos'], $preview, ['two.jpg' => $second])[0]['result']);
        $this->assertSame([$path, $second], Listing::first()->images()->pluck('image_path')->all());
        Storage::disk('public')->assertExists([$path, $second]);
    }

    public function test_actual_admin_route_and_navigation_are_available(): void
    {
        $this->get('/admin/sahibinden-import')->assertOk()->assertSee('Sahibinden İlan Aktarımı');
    }

    public function test_readonly_inventory_command_does_not_modify_database(): void
    {
        $this->runImport($this->row());
        $before = Listing::first()->getRawOriginal();
        $this->artisan('sahibinden:review', ['--actor' => $this->actor->id])->assertSuccessful();
        $this->assertSame($before, Listing::first()->getRawOriginal());
        $this->assertCount(1, Storage::disk('local')->allFiles('sahibinden-reviews'));
    }

    public function test_deleting_listing_retains_source_tombstone_and_does_not_block_existing_deletion(): void
    {
        $this->runImport($this->row());
        Listing::first()->delete();
        $this->assertSame(0, Listing::count());
        $this->assertNull(SahibindenImportLink::first()->listing_id);
        $this->assertSame('duplicate', $this->service->preview([$this->row()], $this->mappings(), $this->actor)[0]['state']);
    }

    public function test_page_previews_and_imports_from_server_stored_snapshot(): void
    {
        Livewire::test(ImportPage::class)
            ->fillForm(['manual' => json_encode([$this->row()]), 'permission' => true,
                'assignments' => [['source_advisor' => 'Danışman A', ...$this->mappings()['Danışman A']]]])
            ->call('prepare')->assertHasNoErrors()->assertSee('İzinli aktarım testi')
            ->set('choices', [['action' => 'create']])->call('transfer')->assertHasNoErrors()
            ->assertSet('results.0.result', 'created_draft');
        $this->assertSame(1, Listing::count());
    }

    private function officialArchive(bool $traversal = false): string
    {
        $file = UploadedFile::fake()->image('ev.jpg', 40, 30);
        $zipPath = tempnam(sys_get_temp_dir(), 'official-');
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString('ilanBilgileri_03122026.json', json_encode(['İlan Listesi' => [[
            'İlan no' => str_repeat('a', 32), 'Başlık' => 'Resmî ZIP ilanı', 'Açıklama' => 'Özgün açıklama',
            'Fiyat' => '1.250.000 TL', 'Kategoriler' => 'Emlak,Konut,Satılık,Daire',
            'Adres' => 'Osmaniye / Merkez / Yaverpaşa', 'Konum' => '37.1,36.2',
            'Özellikler' => ['m² (Brüt)' => '120', 'm² (Net)' => '100', 'Yetki Belgesi Numarası' => 'ignored'],
            'Aktif Görsel Listesi' => ['ev.jpg'], 'Video Listesi' => ['eksik.mp4'],
        ]]], JSON_UNESCAPED_UNICODE));
        $zip->addFromString('fotograflar/ev.jpg', file_get_contents($file->getRealPath()));
        if ($traversal) {
            $zip->addFromString('../unsafe.txt', 'unsafe');
        }
        $zip->close();

        return $zipPath;
    }

    public function test_official_zip_previews_privately_then_imports_all_photos_as_draft(): void
    {
        $zip = $this->officialArchive();
        try {
            $package = app(SahibindenImportFile::class)->parsePath($zip, 'zip');
        } finally {
            unlink($zip);
        }
        $row = $package['rows'][0];
        $this->assertSame(str_repeat('a', 32), $row['external_id']);
        $this->assertSame('opaque_export_id', $row['source_id_kind']);
        $this->assertEquals('1250000', $row['price']);
        $this->assertSame('Kaynakta belirtilmemiş', $row['advisor']);
        $this->assertCount(1, $row['missing_videos']);
        $this->assertArrayNotHasKey('Yetki Belgesi Numarası', $row['features']);
        $this->assertCount(0, Storage::disk('public')->allFiles());
        $mapping = [$row['advisor'] => $this->mappings()['Danışman A']];
        $preview = $this->service->preview([$row], $mapping, $this->actor, $package['photos']);
        $result = $this->service->execute([$row], $mapping, [['action' => 'create']], $preview, $package['photos'], $this->actor);
        $this->assertSame('created_draft', $result[0]['result']);
        $this->assertSame(1, Listing::first()->images()->count());
        $this->assertSame('pending', Listing::first()->eids_status);
        $this->assertFalse(Listing::first()->is_active);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_zip_traversal_is_rejected_without_public_media_writes(): void
    {
        $zip = $this->officialArchive(true);
        try {
            $this->expectException(ValidationException::class);
            app(SahibindenImportFile::class)->parsePath($zip, 'zip');
        } finally {
            unlink($zip);
            $this->assertCount(0, Storage::disk('public')->allFiles());
        }
    }

    public function test_private_photo_tampering_rolls_back_without_orphan_public_media(): void
    {
        $zip = $this->officialArchive();
        try {
            $package = app(SahibindenImportFile::class)->parsePath($zip, 'zip');
        } finally {
            unlink($zip);
        }
        $row = $package['rows'][0];
        $mapping = [$row['advisor'] => $this->mappings()['Danışman A']];
        $preview = $this->service->preview([$row], $mapping, $this->actor, $package['photos']);
        Storage::disk('local')->put($package['photos']['ev.jpg']['private_path'], 'tampered');
        $result = $this->service->execute([$row], $mapping, [['action' => 'create']], $preview, $package['photos'], $this->actor);
        $this->assertSame('failed', $result[0]['result']);
        $this->assertSame(0,Listing::count());
        $this->assertCount(0,Storage::disk('public')->allFiles());
    }
}
