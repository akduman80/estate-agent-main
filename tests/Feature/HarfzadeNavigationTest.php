<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HarfzadeNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_navigation_preserves_existing_links_and_document_order(): void
    {
        Http::fake();
        Setting::updateOrCreate(['key' => 'user_documents'], ['value' => [
            ['title' => 'Kira Sözleşmesi', 'file' => 'user-documents/kira.pdf', 'is_active' => true],
        ]]);
        Setting::clearCache('user_documents');

        $response = $this->get('/');
        $response->assertOk()
            ->assertSeeInOrder(['Hediye Mağazası', 'harfzade-nav-link', 'Dokümanlar'])
            ->assertSee('ZYDEMLAK ana sayfa')
            ->assertSee(route('games.harfzade'), false)
            ->assertSee('harfzade-nav-new', false)
            ->assertSee('Ücretsiz Üye Ol')
            ->assertSee('Giriş Yap')
            ->assertSee('Ücretsiz İlan Ver')
            ->assertDontSee('/games/harfzade/game.js', false)
            ->assertDontSee('three.module.min.js', false);

        $this->assertSame(2, substr_count($response->getContent(), 'class="harfzade-nav-link"'));
    }
}
