@extends('template.layouts.page')

@section('title_postfix', __('Investments'))

@section('content_container_classes', 'container-fluid')

@section('content_header', __('Investments'))

{{-- Below lg, the Actions card is replaced by these buttons, so the table comes first --}}
@section('content_header_actions')
<div class="d-flex d-lg-none gap-2 mb-3" id="mobileActions">
    {{-- Short labels, so that everything fits in one row on a phone --}}
    <a class="btn btn-sm btn-success" href="{{ route('investments.create') }}"
        title="{{ __('New investment') }}" aria-label="{{ __('New investment') }}">
        <i class="fa fa-fw fa-plus"></i>
        {{ __('Investment') }}
    </a>
    <a class="btn btn-sm btn-success" href="{{ route('transaction.create', ['type' => 'investment']) }}"
        title="{{ __('New investment transaction') }}" aria-label="{{ __('New investment transaction') }}">
        <i class="fa fa-fw fa-plus"></i>
        {{ __('Transaction') }}
    </a>
    <div class="dropdown">
        <button class="btn btn-sm btn-outline-primary" type="button" data-coreui-toggle="dropdown" aria-expanded="false"
            title="{{ __('Actions') }}" aria-label="{{ __('Actions') }}">
            <i class="fa fa-fw fa-ellipsis-vertical"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li>
                <a class="dropdown-item" href="{{ route('investment-groups.index') }}">
                    {{ __('Manage investment groups') }}
                </a>
            </li>
            <li>
                <a class="dropdown-item" href="{{ route('user.investment-provider-settings') }}">
                    {{ __('Investment provider settings') }}
                </a>
            </li>
        </ul>
    </div>
</div>
@stop

@section('content')
<div class="row">
    <div class="col-12 col-lg-3 order-1 order-lg-0">
        <div class="card mb-3 d-none d-lg-flex">
            <div class="card-header">
                <div class="card-title collapse-control" data-coreui-toggle="collapse"
                    data-coreui-target="#cardActions">
                    <i class="fa fa-angle-down"></i>
                    {{ __('Actions') }}
                </div>
            </div>
            <ul class="list-group list-group-flush collapse show" aria-expanded="true" id="cardActions">
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <a href="{{ route('investments.create') }}">{{ __('New investment') }}</a>
                    <a class="btn btn-sm btn-success"
                        id="button-new-investment"
                        href="{{ route('investments.create') }}"
                        title="{{ __('New investment') }}">
                        <i class="fa fa-fw fa-plus"></i>
                    </a>
                </li>

                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <a href="{{  route('transaction.create', ['type' => 'investment']) }}">
                        {{ __('New investment transaction') }}
                    </a>
                    <a class="btn btn-sm btn-success"
                        id="button-new-investment-transaction"
                        href="{{  route('transaction.create', ['type' => 'investment']) }}"
                        title="{{ __('New investment transaction') }}">
                        <i class="fa fa-fw fa-line-chart"></i>
                    </a>
                </li>

                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <a href="{{  route('investment-groups.index') }}">{{ __('Manage investment groups') }}</a>
                    <a class="btn btn-sm btn-outline-primary"
                        id="button-manage-investment-groups"
                        href="{{  route('investment-groups.index') }}" title="{{ __('Manage investment groups') }}">
                        <i class="fa fa-fw fa-layer-group"></i>
                    </a>
                </li>

                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <a href="{{ route('user.investment-provider-settings') }}">{{ __('Investment provider settings') }}</a>
                    <a class="btn btn-sm btn-outline-primary"
                        id="button-investment-provider-settings"
                        href="{{ route('user.investment-provider-settings') }}"
                        title="{{ __('Investment provider settings') }}">
                        <i class="fa fa-fw fa-chart-line"></i>
                    </a>
                </li>
            </ul>
        </div>

        <div id="onboarding-card">
            <onboarding-card class="mb-3" card-title="{{ __('Guided tour') }}"
                completed-message="{{ __('You can dismiss this widget to hide it forever.') }}"
                topic="Investments"></onboarding-card>
        </div>

        {{-- A side panel below lg, a regular card from lg --}}
        <div class="offcanvas-lg offcanvas-end" tabindex="-1" id="filterPanel" aria-labelledby="filterPanelTitle"
            style="--cui-offcanvas-width: min(20rem, 85vw)">
            <div class="offcanvas-header">
                <h5 class="offcanvas-title" id="filterPanelTitle">{{ __('Filters') }}</h5>
                <button type="button" class="btn-close" data-coreui-dismiss="offcanvas"
                    data-coreui-target="#filterPanel" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="offcanvas-body d-block">
                <div class="card mb-3">
                    <div class="card-header d-none d-lg-block">
                        <div class="card-title collapse-control" data-coreui-toggle="collapse"
                            data-coreui-target="#cardFilters">
                            <i class="fa fa-angle-down"></i>
                            {{ __('Filters') }}
                        </div>
                    </div>
                    <ul class="list-group list-group-flush collapse show" aria-expanded="true" id="cardFilters">
                        <x-tablefilter-sidebar-switch label=" {{ __('Active') }}" property="active" />
                        @include('template.components.tablefilter-sidebar-search', ['displayClass' => 'd-none d-lg-flex'])
                        <li class="list-group-item">
                            <div id="investment-group-tree-container"></div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-9">
        <div class="d-flex d-lg-none gap-2 mb-3">
            <input type="search" class="form-control" id="mobileSearch" autocomplete="off"
                placeholder="{{ __('Search…') }}" aria-label="{{ __('Search investments') }}">
            <button type="button" class="btn btn-outline-primary text-nowrap" data-coreui-toggle="offcanvas"
                data-coreui-target="#filterPanel" aria-controls="filterPanel">
                <i class="fa fa-fw fa-filter"></i>
                {{ __('Filters') }}
                <span class="badge text-bg-primary" id="activeFilterCount" hidden></span>
            </button>
        </div>
        <div class="card mb-3">
            <div class="card-body no-datatable-search adaptive-table" data-table-size="full">
                <div id="investment-summary-error" class="alert alert-danger" role="alert" hidden>
                    {{ __('Investments could not be loaded.') }}
                    <button id="investment-summary-retry" type="button" class="btn btn-sm btn-outline-danger">{{ __('Retry') }}</button>
                </div>
                <table class="table table-striped table-bordered table-hover" id="investmentSummary" role="grid"
                    aria-label="{{ __('List of investments') }}"></table>
            </div>
        </div>
    </div>
</div>
@stop
