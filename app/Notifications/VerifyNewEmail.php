<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerifyNewEmail extends Notification
{
    use Queueable;

    public function __construct(
        private readonly User $user,
        private readonly string $email,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $verificationUrl = URL::temporarySignedRoute(
            'profile.email.verify',
            now()->addMinutes(60),
            [
                'user' => $this->user->id,
                'hash' => sha1($this->email),
                'email' => $this->email,
            ],
        );

        return (new MailMessage)
            ->subject('Verifikasi Email Baru')
            ->greeting('Halo, '.$this->user->name)
            ->line('Kami menerima permintaan untuk mengganti email akun Rafly Helm POS Anda.')
            ->line('Klik tombol di bawah ini untuk memverifikasi email baru tersebut.')
            ->action('Verifikasi Email Baru', $verificationUrl)
            ->line('Jika Anda tidak meminta perubahan email, abaikan email ini.');
    }
}
