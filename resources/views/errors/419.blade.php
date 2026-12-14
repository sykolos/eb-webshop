@extends('layouts.v6.shop')
@section('title','Lejárt munkamenet')
@section('content')
<section class="v6-container v6-container--narrow v6-m14-page">
    <div class="v6-empty-state"><span class="v6-eyebrow">419</span><strong>A munkamenet lejárt.</strong><span>Biztonsági okból az űrlap túl sokáig volt nyitva. Töltsd újra az oldalt, és próbáld meg ismét.</span><a class="v6-button v6-button--primary" href="{{ route('home') }}">Vissza a főoldalra</a></div>
</section>
@endsection
