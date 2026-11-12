<?php

namespace App\Notifications;

use App\Support\KontakWisma;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Pemberitahuan singkat setelah kata sandi akun diubah atau dibuat dari halaman Profil (template sama dengan AturUlangKataSandi). */
class KataSandiDiubah extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kata sandi akun Wisma Trans diubah')
            ->greeting('Halo, '.Str::before($notifiable->name, ' ').'.')
            ->line('Kata sandi akun Wisma Trans Anda baru saja diubah. Bila ini bukan Anda, segera hubungi resepsionis.')
            ->line('Resepsionis: '.KontakWisma::telepon().' (telepon atau WhatsApp).')
            ->salutation('Salam hangat, Wisma Trans');
    }
}
