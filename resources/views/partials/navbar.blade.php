<nav class="app-navbar">

    <!-- LEFT -->
    <div class="navbar-left">

        <!-- SIDEBAR TOGGLE -->
        @auth
        <button id="toggleSidebar" class="navbar-toggle">
            ☰
        </button>
        @endauth

        <!-- LOGO -->
        <div class="navbar-logo">

            <a href="{{ url('/') }}" class="logo-link">

                <img src="{{ asset('images/logo.png') }}" alt="Recupapital">

            </a>

        </div>

    </div>

    <!-- RIGHT -->
    <div class="navbar-right">

        @auth

            <div class="navbar-user">
                @if(isset($accessibleCompanies) && $accessibleCompanies->isNotEmpty())
                    <label class="navbar-company-select">
                        <span>Empresa</span>
                        <select id="active-company-selector" aria-label="Seleccionar empresa">
                            @unless($activeCompany)
                                <option value="" selected disabled>Selecciona empresa</option>
                            @endunless
                            @foreach($accessibleCompanies as $company)
                                <option value="{{ $company->id }}" @selected($activeCompany?->id === $company->id)>
                                    {{ $company->name }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                @endif

                <div class="user-avatar">
                    {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
                </div>

                <div class="user-info">
                    <span class="user-name">{{ Auth::user()->name }}</span>
                    <small>{{ Auth::user()->isAdmin() ? 'Administrador' : 'Usuario' }}</small>
                </div>

                <div class="user-actions">

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf

                        <button type="submit" class="lb-btn-icon" title="Cerrar sesión">
                            <i class="bi bi-box-arrow-right"></i>
                        </button>

                    </form>

                </div>

            </div>

        @endauth

        @guest
        <a href="/login" class="lb-btn lb-btn-outline">
            Iniciar sesión
        </a>
        @endguest

    </div>

</nav>

@auth
<script>
document.addEventListener('DOMContentLoaded', () => {
    const selector = document.getElementById('active-company-selector');
    selector?.addEventListener('change', () => {
        const url = new URL(window.location.href);
        url.searchParams.set('company_id', selector.value);
        window.location.assign(url);
    });
});
</script>
@endauth
