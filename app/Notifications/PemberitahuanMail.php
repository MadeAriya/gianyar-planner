<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PemberitahuanMail extends Notification
{
    public function __construct(
        public string $judul,
        public string $isi,
        public ?string $url = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $nama = $notifiable->nama ?? $notifiable->name ?? null;

        $mail = (new MailMessage)
            ->subject($this->judul.' — Gianyar Planner')
            ->greeting($nama ? 'Halo, '.$nama.'!' : 'Halo!')
            ->line($this->judul)
            ->line($this->isi);

        if ($this->url !== null) {
            $mail->action('Buka Gianyar Planner', $this->url);
        }

        return $mail->salutation('Salam, Tim Gianyar Planner');
    }
}
