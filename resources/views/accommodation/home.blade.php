@php($settings = \App\Services\AccommodationBooking::settings())
<x-accommodation.layout :title="$settings['hero_title']" :intro="$settings['hero_intro']" :slides="$settings['hero_images']" :settings="$settings" :hero-home="true">
    <div class="ac-wrap ac-float-search">@include('accommodation.search')</div>
    <div id="stay">
    @foreach($settings['sections'] as $section)
        @if($section === 'rooms')
            <section class="ac-wrap ac-section ac-feature" data-ac-reveal>
                <div class="ac-feature-copy"><p class="ac-kicker">Our accommodation</p><h2>Comfort and community in Nasenyi</h2><p>Choose the space that fits your visit, from solo stays to family and group bookings.</p><a class="ac-button ac-light" href="{{ route('accommodation.rooms') }}">View rooms and suites</a></div>
                @if($featured->isEmpty())
                    <div class="ac-panel"><h3>Planning a visit?</h3><p>Room availability will appear here as rooms are published.</p><a class="ac-button" href="{{ route('accommodation.page','contact') }}">Contact the accommodation team</a></div>
                @else
                    @component('accommodation.carousel',['label'=>'featured rooms','columns'=>3,'autoplay'=>$settings['carousel_autoplay']])
                        @foreach($featured as $room)<div class="swiper-slide">@include('accommodation.room-card')</div>@endforeach
                    @endcomponent
                @endif
            </section>
        @elseif($section === 'amenities' && $settings['amenities'])
            <section class="ac-band" data-ac-reveal><div class="ac-wrap"><h2>During your stay</h2><div class="ac-tile-grid">@foreach($settings['amenities'] as $amenity)<span>{{ $amenity }}</span>@endforeach</div></div></section>
        @elseif($section === 'services')
            <section class="ac-wrap ac-section ac-service-pair" aria-label="Additional services" data-ac-reveal>
                @foreach(['transfer'=>['Airport pickup and transfers','airport-transfers','Explore airport transfers'],'meal'=>['Kosher meals','kosher-meals','Explore meal options']] as $kind=>[$name,$slug,$action])
                    @php($service = $collections[$kind]->first())
                    <article class="ac-panel ac-service-preview">
                        @if($service?->image)<img src="{{ $service->image }}" alt="" loading="lazy">@endif
                        <div><p class="ac-kicker">{{ $kind === 'transfer' ? 'Transportation' : 'Dining' }}</p><h2>{{ $name }}</h2>
                            @if($service)<p>{{ \Illuminate\Support\Str::limit($service->description,175) }}</p>@endif
                            <a class="ac-button ac-gold" href="{{ route('accommodation.page',$slug) }}">{{ $action }}</a>
                        </div>
                    </article>
                @endforeach
            </section>
        @elseif(in_array($section,['packages','experiences','gallery','testimonials','faq'],true))
            @php($kind = match($section) { 'packages'=>'package','experiences'=>'experience','testimonials'=>'testimonial',default=>$section })
            @if($collections[$kind]->isNotEmpty())
                <section class="ac-wrap ac-section" data-ac-reveal>
                    <div class="ac-section-heading"><h2>{{ match($kind) { 'package'=>'Hospitality packages','experience'=>'Community experiences','testimonial'=>'Guest testimonials','faq'=>'Frequently asked questions',default=>'Accommodation gallery' } }}</h2></div>
                    @if($kind === 'faq')
                        <div class="ac-faq">@foreach($collections[$kind] as $item)<details class="ac-panel"><summary>{{ $item->name }}</summary><p>{{ $item->description }}</p></details>@endforeach</div>
                    @else
                        @component('accommodation.carousel',['label'=>$section,'columns'=>3,'autoplay'=>$settings['carousel_autoplay']])
                            @foreach($collections[$kind] as $item)<div class="swiper-slide">@include('accommodation.item-card')</div>@endforeach
                        @endcomponent
                    @endif
                </section>
            @endif
        @endif
    @endforeach
    </div>
    @include('accommodation.cta')
</x-accommodation.layout>
