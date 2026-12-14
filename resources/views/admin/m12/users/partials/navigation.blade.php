<nav class="v6-actions" aria-label="Partnerkezelés">
    <a class="v6-button {{ request()->routeIs('adminpanel.users') ? 'v6-button--primary' : 'v6-button--outline' }}"
        href="{{ route('adminpanel.users') }}" @if(request()->routeIs('adminpanel.users')) aria-current="page" @endif>Felhasználók</a>
    <a class="v6-button {{ request()->routeIs('adminpanel.users.create') ? 'v6-button--primary' : 'v6-button--outline' }}"
        href="{{ route('adminpanel.users.create') }}" @if(request()->routeIs('adminpanel.users.create')) aria-current="page" @endif>Létrehozás</a>
    <a class="v6-button {{ request()->routeIs('adminpanel.partner-requests') ? 'v6-button--primary' : 'v6-button--outline' }}"
        href="{{ route('adminpanel.partner-requests') }}" @if(request()->routeIs('adminpanel.partner-requests')) aria-current="page" @endif>Partnerkérelmek</a>
</nav>
