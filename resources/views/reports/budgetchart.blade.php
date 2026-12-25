@extends('template.layouts.page')

@section('title_postfix', __('Budget chart'))

@section('content_container_classes', 'container-fluid')

@section('content_header', __('Budget chart'))

@section('content')
<div class="row">
    <div class="col-lg-3">
        <div class="card mb-3">
            <div class="card-header">
                <div
                        class="card-title collapse-control"
                        data-coreui-toggle="collapse"
                        data-coreui-target="#cardChartControls"
                >
                    <i class="fa fa-angle-down"></i>
                    {{ __('Chart controls') }}
                </div>
            </div>
            {{-- Three lists, as the inflation rows are rendered by Vue into their own list --}}
            <div class="collapse show" aria-expanded="true" id="cardChartControls">
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>
                            {{ __('Load data') }}
                            <i
                                class="fa fa-warning text-warning ms-2 d-none"
                                id="stale-data-warning"
                                data-bs-toggle="tooltip"
                                title="{{ __('Filters have changed since the data was last loaded - reload to see the current selection.') }}"
                                aria-label="{{ __('Filters have changed since the data was last loaded - reload to see the current selection.') }}"
                            ></i>
                        </span>
                        <button name="reload" type="button" id="reload" class="btn btn-primary btn-sm" title="{{ __('Load data') }}">
                            <i class="fa fa-fw fa-sync"></i>
                        </button>
                    </li>
                </ul>
                <ul class="list-group list-group-flush border-top" id="inflationSwitch"></ul>
                <ul class="list-group list-group-flush border-top">
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        {{ __('Time interval') }}
                        <div
                                aria-label="{{ __('Time interval') }}"
                                class="btn-group"
                                role="group"
                        >
                            <input type="radio" class="btn-check" name="chart_time_interval" id="chart_time_interval_month" value="month" checked>
                            <label class="btn btn-outline-primary btn-sm" for="chart_time_interval_month" title="{{ __('Month') }}">
                                <span class="fa fa-fw fa-solid fa-calendar-day"></span>
                            </label>

                            <input type="radio" class="btn-check" name="chart_time_interval" id="chart_time_interval_quarter" value="quarter">
                            <label class="btn btn-outline-primary btn-sm" for="chart_time_interval_quarter" title="{{ __('Quarter') }}">
                                <span class="fa fa-fw fa-regular fa-calendar-days"></span>
                            </label>

                            <input type="radio" class="btn-check" name="chart_time_interval" id="chart_time_interval_year" value="year">
                            <label class="btn btn-outline-primary btn-sm" for="chart_time_interval_year" title="{{ __('Year') }}">
                                <span class="fa fa-fw fa-regular fa-calendar"></span>
                            </label>
                        </div>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        {{ __('Zoom in') }}
                        <button type="button" class="btn btn-sm btn-primary" title="{{ __('Zoom in') }}" id="btnZoomIn">
                            <i class="fa fa-fw fa-search"></i>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
        <div class="row">
            <div class="col-12">
                <div class="card mb-3">
                    <div class="card-header">
                        <div
                                class="card-title collapse-control"
                                data-coreui-toggle="collapse"
                                data-coreui-target="#cardCategories"
                        >
                            <i class="fa fa-angle-down"></i>
                            {{ __('Select categories to display') }}
                        </div>
                    </div>
                    <div class="card-body collapse show" aria-expanded="true" id="cardCategories">
                        <div id="categoryTree"></div>
                        <div class="text-end">
                            <button name="reload" type="button" id="clear" class="btn btn-default btn-sm">{{ __('Clear selection') }}</button>
                            <button name="reload" type="button" id="all" class="btn btn-default btn-sm">{{ __('Select all') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12">
                <div class="card mb-3">
                    <div class="card-header">
                        <div
                                class="card-title collapse-control"
                                data-coreui-toggle="collapse"
                                data-coreui-target="#cardAccounts"
                        >
                            <i class="fa fa-angle-down"></i>
                            {{ __('Accounts') }}
                        </div>
                    </div>
                    <ul class="list-group list-group-flush collapse show" aria-expanded="true" id="cardAccounts">
                        @include('template.components.tablefilter-sidebar-budget-account')
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <select class="form-select" id="accountList"></select>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12">
                <div class="card mb-3">
                    <div class="card-header">
                        <div
                                class="card-title collapse-control"
                                data-coreui-toggle="collapse"
                                data-coreui-target="#cardTableActions"
                        >
                            <i class="fa fa-angle-down"></i>
                            {{ __('Table actions') }}
                        </div>
                    </div>
                    <ul class="list-group list-group-flush collapse show" aria-expanded="true" id="cardTableActions">
                        @include('template.components.tablefilter-sidebar-search')
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            {{ __('New budget') }}
                            <button
                                    class="btn btn-sm btn-success"
                                    id="button-new-budget"
                                    type="button"
                                    title="{{ __('New budget') }}"
                                    aria-label="{{ __('New budget') }}"
                            >
                                <i class="fa fa-fw fa-piggy-bank"></i>
                            </button>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            {{ __('New scheduled transaction') }}
                            <a
                                    class="btn btn-sm btn-success"
                                    href="{{ route('transaction.create', [
                                        'type' => 'standard',
                                        'schedule' => '1',
                                        'callback' => 'back'
                                    ]) }}"
                                    title="{{ __('New scheduled transaction') }}"
                                    aria-label="{{ __('New scheduled transaction') }}"
                            >
                                <i class="fa fa-fw fa-cart-plus"></i>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-9">
        <div id="budgetSuggestionsApp"></div>

        <div class="card mb-3">
            <div class="card-body position-relative">
                <div id="chartdiv" style="width:100%;height:500px;"></div>
                <div id="budget-spread-note" class="small text-muted mt-2 d-none">
                    <i class="fa fa-info-circle me-1"></i>{{ __('Budgets with a longer cadence than the selected view (for example a yearly budget in the monthly view) are spread evenly over the months they cover, so the chart shows only a part of them in each period.') }}
                </div>
                <span
                    id="recommendation-status"
                    class="position-absolute top-0 end-0 m-2 badge fs-6 fw-normal text-bg-primary shadow-sm d-none"
                    style="z-index: 5;"
                    role="status"
                    data-loading-text="{{ __('Calculating recommendation...') }}"
                    data-failed-text="{{ __('Recommendation unavailable') }}"
                ></span>
                <div
                    id="chart-loading-overlay"
                    class="position-absolute top-0 start-0 w-100 h-100 d-none align-items-center justify-content-center bg-body bg-opacity-75"
                    style="z-index: 10;"
                >
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">{{ __('Loading') . '...' }}</span>
                    </div>
                </div>
            </div>
        </div>

        <h2 class="h5 mt-4 mb-2">{{ __('Budgets using the selected categories') }}</h2>
        {{-- A card with only a table: the theme removes its frame --}}
        <div class="card mb-3">
            <div class="card-body no-datatable-search">
                <table class="table table-bordered table-hover no-footer" id="table"></table>
            </div>
        </div>

        <h2 class="h5 mt-4 mb-2">{{ __('Scheduled transactions using the selected categories') }}</h2>
        {{-- A card with only a table: the theme removes its frame --}}
        <div class="card mb-3">
            <div class="card-body no-datatable-search">
                <table class="table table-bordered table-hover no-footer" id="scheduleTable"></table>
            </div>
        </div>
    </div>
</div>

<div id="budgetChartFormApp">
    <budget-form
        ref="budgetFormEdit"
        action="edit"
        id="editBudgetModal"
        @budget-saved="onBudgetSaved"
    ></budget-form>
    <budget-form
        ref="budgetFormReplace"
        action="replace"
        id="replaceBudgetModal"
        @budget-saved="onBudgetSaved"
    ></budget-form>
    <budget-form
        ref="budgetFormNew"
        action="new"
        id="newBudgetModal"
        @budget-saved="onNewBudgetSaved"
    ></budget-form>
    <budget-quick-view ref="budgetQuickView" @edit="showEditBudgetModal"></budget-quick-view>
</div>

@stop
