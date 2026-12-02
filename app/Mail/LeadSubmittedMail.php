<?php
namespace App\Mail;

use App\Models\ContactLead; // Импортираме модела ContactLead, за да го използваме
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class LeadSubmittedMail extends Mailable
{
    use Queueable, SerializesModels;

    public $lead; // Добавяме публично свойство за lead

    /**
     * Създаване на нова инстанция на съобщението.
     *
     * @param ContactLead $lead
     * @return void
     */
    public function __construct(ContactLead $lead)
    {
        $this->lead = $lead; // Задаваме lead
    }

    /**
     * Получаване на Envelope за съобщението.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New Lead Submitted', // Тема на имейла
        );
    }

    /**
     * Определяне на съдържанието на съобщението.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.lead-submitted', // Използваме нашия Blade шаблон
            with: [
                'lead' => $this->lead, // Прехвърляме lead данни в шаблона
            ],
        );
    }

    /**
     * Получаване на прикачени файлове за съобщението.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
