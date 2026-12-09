@if(config('site.analytics_enabled'))
<div class="eb-consent" id="eb-consent" hidden role="dialog" aria-labelledby="eb-consent-title" aria-describedby="eb-consent-copy">
    <div class="eb-consent__inner">
        <div><strong id="eb-consent-title">Mérési hozzájárulás</strong><p id="eb-consent-copy">A webshop alapműködéséhez szükséges sütik mellett csak elfogadás után rögzítünk maszkolt, első fél aktivitási eseményeket. Külső mérőszolgáltató nincs bekapcsolva.</p></div>
        <div class="eb-consent__actions"><button type="button" data-consent="declined">Elutasítom</button><button type="button" data-consent="accepted">Elfogadom</button></div>
    </div>
</div>
<button class="eb-consent-settings" type="button" data-consent-settings>Cookie beállítások</button>
@endif
