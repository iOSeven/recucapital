@auth

<aside class="app-sidebar" id="sidebar">

    <!-- MENU -->
    <nav class="sidebar-nav">

        <a href="#" class="nav-item active">
            📊 Dashboard
        </a>

        <a href="#" class="nav-item">
            💳 Créditos
        </a>

        <div class="nav-group">
            <a href="{{ route('collections.sms.create') }}" class="nav-item {{ request()->routeIs('collections.*') ? 'active' : '' }}">
                <i class="bi bi-lightning-charge"></i>
                Cobranza inteligente
            </a>
            <div class="nav-subitems">
                <a href="{{ route('collections.sms.create') }}" class="nav-item {{ request()->routeIs('collections.sms.*') ? 'active' : '' }}">
                    <i class="bi bi-chat-left-text"></i> Envío SMS
                </a>
                <a href="{{ route('whatsapp.messages.create') }}" class="nav-item {{ request()->routeIs('whatsapp.messages.*') ? 'active' : '' }}">
                    <i class="bi bi-whatsapp"></i> WhatsApp informativo
                </a>
                <a href="{{ route('whatsapp.templates.index') }}" class="nav-item {{ request()->routeIs('whatsapp.templates.*') ? 'active' : '' }}">
                    <i class="bi bi-card-list"></i> Plantillas Meta
                </a>
                <a href="{{ route('collections.messages.index') }}" class="nav-item {{ request()->routeIs('collections.messages.*') ? 'active' : '' }}">
                    <i class="bi bi-card-text"></i> Administración de mensajes
                </a>
                <a href="{{ route('whatsapp.contacts.index') }}" class="nav-item {{ request()->routeIs('whatsapp.contacts.*') ? 'active' : '' }}">
                    <i class="bi bi-people"></i> Contactos y consentimientos
                </a>
            </div>
        </div>

        <a href="#" class="nav-item">
            📈 Reportes
        </a>

        <a href="#" class="nav-item">
            ⚙️ Configuración
        </a>

    </nav>

</aside>

@endauth
