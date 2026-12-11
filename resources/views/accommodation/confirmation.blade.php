@php
    $confirmed = in_array($booking->status,['confirmed','checked_in','checked_out','completed'],true);
    $active = in_array($booking->status,\App\Services\AccommodationBooking::ACTIVE,true);
    $balance = max(0,$booking->total_minor-$booking->paid_minor);
    $doc = fn ($type) => \Illuminate\Support\Facades\URL::temporarySignedRoute('accommodation.document',now()->addHour(),['document'=>$type,'reference'=>$booking->reference],absolute:false);
@endphp
<x-accommodation.layout :title="$confirmed?'Booking Confirmation':'Reservation Status'" intro="Review your reservation details and next steps." :private="true">
    <div class="ac-wrap ac-section">
        @include('accommodation.progress',['step'=>5])
        @include('accommodation.errors')
        <section @class(['ac-feedback ac-result','ac-result-confirmed'=>$confirmed])>
            <div aria-hidden="true" class="ac-result-icon">{{ $confirmed?'✓':'·' }}</div>
            <div><h2>{{ $confirmed ? 'Your reservation is confirmed' : (in_array($booking->status,['expired','cancelled','no_show'],true) ? \Illuminate\Support\Str::headline($booking->status).' reservation' : 'Your reservation is pending') }}</h2>
                <p>Booking reference <strong>{{ $booking->reference }}</strong></p></div>
        </section>
        <div class="ac-split ac-confirmation">
            <div class="ac-flow">
                <section class="ac-panel"><h2>Booking summary</h2>
                    <dl class="ac-breakdown"><div><dt>Guest</dt><dd>{{ $details['name'] }}</dd></div><div><dt>Email</dt><dd>{{ $details['email'] }}</dd></div>
                        <div><dt>Reservation status</dt><dd>{{ \Illuminate\Support\Str::headline($booking->status) }}</dd></div>
                        <div><dt>Payment status</dt><dd>{{ \Illuminate\Support\Str::headline($booking->payment_status) }}</dd></div>
                        <div><dt>Guests</dt><dd>{{ $booking->adults }} adults · {{ $booking->children }} children</dd></div>
                        @if($booking->check_in)<div><dt>Check-in</dt><dd>{{ $booking->check_in }} · {{ $settings['check_in_time'] }} EAT</dd></div>
                        <div><dt>Check-out</dt><dd>{{ $booking->check_out }} · {{ $settings['check_out_time'] }} EAT</dd></div>@endif
                        <div><dt>Amount paid</dt><dd>{{ \App\Services\AccommodationBooking::money($booking->paid_minor,$booking->currency) }}</dd></div>
                        <div class="ac-total"><dt>Outstanding balance</dt><dd>{{ \App\Services\AccommodationBooking::money($balance,$booking->currency) }}</dd></div>
                    </dl>
                </section>
                <section class="ac-panel"><h2>Rooms and services</h2>@include('accommodation.breakdown')
                    @foreach($quote['services'] as $service)<p>{{ $service['date'] }} · {{ $service['name'] }} @if(isset($service['direction'])) · {{ \Illuminate\Support\Str::headline($service['direction']) }} @endif</p>@endforeach
                </section>
                @if($active)
                    <section class="ac-panel"><h2>Request a change</h2>
                        <form method="post" action="{{ \App\Services\AccommodationBooking::link($booking,'accommodation.request') }}" class="ac-flow">@csrf
                            <label>Request type<select name="kind"><option value="amendment">Amend reservation</option><option value="services">Add a transfer or meals</option><option value="cancellation">Request cancellation</option></select></label>
                            <label>Details<textarea name="details" required maxlength="1500" rows="3"></textarea></label>
                            <button class="ac-button">Send request</button>
                        </form>
                    </section>
                @endif
            </div>
            <aside class="ac-aside">
                <section class="ac-panel"><h2>Manage booking</h2><div class="ac-flow">
                    <a class="ac-button ac-light" href="{{ $doc('invoice') }}">Download invoice</a>
                    @if($booking->paid_minor>0)<a class="ac-button ac-light" href="{{ $doc('receipt') }}">Download payment receipt</a>@endif
                    @if($confirmed && $booking->check_in)<a class="ac-button ac-light" href="{{ $doc('calendar') }}">Add stay to calendar</a>@endif
                    @if($active && $online && $balance)
                        <form method="post" action="{{ \App\Services\AccommodationBooking::link($booking,'accommodation.pay') }}" class="ac-flow">@csrf
                            <select name="portion" aria-label="Payment amount">@if($booking->paid_minor<$booking->deposit_minor)<option value="deposit">Pay the deposit</option>@endif<option value="balance">Pay the balance</option></select>
                            <button class="ac-button ac-gold">Continue to Pesapal</button>
                        </form>
                    @endif
                    <a href="{{ route('accommodation.page','contact') }}">Contact support</a>
                </div></section>
                <section class="ac-panel"><h2>Booking policies</h2><a href="{{ route('accommodation.page','policies') }}">Read the booking and cancellation terms</a></section>
            </aside>
        </div>
    </div>
</x-accommodation.layout>
