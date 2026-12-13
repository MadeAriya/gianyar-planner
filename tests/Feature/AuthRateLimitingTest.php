<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthRateLimitingTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        $user = $this->createUser();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('login.process'), [
                'email' => $user->email,
                'password' => 'kata-sandi-salah',
            ])->assertSessionHas('error');
        }

        $this->post(route('login.process'), [
            'email' => $user->email,
            'password' => 'password123',
        ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Terlalu banyak percobaan masuk. Coba lagi dalam 1 menit.');

        $this->assertGuest();
    }

    public function test_login_throttle_is_scoped_per_email(): void
    {
        $blockedUser = $this->createUser();
        $otherUser = $this->createUser();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('login.process'), [
                'email' => $blockedUser->email,
                'password' => 'kata-sandi-salah',
            ]);
        }

        $this->post(route('login.process'), [
            'email' => $otherUser->email,
            'password' => 'password123',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($otherUser);
    }

    public function test_register_is_throttled_after_five_attempts(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('register.process'), $this->invalidRegistrationPayload())
                ->assertSessionHasErrors();
        }

        $this->post(route('register.process'), $this->invalidRegistrationPayload())
            ->assertRedirect()
            ->assertSessionHas('error', 'Terlalu banyak percobaan pendaftaran. Coba lagi beberapa menit lagi.');
    }

    public function test_midtrans_webhook_still_accepts_normal_retries(): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->post(route('midtrans.notification'), ['order_id' => 'ORDER-TEST'])
                ->assertForbidden();
        }
    }

    public function test_successful_logins_do_not_count_toward_the_throttle(): void
    {
        $user = $this->createUser();

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->post(route('login.process'), [
                'email' => $user->email,
                'password' => 'password123',
            ])->assertRedirect();

            $this->assertAuthenticatedAs($user);

            $this->post(route('logout'))->assertRedirect();
        }
    }

    private function createUser(): User
    {
        return User::factory()->create([
            'role' => 'user',
            'status' => 'active',
            'password' => Hash::make('password123'),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function invalidRegistrationPayload(): array
    {
        return [
            'nama' => '',
            'email' => 'bukan-email',
            'no_hp' => '',
            'password' => 'pendek',
            'password_confirmation' => 'beda',
            'role' => 'user',
        ];
    }
}
