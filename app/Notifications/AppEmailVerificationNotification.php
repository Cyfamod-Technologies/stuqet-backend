<?php

namespace App\Notifications;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use App\Mail\EmailManager;
use Auth;
use App\Models\User;

class AppEmailVerificationNotification extends Notification
{
    use Queueable;

    public function __construct(private ?string $code = null, private string $purpose = 'account')
    {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return \App\Support\VerificationMail::make((string) ($this->code ?? $notifiable->verification_code), $this->purpose, $notifiable);
    }

    public function toArray($notifiable)
    {
        return [
            //
        ];
    }
}
