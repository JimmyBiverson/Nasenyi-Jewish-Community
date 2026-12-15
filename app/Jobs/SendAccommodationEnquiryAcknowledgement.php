<?php

namespace App\Jobs;

use App\Models\ContactMessage;
use App\Services\AccommodationMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;

class SendAccommodationEnquiryAcknowledgement implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public int $enquiryId, public string $topic)
    {
        $this->onQueue('accommodation');
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(AccommodationMail $mail): void
    {
        $enquiry = ContactMessage::where('channel', ContactMessage::ACCOMMODATION)->find($this->enquiryId);
        if ($enquiry === null || ! $mail->canDeliver()) {
            return;
        }

        $reference = 'Enquiry #'.$enquiry->id;
        $body = "We received your request for {$this->topic}.\n\n{$reference}\n\nThe reservations team will contact you about availability and pricing.";
        $mail->mailer()->raw($body, fn (Message $message) => $message->to($enquiry->email)
            ->subject("Nasenyi Accommodation — {$reference} received"));
    }
}
