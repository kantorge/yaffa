@extends('template.master')

@section('body')
<div class="sidebar sidebar-main sidebar-fixed" id="sidebar">
    <div class="sidebar-brand d-none d-md-flex">
        <div class="sidebar-brand-full">
            <a href="{{ route('home') }}">
                <img src="{{ asset('images/logo.png') }}" height="44" alt="YAFFA Logo">
                <span>
                    YAFFA
                </span>
            </a>
        </div>
        <div class="sidebar-brand-narrow">
            <a href="{{ route('home') }}">
                <img src="{{ asset('images/logo.png') }}" height="44" alt="YAFFA Logo">
            </a>
        </div>
    </div>

    <div class="sidebar-brand sidebar-brand-form d-md-flex">
        <form action="{{ route('search') }}" method="get">
            <div class="input-group">
                <input type="text" name="q" class="form-control" placeholder="{{ __('Search...') }}" autocomplete="off">
                <button type="submit" id="search-btn" class="btn btn-outline-secondary">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>
            </div>
        </form>
    </div>
    <div class="sidebar-brand sidebar-brand-form d-md-flex">
        @if(isset($accountsForNavbar) && count($accountsForNavbar) > 0)
            <form action="#" method="get">
                <select name="jump_to_account" id="jump_to_account" class="form-select">
                    <option value="">{{ __('Select account to open') }}</option>
                    @foreach($accountsForNavbar as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>

    @include('template.components.navigation')

    <div class="sidebar-footer sidebar-brand-form gap-2">
        <label for="theme-select" title="{{ __('Theme') }}">
            <i class="fa-solid fa-palette" aria-hidden="true"></i>
            <span class="visually-hidden">{{ __('Theme') }}</span>
        </label>
        <select id="theme-select" class="form-select" autocomplete="off">
            @foreach (\App\Enums\Theme::cases() as $option)
                <option value="{{ $option->value }}" @selected($option === \App\Enums\Theme::current())>{{ $option->label() }}</option>
            @endforeach
        </select>
    </div>
</div>

@include('template.components.quick-actions')

<div class="wrapper d-flex flex-column min-vh-100">
    <header class="header header-sticky mb-4 @env('local') header-local-mode @endenv">
        <div class="container-fluid">
            <button class="header-toggler px-md-0 me-md-3" type="button"
                onclick="coreui.Sidebar.getInstance(document.querySelector('#sidebar')).toggle()">
                <i class="fa-solid fa-bars"></i>
            </button>
            @includeWhen(config('yaffa.sandbox_mode'), 'template.sandbox-components.reset-alert')
            <a class="header-brand d-md-none" href="{{ route('home') }} ">
                <img src="{{ asset('images/logo.png') }}" height="44" alt="YAFFA Logo">
            </a>
            @env('local')
                <span id="breakpoint-label" class="badge bg-info ms-3" style="align-self: center;">Loading</span>
            @endenv
            <ul class="header-nav ms-auto"></ul>
            <ul class="header-nav ms-3 me-4">
                <li class="nav-item dropdown">
                    <a class="nav-link py-0" data-coreui-toggle="dropdown" href="#" role="button" aria-haspopup="true"
                        aria-expanded="false">
                        <i class="fa-solid fa-user me-1"></i>
                        <span class="d-none d-md-inline">{{ Auth::user()->name }}</span>
                        <span class="visually-hidden d-md-none">{{ Auth::user()->name }}</span>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end pt-0">
                        <a class="dropdown-item" href="{{ route('user.settings') }}">
                            <i class="fa-solid fa-user me-2"></i>
                            {{ __('User settings') }}
                        </a>
                        <a class="dropdown-item" href="{{ route('user.ai-settings') }}">
                            <i class="fa-solid fa-sliders me-2"></i>
                            {{ __('AI provider settings') }}
                        </a>
                        <a class="dropdown-item" href="{{ route('user.investment-provider-settings') }}">
                            <i class="fa-solid fa-chart-line me-2"></i>
                            {{ __('Investment provider settings') }}
                        </a>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="{{ route('user.maintenance') }}">
                            <i class="fa-solid fa-wrench me-2"></i>
                            {{ __('maintenance.title') }}
                        </a>
                        <div class="dropdown-divider"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <a class="dropdown-item" href="{{ route('logout') }}"
                                onclick="event.preventDefault(); this.closest('form').submit();">
                                <i class="fa-solid fa-arrow-right-from-bracket me-2"></i>
                                {{ __('Logout') }}
                            </a>
                        </form>
                    </div>
                </li>
            </ul>
            <button class="header-toggler px-md-0 me-md-3" dusk="quick-action-bar-toggler" type="button"
                onclick="coreui.Sidebar.getInstance(document.querySelector('#quick-action-bar')).show()">
                <i class="fa fa-fw fa-bolt"></i>
            </button>
        </div>
    </header>
    <div class="body flex-grow-1 px-3">
        {{ Breadcrumbs::render() }}

        <div class="@yield('content_container_classes', 'container-fluid')">
            <div @class(['d-flex flex-wrap justify-content-between align-items-start column-gap-2' => $__env->hasSection('content_header_actions')])>
                <h2 class="page-title mb-3">
                    @yield('content_header')
                </h2>
                @yield('content_header_actions')
            </div>

            @include('template.components.notifications')

            @yield('content')
        </div>
    </div>
    <footer class="footer">
        <div>
            <a href="https://yaffa.cc/" target="_blank" rel="noopener">{{ config('app.name') }}</a>
            {{ config('yaffa.version') }}
            @if (config('yaffa.build'))
                <span class="text-body-secondary">({{ config('yaffa.build') }})</span>
            @endif
        </div>
        <div class="ms-auto">
            <a href="https://github.com/kantorge/yaffa" class="text-body" target="_blank" rel="noopener">
                <i class="fa-brands fa-github fa-2x"></i>
            </a>
        </div>
    </footer>
</div>
@stop