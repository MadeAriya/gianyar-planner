<?php

namespace Tests\Feature;

use Tests\TestCase;

class UsageGuidePageTest extends TestCase
{
    public function test_usage_guide_page_renders_three_role_tabs(): void
    {
        $response = $this->get(route('cara-menggunakan'));

        $response->assertOk()
            ->assertSee('Cara Menggunakan Gianyar Planner')
            ->assertSee('Saya Wisatawan')
            ->assertSee('Saya Tour Guide')
            ->assertSee('Saya Penyedia Gear')
            ->assertSee('data-guide-tab="wisatawan"', false)
            ->assertSee('data-guide-tab="guide"', false)
            ->assertSee('data-guide-tab="mitra"', false)
            ->assertSee('data-guide-panel="wisatawan"', false)
            ->assertSee('data-guide-panel="guide"', false)
            ->assertSee('data-guide-panel="mitra"', false)
            ->assertSee('Atur kalender ketersediaan')
            ->assertSee('Kelola katalog gear');
    }

    public function test_landing_page_links_to_usage_guide_next_to_itinerary_button(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee(route('cara-menggunakan'), false)
            ->assertSee('Cara Menggunakan Gianyar Planner');
    }
}
