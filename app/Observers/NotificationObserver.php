<?php

namespace App\Observers;

use App\Models\Notification;
use App\Models\User;
use App\Notifications\PemberitahuanMail;

class NotificationObserver
{
    public function created(Notification $notification): void
    {
        $user = $notification->user;

        if (! $user instanceof User || blank($user->email)) {
            return;
        }

        $user->notify(new PemberitahuanMail(
            judul: $notification->judul,
            isi: $notification->isi,
            url: $this->targetUrl($user),
        ));
    }

    /**
     * Halaman tujuan tombol pada email, mengikuti role dan status akun.
     */
    private function targetUrl(User $user): string
    {
        if (! $user->isActive() && ! $user->isSuperAdmin()) {
            return route('status.pengajuan');
        }

        return match (true) {
            $user->isSuperAdmin() => route('admin.dashboard'),
            $user->isTourGuide() => route('guide.dashboard'),
            $user->isMitra() => route('mitra.dashboard'),
            default => route('pesanan.index'),
        };
    }
}
