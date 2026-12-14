@php
    $sample = \App\Services\HospitalityPresentation::sample($room->slug);
    $photos = \App\Services\AccommodationBooking::decode($room->images);
    $prices = \App\Services\AccommodationBooking::decode($room->prices);
    $currency = $search['currency'] ?? 'USD';
    if (!isset($prices[$currency]) && $prices) $currency = array_key_first($prices);
    $price = $room->display_price ?? $prices[$currency] ?? null;
    $params = ($dated ?? false) ? \Illuminate\Support\Arr::only($search,['check_in','check_out','adults','children','rooms','currency']) : [];
@endphp
<article class="ac-card ac-room-card">
    <a class="ac-card-photo" href="{{ route('accommodation.room', ['slug'=>$room->slug]+$params) }}" aria-label="View {{ $room->name }}">
        @if($photos)<img src="{{ $photos[0] }}" alt="{{ $room->name }}" loading="lazy" decoding="async" width="560" height="315">@else<span class="ac-photo-placeholder">Nasenyi<br>Accommodation</span>@endif
        @if($sample)<span class="ac-tag">Illustrative room</span>@elseif($room->featured)<span class="ac-tag">Featured room</span>@endif
    </a>
    <div class="ac-card-body">
        <div class="ac-room-meta"><span>{{ $room->category ?: 'Rooms and suites' }}</span>@if($dated ?? false)<span class="ac-available">Available for your dates</span>@endif</div>
        <h3>{{ $room->name }}</h3>
        <p>{{ \Illuminate\Support\Str::limit($room->description, 145) }}</p>
        <div class="ac-card-amenities"><span>Up to {{ $room->capacity }} guests</span>@foreach(array_slice(\App\Services\AccommodationBooking::decode($room->amenities),0,2) as $item)<span>{{ $item }}</span>@endforeach</div>
        @if($price !== null)<p class="ac-price">{{ \App\Services\AccommodationBooking::money($price,$currency) }} <small>{{ ($dated ?? false) ? 'average per night' : 'per night' }}</small></p>@endif
        <div class="ac-actions"><a class="ac-button ac-light" href="{{ route('accommodation.room', ['slug'=>$room->slug]+$params) }}">View details</a>
            @if($sample)<a class="ac-button" href="{{ route('accommodation.page','contact') }}">Ask about rooms</a>
            @else<a class="ac-button" href="{{ route('accommodation.booking',['room_type_id'=>$room->id]+$params) }}">Book room</a>@endif</div>
    </div>
</article>
