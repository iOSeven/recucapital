@auth
@php
    $isAdmin = auth()->user()->isAdmin();
    $portfolioEnabled = $activeCompany && ($isAdmin || (
        (bool) $activeModuleAccess->get('portfolio')?->pivot?->enabled
        && (bool) $activeUserModuleAccess->get('portfolio')?->pivot?->enabled
    ));
    $whatsappEnabled = $activeCompany && ($isAdmin || (
        (bool) $activeModuleAccess->get('whatsapp')?->pivot?->enabled
        && (bool) $activeUserModuleAccess->get('whatsapp')?->pivot?->enabled
    ));
    $smsEnabled = $activeCompany && ($isAdmin || (
        (bool) $activeModuleAccess->get('sms')?->pivot?->enabled
        && (bool) $activeUserModuleAccess->get('sms')?->pivot?->enabled
    ));
    $whatsappManage = $isAdmin || (
        $whatsappEnabled
        && (bool) $activeModuleAccess->get('whatsapp')?->pivot?->normal_users_can_manage
    );
    $smsManage = $isAdmin || (
        $smsEnabled
        && (bool) $activeModuleAccess->get('sms')?->pivot?->normal_users_can_manage
    );
@endphp

<aside class="app-sidebar" id="sidebar">
    <nav class="sidebar-nav">
        <a href="{{ route('dashboard') }}" class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <i class="bi bi-house"></i> Dashboard
        </a>

        @if($portfolioEnabled || $whatsappEnabled || $smsEnabled)
            <div class="nav-group">
                <span class="nav-section-label">Módulos</span>
                <div class="nav-subitems">
                    @if($portfolioEnabled)
                        <a href="{{ route('personnel.index', ['company' => $activeCompany, 'company_id' => $activeCompany->id]) }}"
                           class="nav-item {{ request()->routeIs('personnel.*') ? 'active' : '' }}">
                            <i class="bi bi-grid-1x2"></i> Gestión de cartera
                        </a>
                    @endif

                    @if($whatsappEnabled || $smsEnabled)
                        <div class="nav-group nav-subgroup">
                            <span class="nav-section-label">Mensajería</span>
                            <div class="nav-subitems">
                                @if($whatsappEnabled)
                                    <a href="{{ route('whatsapp.messages.create', ['company_id' => $activeCompany->id]) }}"
                                       class="nav-item {{ request()->routeIs('whatsapp.messages.*') ? 'active' : '' }}">
                                        <i class="bi bi-whatsapp"></i> WhatsApp
                                    </a>
                                @endif
                                @if($smsEnabled)
                                    <a href="{{ route('collections.sms.create', ['company_id' => $activeCompany->id]) }}"
                                       class="nav-item {{ request()->routeIs('collections.sms.*') ? 'active' : '' }}">
                                        <i class="bi bi-chat-left-text"></i> SMS
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        @if($isAdmin || (($whatsappEnabled && $whatsappManage) || ($smsEnabled && $smsManage)))
            <div class="nav-group">
                <span class="nav-section-label">Administración</span>
                <div class="nav-subitems">
                    @if($isAdmin)
                        <a href="{{ route('admin.modules.index') }}" class="nav-item {{ request()->routeIs('admin.modules.*') ? 'active' : '' }}">
                            <i class="bi bi-toggles"></i> Módulos y permisos
                        </a>
                        <a href="{{ route('admin.companies.index') }}" class="nav-item {{ request()->routeIs('admin.companies.*') ? 'active' : '' }}">
                            <i class="bi bi-building"></i> Empresas
                        </a>
                        <a href="{{ route('admin.users.index') }}" class="nav-item {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                            <i class="bi bi-person-gear"></i> Usuarios y empresas
                        </a>
                    @endif

                    @if(($whatsappEnabled && $whatsappManage) || ($smsEnabled && $smsManage))
                        <div class="nav-group nav-subgroup">
                            <span class="nav-section-label">Mensajería</span>
                            <div class="nav-subitems">
                                @if($whatsappEnabled && $whatsappManage)
                                    <a href="{{ route('whatsapp.contacts.index', ['company_id' => $activeCompany->id]) }}"
                                       class="nav-item {{ request()->routeIs('whatsapp.contacts.*') ? 'active' : '' }}">
                                        <i class="bi bi-people"></i> Contactos
                                    </a>
                                    <a href="{{ route('whatsapp.templates.index', ['company_id' => $activeCompany->id]) }}"
                                       class="nav-item {{ request()->routeIs('whatsapp.templates.*') ? 'active' : '' }}">
                                        <i class="bi bi-card-list"></i> Plantillas Meta
                                    </a>
                                @endif
                                @if($smsEnabled && $smsManage)
                                    <a href="{{ route('collections.messages.index', ['company_id' => $activeCompany->id]) }}"
                                       class="nav-item {{ request()->routeIs('collections.messages.*') ? 'active' : '' }}">
                                        <i class="bi bi-card-text"></i> Plantillas SMS
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <a href="{{ route('profile.edit') }}" class="nav-item {{ request()->routeIs('profile.*') ? 'active' : '' }}">
            <i class="bi bi-person-circle"></i> Perfil
        </a>
    </nav>
</aside>
@endauth
