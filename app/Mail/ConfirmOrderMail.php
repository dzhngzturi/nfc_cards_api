<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class ConfirmOrderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 30;


    public function __construct(
        public Order $order,
        public string $confirmUrl
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Потвърди поръчката си #{$this->order->id}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.orders.confirm',
            with: [
                'order' => $this->order,
                'confirmUrl' => $this->confirmUrl,
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
