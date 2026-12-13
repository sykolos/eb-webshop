@extends('layouts.v6.shop')
@section('title','Hozzáférés megtagadva')
@section('content')
<section class="v6-container v6-container--narrow v6-m14-page">
    <div class="v6-empty-state"><span class="v6-eyebrow">403</span><strong>Ehhez az oldalhoz nincs jogosultságod.</strong><span>Ha szerinted ez hiba, lépj be a megfelelő fiókkal, vagy vedd fel velünk a kapcsolatot.</span><a class="v6-button v6-button--primary" href="{{ route('home') }}">Vissza a főoldalra</a></div>
</section>
@endsection
