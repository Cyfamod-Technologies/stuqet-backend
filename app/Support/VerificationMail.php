<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;

class VerificationMail
{
    public static function make(string $code, string $purpose, $notifiable): MailMessage
    {
        $brand = trim((string) get_setting('website_name', config('app.name', 'Stuqet'))) ?: 'Stuqet';
        if (strcasecmp($brand, 'stuqet') === 0) $brand = 'Stuqet';
        $label = $purpose === 'password_reset' ? 'password reset' : ($purpose === 'school' ? 'school email' : 'account email');
        return (new MailMessage)->from(get_setting('mail_from_address') ?: config('mail.from.address'), get_setting('mail_from_name') ?: $brand)->subject(ucfirst($label).' verification - '.$brand)
            ->view('emails.verification_code', ['brand' => $brand, 'name' => $notifiable->name ?? null,
                'code' => $code, 'purpose' => $label, 'array' => ['content' => 'Please enter the code: '.$code]]);
    }
}
