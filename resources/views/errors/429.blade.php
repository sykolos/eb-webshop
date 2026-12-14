@extends('layouts.v6.shop')
@section('title','Túl sok kérés')
@section('content')
<section class="v6-container v6-container--narrow v6-m14-page">
    <div class="v6-empty-state"><span class="v6-eyebrow">429</span><strong>Túl sok kérés érkezett rövid idő alatt.</strong><span>Kérjük, várj egy percet, majd próbáld újra.</span><a class="v6-button v6-button--primary" href="{{ route('home') }}">Vissza a főoldalra</a></div>
</section>
@endsection
