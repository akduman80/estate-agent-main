<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoLandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_osmaniye_landing_pages_and_listing_index_are_available(): void
    {
        $this->get('/emlak/osmaniye')->assertOk();
        $this->get('/emlak/osmaniye-kadirli-satilik-daire')->assertOk();
        $this->get('/emlak/osmaniye-yanlis-adres')->assertNotFound();
        $this->get('/ilanlar')->assertOk();
    }
}
