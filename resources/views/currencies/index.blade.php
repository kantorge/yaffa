@extends('template.layouts.page')

@section('title_postfix',  __('Currencies'))

@section('content_container_classes', 'container-fluid')

@section('content_header', __('Currencies'))

@section('content')
    <div class="row">
        <div class="col-12 col-lg-3">
            <div class="card mb-3">
                <div class="card-header">
                    <button
                            type="button"
                            class="btn border-0 p-0 w-100 text-start text-reset"
                            data-coreui-toggle="collapse"
                            data-coreui-target="#cardActions"
                            aria-expanded="true"
                            aria-controls="cardActions"
                    >
                        <span class="card-title collapse-control d-block">
                            <i class="fa fa-angle-down"></i>
                            {{ __('Actions') }}
                        </span>
                    </button>
                </div>
                <ul
                        class="list-group list-group-flush collapse show"
                        aria-expanded="true"
                        id="cardActions"
                >
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        {{ __('New currency') }}
                        <a class="btn btn-sm btn-success"
                           href="{{ route('currencies.create') }}"
                           title="{{ __('New currency') }}"
                        >
                            <i class="fa fa-plus"></i>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="card mb-3">
                <div class="card-header">
                    <button
                            type="button"
                            class="btn border-0 p-0 w-100 text-start text-reset"
                            data-coreui-toggle="collapse"
                            data-coreui-target="#cardFilters"
                            aria-expanded="true"
                            aria-controls="cardFilters"
                    >
                        <span class="card-title collapse-control d-block">
                            <i class="fa fa-angle-down"></i>
                            {{ __('Filters') }}
                        </span>
                    </button>
                </div>
                <ul class="list-group list-group-flush collapse show" aria-expanded="true" id="cardFilters">
                    @include('template.components.tablefilter-sidebar-search')
                </ul>
            </div>
        </div>
        <div class="col-12 col-lg-9">
            <div class="card">
                <div class="card-body no-datatable-search">
                    <table class="table table-striped table-bordered table-hover" role="grid" id="table"
                           aria-label="{{ __('List of currencies') }}"></table>
                </div>
            </div>
        </div>
    </div>
@stop
