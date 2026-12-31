{{-- CoreUI marks the active link in JS, but ignores the query string, so links that differ only by ?type= are marked here --}}
@php
    $activeEntityType = request()->routeIs('account-entity.index') ? request()->query('type') : null;
@endphp
<ul class="sidebar-nav" data-coreui="navigation" data-simplebar>
    <x-nav-link
        href="{{ route('home') }}"
        iconClasses="fa fa-dashboard"
        text="{{ __('Dashboard') }}"
    />
    <x-nav-link
        href="{{ route('account-entity.index', ['type' => 'account']) }}"
        iconClasses="fa-solid fa-building-columns"
        text="{{ __('Accounts') }}"
        :active="$activeEntityType === 'account'"
    />
    <x-nav-link
        href="{{ route('investments.index') }}"
        iconClasses="fa-solid fa-chart-line"
        text="{{ __('Investments') }}"
    />
    <x-nav-link
        href="{{ route('account-entity.index', ['type' => 'payee']) }}"
        iconClasses="fa-solid fa-briefcase"
        text="{{ __('Payees') }}"
        :active="$activeEntityType === 'payee'"
    />
    <x-nav-link
        href="{{ route('categories.index') }}"
        iconClasses="fa-solid fa-folder-open"
        text="{{ __('Categories') }}"
    />

    <li class="nav-group">
        <a class="nav-link nav-group-toggle" href="#">
            <i class="nav-icon fa-solid fa-right-left"></i>
            {{ __('Transactions') }}
        </a>
        <ul class="nav-group-items">
            <x-nav-link
                href="{{ route('transaction.create', ['type' => 'standard']) }}"
                iconClasses="fa-solid fa-cart-plus"
                text="{{ __('New transaction') }}"
            />
            <x-nav-link
                href="{{ route('transaction.create', ['type' => 'investment']) }}"
                iconClasses="fa-solid fa-chart-line"
                text="{{ __('New investment transaction') }}"
            />
            <x-nav-link
                href="{{ route('reports.transactions') }}"
                iconClasses="fa-solid fa-magnifying-glass"
                text="{{ __('Find transactions') }}"
            />
            <x-nav-link
                href="{{ route('transaction-templates.index') }}"
                iconClasses="fa-solid fa-copy"
                text="{{ __('Transaction templates') }}"
            />
        </ul>
    </li>

    <li class="nav-group">
        <a class="nav-link nav-group-toggle" href="#">
            <i class="nav-icon fa-solid fa-compass"></i>
            {{ __('Planning') }}
        </a>
        <ul class="nav-group-items">
            <x-nav-link
                href="{{ route('report.schedules') }}"
                iconClasses="fa-solid fa-list"
                text="{{ __('Schedules and budgets') }}"
            />
            <x-nav-link
                href="{{ route('reports.budgetchart') }}"
                iconClasses="fa-solid fa-chart-line"
                text="{{ __('Budget chart') }}"
            />
            <x-nav-link
                href="{{ route('reports.cash-plan') }}"
                iconClasses="fa-solid fa-scale-balanced"
                text="{{ __('Cash plan') }}"
            />
        </ul>
    </li>

    <li class="nav-group">
        <a class="nav-link nav-group-toggle" href="#">
            <i class="nav-icon fa-solid fa-table-list"></i>
            {{ __('Reports') }}
        </a>
        <ul class="nav-group-items">
            <x-nav-link
                href="{{ route('reports.cashflow') }}"
                iconClasses="fa-solid fa-chart-line"
                text="{{ __('Cash flow') }}"
            />
            @if(auth()->user()->categories()->requiringTag()->exists())
                <x-nav-link
                    href="{{ route('reports.recharges.untagged') }}"
                    iconClasses="fa-solid fa-tags"
                    text="{{ __('Missing recharge tags') }}"
                />
                <x-nav-link
                    href="{{ route('reports.recharges.open') }}"
                    iconClasses="fa-solid fa-hand-holding-dollar"
                    text="{{ __('Open recharge tags') }}"
                />
            @endif
            <x-nav-link
                href="{{ route('reports.investment_timeline') }}"
                iconClasses="fa-solid fa-chart-gantt"
                text="{{ __('Investment timeline') }}"
            />
        </ul>
    </li>

    <li class="nav-group">
        <a class="nav-link nav-group-toggle" href="#">
            <i class="nav-icon fa-solid fa-microchip"></i>
            {{ __('Automation') }}
        </a>
        <ul class="nav-group-items">
            <x-nav-link
                href="{{ route('import.index') }}"
                iconClasses="fa-solid fa-upload"
                text="{{ __('Import transactions') }}"
            />
            <x-nav-link
                href="{{ route('ai-documents.index') }}"
                iconClasses="fa-solid fa-file-lines"
                text="{{ __('AI documents') }}"
            />
            @if(auth()->user()->aiProviderConfigs()->exists())
                <x-nav-link
                    href="{{ route('category-learning.index') }}"
                    iconClasses="fa-solid fa-graduation-cap"
                    text="{{ __('Learned categories') }}"
                />
                <x-nav-link
                    href="{{ route('ai-hints.index') }}"
                    iconClasses="fa-solid fa-lightbulb"
                    text="{{ __('AI hints') }}"
                />
            @endif
        </ul>
    </li>

    <li class="nav-group">
        <a class="nav-link nav-group-toggle" href="#">
            <i class="nav-icon fa-solid fa-gear"></i>
            {{ __('Settings') }}
        </a>
        <ul class="nav-group-items">
            <x-nav-link
                href="{{ route('account-groups.index') }}"
                iconClasses="fa-solid fa-layer-group"
                text="{{ __('Account groups') }}"
            />
            <x-nav-link
                href="{{ route('investment-groups.index') }}"
                iconClasses="fa-solid fa-layer-group"
                text="{{ __('Investment groups') }}"
            />
            <x-nav-link
                href="{{ route('tags.index') }}"
                iconClasses="fa-solid fa-tags"
                text="{{ __('Tags') }}"
            />
            <x-nav-link
                href="{{ route('currencies.index') }}"
                iconClasses="fa-solid fa-money-bill"
                text="{{ __('Currencies') }}"
            />
            <x-nav-link
                href="{{ route('inflation-rates.index') }}"
                iconClasses="fa-solid fa-percent"
                text="{{ __('Historical inflation rates') }}"
            />
            <li class="mx-3"><hr class="my-2"></li>
            <x-nav-link
                href="{{ route('user.ai-settings') }}"
                iconClasses="fa-solid fa-sliders"
                text="{{ __('AI provider settings') }}"
            />
            <x-nav-link
                href="{{ route('user.investment-provider-settings') }}"
                iconClasses="fa-solid fa-chart-line"
                text="{{ __('Investment provider settings') }}"
            />
            <x-nav-link
                href="{{ route('user.maintenance') }}"
                iconClasses="fa-solid fa-wrench"
                text="{{ __('maintenance.title') }}"
            />
        </ul>
    </li>
</ul>
