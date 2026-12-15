<?php

namespace App\Http\Controllers;

use App\Jobs\SendAccommodationEnquiryAcknowledgement;
use App\Models\ContactMessage;
use App\Services\AccommodationBooking;
use App\Services\HospitalityPresentation;
use App\Services\WebsiteAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class AccommodationEnquiryController extends Controller
{
    public function show(string $kind, string $selection): View
    {
        $topic = $this->topics($kind)[$selection] ?? abort(404);

        return view('accommodation.enquiry', compact('kind', 'selection', 'topic'));
    }

    public function store(Request $request, string $kind, string $selection): RedirectResponse
    {
        $topic = $this->topics($kind)[$selection] ?? abort(404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'arrival' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.CarbonImmutable::today(AccommodationBooking::ZONE)->toDateString()],
            'guests' => ['required', 'integer', 'between:1,500'],
            'details' => ['nullable', 'string', 'max:2200'],
            'website' => ['prohibited'],
        ] + match ($kind) {
            'package' => [
                'duration' => ['required', 'integer', 'between:1,365'],
                'services' => ['nullable', 'array', 'max:9'],
                'services.*' => ['required', 'distinct', Rule::in(config('hospitality.journey_services'))],
            ],
            'transfer' => [
                'origin' => ['required', 'string', 'max:140'],
                'destination' => ['required', 'string', 'max:140'],
                'time' => ['nullable', 'date_format:H:i'],
                'return_date' => [$selection === 'round-trip' ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:arrival'],
                'flight' => ['nullable', 'string', 'max:40'],
                'luggage' => ['nullable', 'integer', 'between:0,500'],
            ],
            default => [],
        });

        $lines = ["Accommodation enquiry — {$topic}", "Date (EAT): {$data['arrival']}", "Guests / passengers: {$data['guests']}"];
        foreach (['phone', 'duration', 'origin', 'destination', 'time', 'return_date', 'flight', 'luggage', 'services', 'details'] as $field) {
            if (isset($data[$field])) {
                $lines[] = ucfirst(str_replace('_', ' ', $field)).': '.(is_array($data[$field]) ? implode(', ', $data[$field]) : $data[$field]);
            }
        }

        $message = ContactMessage::create(['name' => $data['name'], 'email' => $data['email'], 'message' => implode("\n", $lines)]);
        WebsiteAlerts::record('quotation', $message->id, 'submitted', 'New quotation · '.$topic);
        try {
            SendAccommodationEnquiryAcknowledgement::dispatch($message->id, $topic);
        } catch (Throwable $exception) {
            report($exception);
        }

        return to_route('accommodation.enquiry.show', compact('kind', 'selection'))
            ->with('status', 'Your request was received. The team will contact you to discuss availability and pricing.');
    }

    private function topics(string $kind): array
    {
        return match ($kind) {
            'package' => array_map(fn (array $package): string => $package['name'], HospitalityPresentation::journeys()),
            'transfer' => array_map(fn (array $service): string => $service[0], HospitalityPresentation::transport()),
            'dining' => ['meal-plan' => 'Customise Your Meal Plan', 'shabbat' => 'Join Us for Shabbat'],
            default => [],
        };
    }
}
