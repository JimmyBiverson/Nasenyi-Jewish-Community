@php($settings = \App\Services\AccommodationBooking::settings())
<x-accommodation.layout :title="$title" :image="$items->first()?->image" :settings="$settings" :intro="match($page) { 'airport-transfers'=>'Plan pickup or drop-off with your visit.', 'kosher-meals'=>'Explore the meal options available during your visit.', default=>'' }">
    <div class="ac-wrap ac-section">
        @if($kind === 'faq')
            <div class="ac-faq">@forelse($items as $item)<details class="ac-panel"><summary>{{ $item->name }}</summary><p>{{ $item->description }}</p></details>@empty<p>For answers about your visit, <a href="{{ route('accommodation.page','contact') }}">contact the accommodation team</a>.</p>@endforelse</div>
        @elseif($page === 'policies')
            <div class="ac-flow"><section class="ac-panel"><h2>Booking and cancellation</h2><p class="ac-prose">{{ $settings['policy'] ?: 'Contact the team for the applicable booking and cancellation terms.' }}</p></section>
                <section class="ac-panel"><h2>Privacy</h2><p class="ac-prose">{{ $settings['privacy'] ?: 'Guest details are used to manage reservations and the services requested.' }}</p></section></div>
        @elseif($page === 'contact')
            <section class="ac-panel"><h2>Speak to the accommodation team</h2>
                @if($settings['contact_email'])<p><a href="mailto:{{ $settings['contact_email'] }}">{{ $settings['contact_email'] }}</a></p>@endif
                @if($settings['contact_phone'])<p><a href="tel:{{ preg_replace('/[^+0-9]/','',$settings['contact_phone']) }}">{{ $settings['contact_phone'] }}</a></p>@endif
                <a class="ac-button" href="{{ route('site.contact') }}">Open the community contact form</a></section>
        @else
            <div class="ac-split ac-listing">
                <section class="ac-flow"><h2>{{ match($kind) { 'transfer'=>'Available routes','meal'=>'Meal packages','package'=>'Stay packages',default=>'Photographs' } }}</h2>
                    <div class="ac-grid">@forelse($items as $item)@include('accommodation.item-card')@empty<p class="ac-panel">There are no published options here yet.</p>@endforelse</div>
                </section>
                <aside class="ac-aside"><div class="ac-panel"><h2>{{ $kind === 'meal' ? 'Book meals' : ($kind === 'transfer' ? 'Book your transfer' : 'Plan your stay') }}</h2>
                    @if(in_array($kind,['meal','transfer'],true) && $items->isNotEmpty())
                        <form class="ac-flow" action="{{ route('accommodation.booking') }}" method="get">
                            <input type="hidden" name="kind" value="{{ $kind }}"><label>Select {{ $kind === 'meal' ? 'a package' : 'a route' }}<select name="{{ $kind }}_id">@foreach($items as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select></label>
                            <label>{{ $kind === 'meal' ? 'Meal date' : 'Trip date' }}<input type="date" name="service_date" min="{{ now('Africa/Kampala')->toDateString() }}" required></label>
                            @if($kind === 'transfer')<label>Pickup time (EAT)<input type="time" name="service_time" required></label>@endif
                            <label>{{ $kind === 'transfer' ? 'Passengers' : 'Guests' }}<input type="number" name="adults" min="1" max="60" value="2" required></label><button class="ac-button ac-gold">Continue</button>
                        </form>
                    @endif
                    <p><a href="{{ route('accommodation.rooms') }}">Add services when booking a room</a></p><p><a href="{{ route('accommodation.page','contact') }}">Ask the team</a></p>
                </div></aside>
            </div>
            @if($highlights->isNotEmpty())
                <section class="ac-section"><h2>{{ $kind === 'meal' ? 'Menu highlights' : 'Transfer vehicles' }}</h2>
                @component('accommodation.carousel',['label'=>$kind === 'meal'?'menu highlights':'transfer vehicles']) @foreach($highlights as $item)<div class="swiper-slide">@include('accommodation.item-card')</div>@endforeach @endcomponent</section>
            @endif
            @if($kind === 'transfer')<section class="ac-section"><h2>How it works</h2><div class="ac-tile-grid"><span>Choose a route</span><span>Share your flight and pickup details</span><span>Review the trip and reserve</span></div></section>@endif
        @endif
    </div>
    @include('accommodation.cta')
</x-accommodation.layout>
