@if(config('site.welcome_notice.enabled') && ! request()->is('adminpanel', 'adminpanel/*', 'admin', 'admin/*'))
@php($phone = collect(config('site.company.phones'))->first())
<div class="eb-welcome" data-welcome-notice data-welcome-version="{{ config('site.welcome_notice.version') }}" hidden>
    <div class="eb-welcome__backdrop" data-welcome-close></div>
    <div class="eb-welcome__dialog" role="dialog" aria-modal="true" aria-labelledby="eb-welcome-title" aria-describedby="eb-welcome-copy">
        <span class="v6-eyebrow">Új webshop</span>
        <h2 id="eb-welcome-title">Megújult az Electro Business webshop</h2>
        <div id="eb-welcome-copy">
            <p>Új külsővel és új funkciókkal várjuk. Ha az átállás miatt bármilyen hibát tapasztal, kérjük, jelezze nekünk, és elnézést kérünk az esetleges kezdeti kellemetlenségekért.</p>
            <p class="eb-welcome__contact">
                <a href="mailto:{{ config('site.company.email') }}">{{ config('site.company.email') }}</a>
                @if($phone)<span aria-hidden="true">·</span> <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">{{ $phone }}</a>@endif
            </p>
        </div>
        <button type="button" class="v6-button v6-button--primary" data-welcome-close data-welcome-ok>Rendben</button>
    </div>
</div>
@endif
