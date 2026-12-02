<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionExpirationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $customerName,
        public int $daysRemaining,
        public string $expirationDate
    ) {}

    public function envelope(): Envelope
    {
        $subject = match ($this->daysRemaining) {
            30 => 'TURITECH – Вашият абонамент изтича след 30 дни',
            7 => 'TURITECH – Остават 7 дни до изтичане на абонамента',
            1 => 'TURITECH – Вашият абонамент изтича утре',
            default => 'TURITECH – Напомняне за вашия абонамент',
        };

        return new Envelope(
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.subscriptions.expiration',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
