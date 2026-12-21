<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class SellerRegistrationCode extends Notification
{
    public function __construct(public string $code, public string $purpose) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return \App\Support\VerificationMail::make($this->code, $this->purpose, $notifiable);
    }
}
