<?php

namespace App\Jobs;

use App\Services\AccommodationBooking;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SendAccommodationNotice implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 900;

    public function __construct(public string $eventKey)
    {
        $this->onQueue('accommodation');
    }

    public function uniqueId(): string
    {
        return $this->eventKey;
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        $notice = DB::table('accommodation_notices')->where('event_key', $this->eventKey)->first();
        if (! $notice || $notice->delivery !== 'pending') {
            return;
        }
        $settings = AccommodationBooking::settings();
        if (! $settings['notice_email'] && $notice->event !== 'booking_link') {
            DB::table('accommodation_notices')->where('id', $notice->id)->update(['delivery' => 'disabled']);

            return;
        }
        $booking = DB::table('accommodation_bookings')->where('id', $notice->booking_id)->firstOrFail();
        $label = Str::headline($notice->event);
        $custom = $settings['notice_templates'][$notice->event] ?? null;
        $subject = $custom ?: ($notice->event === 'booking_link' ? 'Access your Nasenyi reservation' : "Nasenyi Accommodation — {$label}");
        $link = rtrim((string) config('app.url'), '/').AccommodationBooking::link($booking);
        $body = "Reservation {$booking->reference}\nStatus: ".Str::headline($booking->status)."\n\nView your reservation: {$link}\n";
        Mail::raw($body, fn (Message $message) => $message->to(AccommodationBooking::guest($booking)['email'])->subject($subject));
        DB::table('accommodation_notices')->where('id', $notice->id)->update(['delivery' => 'sent', 'updated_at' => now()]);
    }

    public function failed(?\Throwable $exception): void
    {
        DB::table('accommodation_notices')->where('event_key', $this->eventKey)->where('delivery', 'pending')
            ->update(['delivery' => 'failed', 'updated_at' => now()]);
    }
}
