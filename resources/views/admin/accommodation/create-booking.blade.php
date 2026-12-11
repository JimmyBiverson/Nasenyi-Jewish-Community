@extends('admin.layout')
@section('title','New reservation')
@section('main')
    @include('admin.banner',['heading'=>'New Reservation','description'=>'Create a room hold for a walk-in or group stay.'])
    @include('admin.accommodation.styles')
    <form class="panel" method="post" action="{{ route('admin.accommodation.booking.store') }}">
        @csrf <input type="hidden" name="key" value="{{ old('key',$key) }}">
        <div class="form-grid">
            <label class="ac-admin-field">Room type<select name="room_type_id" required><option value="">Select room type</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected(old('room_type_id')==$room->id)>{{ $room->name }}</option>@endforeach</select></label>
            <label class="ac-admin-field">Currency<select name="currency">@foreach(['USD','UGX'] as $currency)<option @selected(old('currency')===$currency)>{{ $currency }}</option>@endforeach</select></label>
            @foreach(['check_in'=>['Check-in','date',null],'check_out'=>['Check-out','date',null],'rooms'=>['Rooms','number',1],'adults'=>['Adults','number',2],'children'=>['Children','number',0],'name'=>['Guest name','text',null],'email'=>['Guest email','email',null],'phone'=>['Guest phone','tel',null],'notes'=>['Staff booking notes','textarea',null]] as $field=>[$label,$type,$default])
                @include('admin.accommodation.input',['name'=>$field,'label'=>$label,'type'=>$type,'value'=>$default,'required'=>$field!=='notes','wide'=>$field==='notes'])
            @endforeach
        </div>
        <p><button>Create hold</button></p>
    </form>
@endsection
