<!DOCTYPE html>
@php($theme = \App\Enums\Theme::current())
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-coreui-theme="{{ $theme->mode() === 'dark' ? 'dark' : 'light' }}"
    data-theme-look="{{ $theme->look() }}" data-theme-mode="{{ $theme->mode() }}" @if (Auth::check() && Auth::user()->theme === null) data-theme-unset @endif>

<head>
    @includeWhen(config('yaffa.sandbox_mode'), 'template.sandbox-components.head')

    {{-- Optional header scripts --}}
    @yield('head_scripts')

    {{-- Base Meta Tags --}}
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Custom Meta Tags --}}
    @yield('meta_tags')

    {{-- Title --}}
    <title>
        @yield('title', 'YAFFA')
        @hasSection('title_postfix')
            - @yield('title_postfix')
        @endif
    </title>

    <link rel="shortcut icon" href="{{ asset('images/favicon.ico') }}" />

    {{-- Set the color mode before first paint to prevent flash, see shared/lib/ui/theme.js --}}
    <script>
        (function (root) {
            if (root.hasAttribute('data-theme-unset')) {
                // The color mode was stored in the browser before themes existed
                try {
                    if (localStorage.getItem('yaffa-color-mode') === 'dark') root.dataset.themeMode = 'dark';
                } catch (e) {}
            }
            var mode = root.dataset.themeMode;
            if (mode === 'system') {
                mode = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            root.setAttribute('data-coreui-theme', mode);
        })(document.documentElement);
    </script>

    {{-- Exchanged without a page load when the user switches between modern and classic --}}
    <link id="theme-stylesheet" rel="stylesheet" href="{{ Vite::asset("resources/sass/theme-{$theme->look()}.scss") }}"
        data-modern="{{ Vite::asset('resources/sass/theme-modern.scss') }}"
        data-classic="{{ Vite::asset('resources/sass/theme-classic.scss') }}">

    {{-- Translations for __() in JS: a cached file, run (deferred) before app.js. High priority because app.js waits for it. --}}
    @if ($translationsLocale = \App\Http\View\Composers\JavaScriptVariablesComposer::translationsLocale())
        <script defer fetchpriority="high" src="{{ Vite::asset("translations/{$translationsLocale}.js") }}"></script>
    @endif

    {{-- Vite preload tags to prevent FOUC --}}
    @vite(['resources/js/app.js'])

    {{-- Page modules app.js will load, preloaded so they download in parallel with it --}}
    {{ \App\Support\PageModules::tags(View::yieldContent('page_module')) }}

    {{-- Disable animations during testing --}}
    @env('testing')
        <style>
            * {
                transition: none !important;
                animation: none !important;
            }
        </style>
    @endenv
</head>

<body class="pre-render @yield('classes_body')">
    {{-- The GTM noscript code is ignored even in sandbox mode, and this should not cause any issues --}}

    {{-- Body Content --}}
    @yield('body')

    {{-- Footer Content --}}
    @yield('footer')

    @include('template.components.footer')

    @routes

    @includeWhen(config('yaffa.sandbox_mode'), 'template.sandbox-components.body-close')
</body>

</html>