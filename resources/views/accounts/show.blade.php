@extends('template.layouts.page')

@section('page_module', 'account/show')

@section('title_postfix', __('Account details'))

@section('content_container_classes', 'container-fluid')

@section('content_header')
{{ __('Account details for ":account"', ['account' => $account->name]) }}
@stop

@section('content')
<div class="row">
    <div class="col-12 col-lg-3" id="accountLeftControlPanel">
        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title collapse-control" data-coreui-toggle="collapse"
                    data-coreui-target="#cardOverview">
                    <i class="fa fa-angle-down"></i>
                    {{ __('Overview') }}
                </div>
            </div>
            <div class="collapse card-body show" aria-expanded="true" id="cardOverview">
                <dl class="row mb-0">
                    <dt class="col-6">{{ __('Active') }}</dt>
                    <dd class="col-6">
                        @if ($account->active)
                            <i class="fa fa-check-square text-success" title="{{ __('Yes') }}"></i>
                        @else
                            <i class="fa fa-square text-danger" title="{{ __('No') }}"></i>
                        @endif
                    </dd>
                    <dt class="col-6">{{ __('Currency') }}</dt>
                    <dd class="col-6">{{ $account->config->currency->iso_code }}</dd>
                    <dt class="col-6">{{ __('Opening balance') }}</dt>
                    <dd class="col-6" id="overviewOpeningBalance"><i class="fa fa-spin fa-spinner"></i></dd>
                    <dt class="col-6">{{ __('Current cash value') }}</dt>
                    <dd class="col-6" id="overviewCurrentCash"><i class="fa fa-spin fa-spinner"></i></dd>
                    <dt class="col-6">{{ __('Current balance with investments') }}</dt>
                    <dd class="col-6" id="overviewCurrentBalance"><i class="fa fa-spin fa-spinner"></i></dd>
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title collapse-control" data-coreui-toggle="collapse"
                    data-coreui-target="#cardActions">
                    <i class="fa fa-angle-down"></i>
                    {{ __('Actions') }}
                </div>
            </div>
            <ul class="list-group list-group-flush collapse show" aria-expanded="true" id="cardActions">
                <li class="list-group-item d-flex justify-content-between">
                    <span class="nav-link">
                        {{ __('Edit account') }}
                    </span>
                    <button class="btn btn-sm btn-outline-primary" id="button-edit-account" type="button" title="{{ __('Edit account') }}">
                        <i class="fa-solid fa-edit"></i>
                    </button>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="nav-link">
                        {{ __('Load account transaction history') }}
                    </span>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('account.history', ['account' => $account]) }}">
                        <i class="fa-solid fa-list"></i>
                    </a>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="nav-link">
                        {{ __('Show account cash flow') }}
                    </span>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('reports.cashflow', ['accountEntity' => $account->id]) }}">
                        <i class="fa-solid fa-chart-line"></i>
                    </a>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="nav-link">
                        {{ __('Recalculate monthly cached data') }}
                    </span>
                    <button class="btn btn-sm btn-outline-primary" id="recalculateMonthlyCachedData">
                        <i class="fa-solid fa-arrows-rotate"></i>
                    </button>
                </li>
            </ul>
        </div>

        <div class="card mb-3 d-none" id="investmentHoldingsCard">
            <div class="card-header">
                <div class="card-title collapse-control" data-coreui-toggle="collapse"
                    data-coreui-target="#cardInvestments">
                    <i class="fa fa-angle-down"></i>
                    {{ __('Investment value') }}
                </div>
            </div>
            <div class="collapse show" aria-expanded="true" id="cardInvestments">
                <ul class="list-group list-group-flush" id="investmentHoldingsList"></ul>
                <div class="card-footer d-flex justify-content-between fw-bold">
                    <span>{{ __('Total') }}</span>
                    <span id="investmentHoldingsTotal"></span>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <div class="card-title collapse-control" data-coreui-toggle="collapse"
                    data-coreui-target="#cardTransactionFilters">
                    <i class="fa fa-angle-down"></i>
                    {{ __('Transaction filters') }}
                </div>
            </div>
            <ul class="list-group list-group-flush collapse show" aria-expanded="true" id="cardTransactionFilters">
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <span>{{ __('Reconciled') }}</span>
                    <div class="btn-group" role="group" aria-label="Toggle button group for reconciled state">
                        <input type="radio" class="btn-check" name="reconciled" id="reconciled_yes"
                            value="{{ __('Reconciled') }}">
                        <label class="btn btn-sm btn-outline-primary" for="reconciled_yes"
                            title="{{ __('Reconciled') }}">
                            <span class="fa fa-fw fa-check"></span>
                        </label>

                        <input type="radio" class="btn-check" name="reconciled" id="reconciled_any" value="" checked>
                        <label class="btn btn-sm btn-outline-primary" for="reconciled_any" title="{{ __('Any') }}">
                            <span class="fa fa-fw fa-circle"></span>
                        </label>

                        <input type="radio" class="btn-check" name="reconciled" id="reconciled_no"
                            value="{{ __('Unreconciled') }}">
                        <label class="btn btn-sm btn-outline-primary" for="reconciled_no" title="{{ __('Unreconciled') }}">
                            <span class="fa fa-fw fa-close"></span>
                        </label>
                    </div>
                </li>
                <li class="list-group-item">
                    <div class="input-group">
                        <input type="text" id="accountSearch" class="form-control"
                            placeholder="{{ __('Search…') }}" aria-label="{{ __('Search') }}" autocomplete="off">
                        <button type="button" id="accountSearchClear" class="btn btn-outline-secondary"
                            title="{{ __('Clear search') }}"><i class="fa fa-times"></i></button>
                    </div>
                </li>
            </ul>
        </div>
        <div id="account-date-range-filter">
            <date-range-filter-card
                :expanded="true"
                :show-update-button="true"
                component-id="accountDate"
                :initial-date-from="initialDateFrom"
                :initial-date-to="initialDateTo"
                :initial-preset="initialPreset"
                :update-url="true"
                ref="dateFilter"
                @update="onDateRangeUpdated"
            ></date-range-filter-card>
        </div>
    </div>

    <div class="col-12 col-lg-9" id="accountMainContent">
        <div class="left-control-panel-toggle-shell mb-3">
            <div class="card left-control-panel-toggle-card">
                <div class="card-header d-flex align-items-center gap-2 left-control-panel-toggle-header">
                    <button
                        type="button"
                        id="toggleAccountLeftControlPanelButton"
                        class="btn btn-sm btn-outline-secondary"
                        title="{{ __('Collapse left control panel') }}"
                        aria-label="{{ __('Collapse left control panel') }}"
                        aria-expanded="true"
                        aria-controls="accountLeftControlPanel accountMainContent"
                    >
                        <i class="fas fa-angles-left" data-left-control-panel-toggle-icon></i>
                    </button>
                    <div class="card-title me-auto">
                        {{ __('Transaction history') }}
                    </div>
                    <div class="d-lg-none">
                        <a class="btn btn-sm btn-success" href="{{ route('transaction.create', ['type' => 'standard', 'callback' => 'back']) }}"
                            title="{{ __('New transaction') }}"><i class="fa fa-cart-plus"></i></a>
                        <a class="btn btn-sm btn-success" href="{{ route('transaction.create', ['type' => 'investment', 'callback' => 'back']) }}"
                            title="{{ __('New investment transaction') }}"><i class="fa fa-line-chart"></i></a>
                    </div>
                    <div class="d-none d-lg-block">
                        <button type="button" id="create-standard-transaction-button" class="btn btn-sm btn-success"
                            title="{{ __('New transaction') }}"><i class="fa fa-cart-plus"></i></button>
                        <button type="button" id="create-investment-transaction-button" class="btn btn-sm btn-success"
                            title="{{ __('New investment transaction') }}"><i class="fa fa-line-chart"></i></button>
                    </div>
                </div>
                <div class="card-body no-datatable-search">
                    <div id="transactionsNotLoaded" class="alert alert-warning d-none">
                        {{ __('Transactions not loaded: too many match the filters. Choose a shorter date range or other filters.') }}
                    </div>
                    <table class="table table-bordered table-hover no-footer" id="historyTable"></table>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <div class="card-title">
                    {{ __('Scheduled transactions') }}
                </div>
                <div>
                    <a class="btn btn-sm btn-success"
                        href="{{ route('transaction.create', [
                            'type' => 'standard',
                            'account_from' => $account->id,
                            'schedule' => 1,
                            'callback' => 'back'
                        ]) }}"
                        title="{{ __('New scheduled transaction') }}"
                    >
                        <i class="fa fa-cart-plus"></i>
                    </a>
                    <a class="btn btn-sm btn-success"
                        href="{{ route('transaction.create', [
                            'type' => 'investment',
                            'account' => $account->id,
                            'schedule' => 1,
                            'callback' => 'back'
                        ]) }}"
                        title="{{ __('New scheduled investment transaction') }}"
                    >
                        <i class="fa fa-line-chart"></i>
                    </a>
                </div>
            </div>
            <div class="card-body no-datatable-search">
                <table class="table table-bordered table-hover no-footer" id="scheduleTable"></table>
            </div>
        </div>

        <div id="accountAiDocuments"></div>
    </div>
</div>

<div id="accountFormApp"></div>

<div id="app">
    <transaction-show-modal></transaction-show-modal>
    <transaction-create-standard-modal></transaction-create-standard-modal>
    <transaction-create-investment-modal></transaction-create-investment-modal>
</div>

@stop