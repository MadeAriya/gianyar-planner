<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Batasi percobaan registrasi dan webhook pembayaran.
     *
     * Login dibatasi di AuthController agar hanya percobaan gagal yang dihitung.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinutes(10, 5)->by($request->ip())
                ->response(function (Request $request) {
                    $message = 'Terlalu banyak percobaan pendaftaran. Coba lagi beberapa menit lagi.';

                    return $request->expectsJson()
                        ? response()->json(['message' => $message], 429)
                        : back()->withInput()->with('error', $message);
                });
        });

        RateLimiter::for('midtrans-webhook', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });
    }
}
