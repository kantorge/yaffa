@extends('template.layouts.page')

@section('title_postfix', __('Scheduled transactions'))

@section('content_container_classes', 'container-fluid')

@section('content_header', __('Scheduled transactions and budgets'))

@section('content')
<div id="schedulesPageApp">
<div class="row">
    <div class="col-12 col-lg-3">
        <div class="card mb-3">
            <div class="card-header">
                <div
                        class="card-title collapse-control"
                        data-coreui-toggle="collapse"
                        data-coreui-target="#cardActions"
                >
                    <i class="fa fa-angle-down"></i>
                    {{ __('Actions') }}
                </div>
            </div>
            <ul
                    class="list-group list-group-flush collapse show"
                    aria-expanded="true"
                    id="cardActions"
            >
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    {{ __('New scheduled transaction') }}
                    <a class="btn btn-sm btn-success"
                       dusk="button-new-payee"
                       href="{{ route('transaction.create', [
                            'type' => 'standard',
                            'schedule' => '1',
                            'callback' => 'back'
                            ]) }}"
                       title="{{ __('New scheduled transaction') }}"
                    >
                        <i class="fa fa-fw fa-cart-plus"></i>
                    </a>
                </li>
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    {{ __('New scheduled investment transaction') }}
                    <a class="btn btn-sm btn-success"
                       dusk="button-new-payee"
                       href="{{ route('transaction.create', [
                            'type' => 'investment',
                            'schedule' => '1',
                            'callback' => 'back'
                            ]) }}"
                       title="{{ __('New scheduled investment transaction') }}"
                    >
                        <i class="fa fa-fw fa-line-chart"></i>
                    </a>
                </li>
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    {{ __('New budget') }}
                    <button class="btn btn-sm btn-success"
                       dusk="button-new-budget"
                       id="button-new-budget"
                       type="button"
                       title="{{ __('New budget') }}"
                    >
                        <i class="fa fa-fw fa-piggy-bank"></i>
                    </button>
                </li>
            </ul>
        </div>

        <div id="onboarding-card">
            <onboarding-card
                    class="mb-3"
                    card-title="{{ __('Guided tour') }}"
                    completed-message="{{ __('You can dismiss this widget to hide it forever.') }}"
                    topic="ReportsSchedules"
            ></onboarding-card>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <div
                        class="card-title collapse-control"
                        data-coreui-toggle="collapse"
                        data-coreui-target="#cardCategories"
                >
                    <i class="fa fa-angle-down"></i>
                    {{ __('Filter by category') }}
                </div>
            </div>
            <div class="card-body collapse show" aria-expanded="true" id="cardCategories">
                <div id="categoryTree"></div>
                <div class="text-end">
                    <button type="button" id="category-tree-clear" class="btn btn-default btn-sm">{{ __('Clear selection') }}</button>
                    <button type="button" id="category-tree-all" class="btn btn-default btn-sm">{{ __('Select all') }}</button>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <div
                        class="card-title collapse-control"
                        data-coreui-toggle="collapse"
                        data-coreui-target="#cardFilters"
                >
                    <i class="fa fa-angle-down"></i>
                    {{ __('Filters') }}
                </div>
            </div>
            <ul class="list-group list-group-flush collapse show" aria-expanded="true" id="cardFilters">
                @include('template.components.tablefilter-sidebar-row-type')
                <x-tablefilter-sidebar-switch
                        label=" {{ __('Active') }}"
                        property="active"
                />
                @include('template.components.tablefilter-sidebar-transaction-type')
                @include('template.components.tablefilter-sidebar-search')
            </ul>
        </div>
    </div>
    <div class="col-12 col-lg-9">
        <div class="card">
            <div class="card-body no-datatable-search">
                <table
                        class="table table-bordered table-hover"
                        id="table"
                ></table>
            </div>
        </div>
    </div>
</div>

<!-- Budget Form Modal -->
<budget-form
    ref="budgetFormNew"
    action="new"
    id="newBudgetModal"
    @budget-saved="onBudgetSaved"
></budget-form>

<budget-form
    ref="budgetFormEdit"
    action="edit"
    id="editBudgetModal"
    @budget-saved="onBudgetSaved"
></budget-form>

<budget-quick-view
    ref="budgetQuickView"
    @edit="showEditBudgetModal"
></budget-quick-view>
</div>
@stop
