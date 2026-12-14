@extends('pages.account')
@section('title','Partnerfiók')
@section('content')
@php
    $user = auth()->user();
    $invoice = $user->user_invoice;
    // Complete addresses first, so an empty legacy row is not what partners see first.
    $shippings = ($user->user_shipping ?? collect())->sortBy(fn ($s) => [$s->isComplete() ? 0 : 1, $s->is_default ? 0 : 1, $s->id])->values();
    $statusClass = fn (?string $status) => match ($status) {
        'kiszállítva', 'teljesítve' => 'v6-status--success',
        'függőben', 'feldolgozás' => 'v6-status--warning',
        'törölve' => 'v6-status--danger',
        default => 'v6-status--neutral',
    };
    $value = fn ($v) => filled($v) ? $v : '–';
@endphp
<div class="accounts-page account-v6-content">
    <div class="v6-container">
        <div class="row">
            <div class="col-lg-3">
                @include('pages.components.account.header')
            </div>

            <div class="col-lg-9">
                <div class="account-v6-overview">
                    <header class="account-v6-heading">
                        <span class="v6-eyebrow">Áttekintés</span>
                        <h1>Cégadatok és rendelések</h1>
                        <p>Számlázási és szállítási adatai, legutóbbi rendelései egy helyen.</p>
                    </header>

                    <div class="account-v6-cards">
                        <section class="account-v6-card" aria-labelledby="account-invoice-title">
                            <div class="account-v6-card__head">
                                <h2 id="account-invoice-title">Számlázási adatok</h2>
                                <a class="v6-button v6-button--small v6-button--outline" href="{{ route('account.modify') }}">Szerkesztés</a>
                            </div>
                            @if($invoice)
                                <dl class="account-v6-dl">
                                    <dt>Cégnév</dt><dd>{{ $value($invoice->company_name) }}</dd>
                                    <dt>Adószám</dt><dd>{{ $value($invoice->vatnumber) }}</dd>
                                    <dt>Cím</dt><dd>{{ collect([$invoice->zipcode, $invoice->city, $invoice->address])->filter()->implode(', ') ?: '–' }}</dd>
                                    <dt>Megye</dt><dd>{{ $value($invoice->state) }}</dd>
                                    <dt>Ország</dt><dd>{{ $value($invoice->country) }}</dd>
                                </dl>
                            @else
                                <p class="account-v6-muted">Még nincs megadott számlázási adat.</p>
                            @endif
                        </section>

                        <section class="account-v6-card" aria-labelledby="account-shipping-title">
                            <div class="account-v6-card__head">
                                <h2 id="account-shipping-title">Szállítási cím</h2>
                                <a class="v6-button v6-button--small v6-button--outline" href="{{ route('account.modify') }}">Szerkesztés</a>
                            </div>
                            @if($shippings->isNotEmpty())
                                @if($shippings->count() > 1)
                                    <label class="account-v6-select">
                                        <span>Cím kiválasztása ({{ $shippings->count() }} db)</span>
                                        <select id="shipping-select">
                                            @foreach($shippings as $shipping)
                                                <option value="shipping-{{ $shipping->id }}" @selected($loop->first)>{{ $shipping->isComplete() ? $shipping->zipcode.' '.$shipping->city.', '.$shipping->address : 'Hiányos cím' }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                @endif
                                @foreach($shippings as $shipping)
                                    <dl class="account-v6-dl shipping-card" id="shipping-{{ $shipping->id }}" @if(!$loop->first) hidden @endif>
                                        @unless($shipping->isComplete())
                                            <dt>Állapot</dt><dd><span class="v6-status v6-status--warning">Hiányos cím</span> Rendeléshez nem választható. <a href="{{ route('account.modify') }}">Kiegészítés</a></dd>
                                        @endunless
                                        <dt>Átvevő</dt><dd>{{ $value($shipping->receiver) }}</dd>
                                        <dt>Telefon</dt><dd>{{ $value($shipping->phone) }}</dd>
                                        <dt>Cím</dt><dd>{{ collect([$shipping->zipcode, $shipping->city, $shipping->address])->filter()->implode(', ') ?: '–' }}</dd>
                                        @if($shipping->comment)
                                            <dt>Megjegyzés</dt><dd>{{ $shipping->comment }}</dd>
                                        @endif
                                    </dl>
                                @endforeach
                            @else
                                <p class="account-v6-muted">Még nincs megadott szállítási cím.</p>
                            @endif
                        </section>
                    </div>

                    <section class="account-v6-card" aria-labelledby="account-orders-title">
                        <div class="account-v6-card__head">
                            <h2 id="account-orders-title">Legutóbbi rendelések</h2>
                            <a class="v6-button v6-button--small v6-button--outline" href="{{ route('account.orders') }}">Összes rendelés</a>
                        </div>
                        @if($recentOrders->isNotEmpty())
                            <div class="table-responsive">
                                <table class="account-v6-table account-v6-recent-orders">
                                    <thead><tr><th>Rendelésszám</th><th>Dátum</th><th>Nettó összeg</th><th>Státusz</th><th><span class="sr-only">Művelet</span></th></tr></thead>
                                    <tbody>
                                    @foreach($recentOrders as $order)
                                        <tr>
                                            <td><a class="account-v6-order-link" href="{{ route('account.details', $order->id) }}">{{ $order->displayNumber() }}</a></td>
                                            <td>{{ optional($order->created_at)->format('Y. m. d.') }}</td>
                                            <td>{{ $order->is_direct_shipping ? 'Árazatlan' : number_format($order->subtotal_net ?: $order->total, 0, ',', ' ').' Ft' }}</td>
                                            <td><span class="v6-status {{ $statusClass($order->status) }}">{{ $order->status }}</span></td>
                                            <td class="account-v6-table__action"><a href="{{ route('account.details', $order->id) }}">Részletek</a></td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <p class="account-v6-muted">Még nincs rendelés.</p>
                        @endif
                    </section>

                    <section class="account-v6-card account-v6-card--inline" aria-labelledby="account-favorites-title">
                        <div>
                            <h2 id="account-favorites-title">Kedvencek</h2>
                            <p class="account-v6-muted">Mentett termékek: <strong>{{ $favoriteProducts->count() }}</strong></p>
                        </div>
                        <a class="v6-button v6-button--small v6-button--outline" href="{{ route('account.favorites') }}">Megnyitás</a>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const select = document.getElementById('shipping-select');
        if (!select) return;
        select.addEventListener('change', function () {
            document.querySelectorAll('.shipping-card').forEach(function (card) {
                card.hidden = card.id !== select.value;
            });
        });
    });
</script>
@endsection
