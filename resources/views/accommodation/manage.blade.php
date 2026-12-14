<x-accommodation.layout title="Manage My Booking" intro="Get a secure link to your reservation." :private="true">
    <div class="ac-wrap ac-section">
        @include('accommodation.errors')
        <form class="ac-panel ac-flow ac-lookup" action="{{ route('accommodation.lookup') }}" method="post">
            @csrf
            <h2>{{ match(request()->query('intent')) {'amendment'=>'Modify Reservation','cancellation'=>'Request Cancellation','refund'=>'Request Refund',default=>'Find your reservation'} }}</h2>
            <p>Open the link emailed to you and select the appropriate option under Reservation requests.</p>
            <label>Booking reference<input name="reference" value="{{ old('reference') }}" placeholder="NAS-…" required maxlength="44"></label>
            <label>Booking email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required maxlength="254"></label>
            <button type="submit" class="ac-button ac-gold">Send secure booking link</button>
            <a href="{{ route('accommodation.page','contact') }}">Contact accommodation support</a>
        </form>
    </div>
</x-accommodation.layout>
