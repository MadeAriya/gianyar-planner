<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItineraryAddonsTest extends TestCase
{
    use RefreshDatabase;

    public function test_selecting_a_guide_stores_it_in_the_session(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);

        $this->actingAs($user)
            ->withSession($this->addonsSession())
            ->post(route('itinerary.addons'), ['guide_id' => '42'])
            ->assertRedirect(route('itinerary.show'));

        $this->assertSame(42, session('selected_guide'));
    }

    public function test_clicking_the_selected_guide_again_clears_the_selection(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);

        $this->actingAs($user)
            ->withSession($this->addonsSession(['selected_guide' => 42]))
            ->post(route('itinerary.addons'), ['guide_id' => ''])
            ->assertRedirect(route('itinerary.show'));

        $this->assertNull(session('selected_guide'));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function addonsSession(array $extra = []): array
    {
        return array_merge([
            'itinerary' => ['durasi' => 1, 'jadwal' => []],
            'preferensi' => [],
        ], $extra);
    }
}
