<?php

namespace Tests\Feature;

use App\Models\SiteSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_site_sections_can_be_loaded(): void
    {
        SiteSection::create([
            'page_key' => 'home',
            'key' => 'test_section',
            'title' => 'Test Section',
            'type' => 'cards',
            'content' => [
                'heading' => 'Test Heading',
            ],
            'settings' => [],
            'position' => 0,
            'is_active' => true,
        ]);

        $response = $this->getJson(
            '/api/public/site-sections?page_key=home'
        );

        $response->assertOk();

        $response->assertJsonFragment([
            'key' => 'test_section',
        ]);
    }

    public function test_public_site_sections_endpoint_is_available(): void
    {
        $response = $this->getJson(
            '/api/public/site-sections?page_key=home'
        );

        $response->assertOk();
    }
}
