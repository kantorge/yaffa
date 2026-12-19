@extends('template.layouts.page')

@section('title_postfix', __('Historical inflation rates'))

@section('content_container_classes', 'container-fluid')

@section('content_header', __('Historical inflation rates'))

@section('content')
    <div id="inflationRatesIndex">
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
                            {{ __('New inflation rate') }}
                            <button class="btn btn-sm btn-success" id="button-new-inflation-rate" title="{{ __('New inflation rate') }}" aria-label="{{ __('New inflation rate') }}">
                                <i class="fa fa-plus"></i>
                            </button>
                        </li>
                    </ul>
                </div>

                <onboarding-card
                    class="mb-3"
                    card-title="{{ __('Guided tour') }}"
                    completed-message="{{ __('You can dismiss this widget to hide it forever.') }}"
                    topic="InflationRates"
                ></onboarding-card>
            </div>

            <div class="col-12 col-lg-9">
                <div class="card mb-3">
                    <div class="card-body no-datatable-search">
                        <table
                            class="table table-striped table-bordered table-hover"
                            id="table"
                            role="grid"
                        ></table>
                    </div>
                </div>
            </div>
        </div>

        <inflation-rate-form
            ref="formNew"
            action="new"
            id="newInflationRateModal"
            @saved="onSaved"
        ></inflation-rate-form>

        <inflation-rate-form
            ref="formEdit"
            action="edit"
            id="editInflationRateModal"
            @saved="onSaved"
        ></inflation-rate-form>
    </div>
@stop
