<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HarfzadeTest extends TestCase
{
    public function test_game_is_public_standalone_and_does_not_query_the_database(): void
    {
        DB::listen(function (): void {
            $this->fail('HARFZADE must not query the database.');
        });

        $this->get('/harfzade')
            ->assertOk()
            ->assertSee('HARFZADE')
            ->assertSee('Dinle, düşün, söyle, kazan!')
            ->assertSee('/games/harfzade/game.js', false)
            ->assertSee('name="teams" value="3"', false)
            ->assertSee('id="mic"', false)
            ->assertDontSee('eids/start', false)
            ->assertDontSee('livewire', false);
    }

    public function test_game_assets_and_host_need_no_external_scripts(): void
    {
        $view = file_get_contents(resource_path('views/games/harfzade.blade.php'));
        $this->assertStringNotContainsString('<script src="https:', $view);
        $this->assertStringNotContainsString('@vite', $view);
        foreach (['game.js', 'core.js', 'answers.js', 'dictionary.js', 'studio.js', 'studio.css', 'logo.svg', 'host.webp'] as $asset) {
            $this->assertFileExists(public_path('games/harfzade/'.$asset));
        }
        $game = file_get_contents(public_path('games/harfzade/game.js'));
        foreach (['MediaRecorder', 'sessionStorage', 'fetch(', 'XMLHttpRequest'] as $storageOrNetwork) {
            $this->assertStringNotContainsString($storageOrNetwork, $game);
        }
    }
}
