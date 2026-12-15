<?php

namespace App\Jobs;

use App\Mail\ContactFormMessage;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Services\AccommodationBooking;
use App\Services\AccommodationMail;
use App\Services\WebsiteAlerts;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendWebsiteAlert implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $uniqueFor = 3600;

    public function __construct(public string $eventKey)
    {
        $this->onQueue('website-alerts');
    }

    public function uniqueId(): string
    {
        return $this->eventKey;
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(AccommodationMail $accommodationMail): void
    {
        $query = DB::table('website_alerts')->where('event_key', $this->eventKey)->where('delivery', 'pending');
        $alert = $query->first();
        if (! $alert) {
            return;
        }

        $accommodation = in_array($alert->kind, ['booking', 'quotation'], true);
        $canDeliver = $accommodation ? $accommodationMail->canDeliver()
            : (app()->environment('testing') || ! in_array(config('mail.default'), ['array', 'log'], true));
        if (! $canDeliver) {
            return;
        }
        $mailer = $accommodation ? $accommodationMail->mailer() : Mail::mailer();
        $contact = in_array($alert->kind, ['contact', 'quotation'], true) ? ContactMessage::find($alert->record_id) : null;
        if ($contact) {
            $configured = $alert->kind === 'quotation' ? AccommodationBooking::settings()['contact_email']
                : SiteSetting::where('key', 'contact_email')->value('value');
            $recipients = array_unique(array_filter([WebsiteAlerts::INBOX, $configured], fn ($address) => filter_var($address, FILTER_VALIDATE_EMAIL)));
            $mailer->to($recipients)->send(new ContactFormMessage($contact));
        } else {
            $url = WebsiteAlerts::url($alert, absolute: true);
            $extra = $alert->kind === 'booking' ? AccommodationBooking::settings()['notice_staff_email'] : null;
            $recipients = array_unique(array_filter([WebsiteAlerts::INBOX, $extra], fn ($address) => filter_var($address, FILTER_VALIDATE_EMAIL)));
            $mailer->raw("{$alert->label}\n\nOpen the admin record: {$url}", fn (Message $message) => $message
                ->to($recipients)->subject("Nasenyi · {$alert->label}"));
        }

        $query->update(['delivery' => 'sent', 'updated_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('website_alerts')->where('event_key', $this->eventKey)->where('delivery', 'pending')
            ->update(['delivery' => 'failed', 'updated_at' => now()]);
    }
}
