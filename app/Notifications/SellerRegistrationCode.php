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
        $label = $this->purpose === 'school' ? 'school email' : 'account email';
        return (new MailMessage)
            ->subject('Verify your '.$label.' - '.config('app.name'))
            ->line('Your '.$label.' verification code is: '.$this->code)
            ->line('This code expires in 10 minutes. Do not share it with anyone.');
    }
}
