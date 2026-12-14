<form id="{{ $formId ?? 'availability' }}" class="ac-panel ac-search" action="{{ $action ?? route('accommodation.rooms') }}" method="get">
    <div><h2>{{ $searchTitle ?? 'Book your accommodation' }}</h2><p>Check rooms for your dates and group.</p></div>
    @foreach(['check_in'=>'Check-in','check_out'=>'Check-out'] as $name=>$label)
        <label>{{ $label }}<input type="date" name="{{ $name }}" value="{{ old($name,$search[$name]) }}" min="{{ now('Africa/Kampala')->toDateString() }}" required></label>
    @endforeach
    @foreach(['adults'=>['Adults',1,60],'children'=>['Children',0,30],'rooms'=>['Rooms',1,12]] as $name=>[$label,$minimum,$maximum])
        <label>{{ $label }}<input type="number" name="{{ $name }}" value="{{ old($name,$search[$name]) }}" min="{{ $minimum }}" max="{{ $maximum }}" required inputmode="numeric"></label>
    @endforeach
    <label>Currency<select name="currency">@foreach(['USD','UGX'] as $currency)<option @selected($search['currency'] === $currency)>{{ $currency }}</option>@endforeach</select></label>
    @foreach(collect($search)->only(['category','amenity','min_price','max_price','view','sort','room_type_id']) as $key=>$value)
        @if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
    @endforeach
    <button type="submit" class="ac-button ac-gold">{{ $searchButton ?? 'Search availability' }}</button>
</form>
