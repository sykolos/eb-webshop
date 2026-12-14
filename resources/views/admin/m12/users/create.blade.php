@extends('layouts.v6.admin')

@section('title', 'Partner létrehozása')
@section('heading', 'Partner létrehozása')

@section('content')
<div class="v6-section">
    @include('admin.m12.users.partials.navigation')

    @if($errors->any())
        <div class="v6-form-error" role="alert">
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="v6-form" method="POST" action="{{ route('adminpanel.users.user_store') }}">
        @csrf
        <fieldset class="v6-fieldset">
            <legend>Partnerfiók</legend>
            <div class="v6-form-grid">
                <label>Kapcsolattartó neve<input name="name" value="{{ old('name') }}" required minlength="3" maxlength="191"></label>
                <label>E-mail-cím<input name="email" type="email" value="{{ old('email') }}" required maxlength="191"></label>
            </div>
        </fieldset>

        <fieldset class="v6-fieldset">
            <legend>Számlázási adatok</legend>
            <div class="v6-form-grid">
                <label>Cégnév<input name="invoice[company_name]" value="{{ old('invoice.company_name') }}" required maxlength="191"></label>
                <label>Adószám<input name="invoice[vatnumber]" value="{{ old('invoice.vatnumber') }}" maxlength="50"></label>
                <label>Irányítószám<input name="invoice[zipcode]" value="{{ old('invoice.zipcode') }}" maxlength="30"></label>
                <label>Település<input name="invoice[city]" value="{{ old('invoice.city') }}" maxlength="191"></label>
                <label>Utca, házszám<input name="invoice[address]" value="{{ old('invoice.address') }}" maxlength="191"></label>
                <label>Ország<input name="invoice[country]" value="{{ old('invoice.country', 'Magyarország') }}" maxlength="191"></label>
            </div>
        </fieldset>

        <p>Mentés után a partner adatlapján küldhetsz jelszó-visszaállító linket a megadott e-mail-címre.</p>
        <button class="v6-button v6-button--primary" type="submit">Partner létrehozása</button>
    </form>
</div>
@endsection
