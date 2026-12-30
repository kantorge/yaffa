@extends('template.layouts.page')

@section('title_postfix',  __('Currencies'))

@section('content_container_classes', 'container-sm')

@section('content_header', __('Currencies'))

@section('content')

@isset($currency)
<form
    accept-charset="UTF-8"
    action="{{ route('currencies.update', $currency->id) }}"
    autocomplete="off"
    method="POST"
>
    @method('PATCH')
@else
<form
    accept-charset="UTF-8"
    action="{{ route('currencies.store') }}"
    autocomplete="off"
    method="POST"
>
@endisset

    <div class="card">
        <div class="card-header">
            <div class="card-title">
                @isset($currency->id)
                    {{ __('Edit currency') }}
                @else
                    {{ __('Add currency') }}
                @endisset
            </div>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <label for="name" class="col-form-label col-sm-3">
                    {{ __('Name') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="name"
                        name="name"
                        type="text"
                        value="{{old('name', $currency->name ?? '' )}}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <label for="iso_code" class="col-form-label col-sm-3">
                    {{ __('ISO code') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="iso_code"
                        name="iso_code"
                        type="text"
                        value="{{old('iso_code', $currency->iso_code ?? '' )}}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <div id="auto_update_label" class="col-form-label col-sm-3 pt-0">
                    {{ __('Exchange rate') }}
                </div>
                <div class="col-sm-9" role="group" aria-labelledby="auto_update_label">
                    <div class="form-check">
                        <input
                            id="auto_update"
                            class="form-check-input"
                            name="auto_update"
                            type="checkbox"
                            value="1"
                            @checked(old() ? old('auto_update') == '1' : ($currency->auto_update ?? false))
                        >
                        <label for="auto_update" class="form-check-label">{{ __('Update automatically') }}</label>
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <label for="generic_decimal_precision" class="col-form-label col-sm-3">
                    {{ __('Generic decimal precision') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="generic_decimal_precision"
                        name="generic_decimal_precision"
                        type="number"
                        min="0"
                        max="100"
                        value="{{ old('generic_decimal_precision', $currency->generic_decimal_precision ?? '') }}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <label for="detailed_decimal_precision" class="col-form-label col-sm-3">
                    {{ __('Detailed decimal precision') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="detailed_decimal_precision"
                        name="detailed_decimal_precision"
                        type="number"
                        min="0"
                        max="100"
                        value="{{ old('detailed_decimal_precision', $currency->detailed_decimal_precision ?? '') }}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <label for="recharge_tolerance" class="col-form-label col-sm-3">
                    {{ __('Recharge tolerance') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="recharge_tolerance"
                        name="recharge_tolerance"
                        type="number"
                        min="0"
                        max="99999999.9999"
                        step="0.0001"
                        aria-describedby="recharge_tolerance_help"
                        @isset($currency) placeholder="{{ $currency->defaultRechargeTolerance() }}" @endisset
                        value="{{ old('recharge_tolerance', isset($currency->recharge_tolerance) ? $currency->rechargeTolerance() : '') }}"
                    >
                    <div class="form-text" id="recharge_tolerance_help">
                        {{ __('A claim is settled when the balance of its tag is within this amount of zero. Only the value of the base currency is used. Leave empty to derive it from the decimal precision, e.g. 0.01 with two decimals.') }}
                        {{ __('Set it higher if you have claims in foreign currencies, as exchange rates can change between spending and reimbursement.') }}
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer text-end">
            @csrf
            <a href="{{ route('currencies.index') }}" class="btn btn-secondary cancel confirm-needed">{{ __('Cancel') }}</a>
            <input class="btn btn-primary" type="submit" value="{{ __('Save') }}">
        </div>
    </div>
</form>
@stop
