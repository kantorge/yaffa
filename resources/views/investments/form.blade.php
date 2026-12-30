@extends('template.layouts.page')

@section('title_postfix', __('Investments'))

@section('content_container_classes', 'container-lg')

@section('content_header', __('Investments'))

@section('content')
@isset($investment)
<form
    accept-charset="UTF-8"
    action="{{ route('investments.update', $investment->id) }}"
    autocomplete="off"
    method="POST"
>
@method('PATCH')
@else
<form
    accept-charset="UTF-8"
    action="{{ route('investments.store') }}"
    autocomplete="off"
    method="POST"
>
@endisset

    <div class="card mb-3">
        <div class="card-header">
            <div class="card-title">
                @isset($investment->id)
                    {{ __('Edit investment') }}
                @else
                    {{ __('Add new investment') }}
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
                        value="{{old('name', $investment->name ?? '' )}}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <div id="active_label" class="col-form-label col-sm-3 pt-0">
                    {{ __('Status') }}
                </div>
                <div class="col-sm-9" role="group" aria-labelledby="active_label">
                    <div class="form-check">
                        <input
                            id="active"
                            class="form-check-input"
                            name="active"
                            type="checkbox"
                            value="1"
                            @checked(old() ? old('active') == '1' : ($investment->active ?? true))
                        >
                        <label for="active" class="form-check-label">{{ __('Active') }}</label>
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <label for="symbol" class="col-form-label col-sm-3">
                    {{ __('Symbol') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="symbol"
                        name="symbol"
                        type="text"
                        value="{{old('symbol', $investment->symbol ?? '' )}}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <label for="isin" class="col-form-label col-sm-3">
                    {{ __('ISIN number') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="isin"
                        name="isin"
                        type="text"
                        value="{{old('isin', $investment->isin ?? '' )}}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <label for="comment" class="col-form-label col-sm-3">
                    {{ __('Comment') }}
                </label>
                <div class="col-sm-9">
                    <input
                        class="form-control"
                        id="comment"
                        name="comment"
                        type="text"
                        value="{{old('comment', $investment->comment ?? '' )}}"
                    >
                </div>
            </div>

            <div class="row mb-3">
                <label for="investment_group_id" class="col-form-label col-sm-3">
                    {{ __('Investment group') }}
                </label>
                <div class="col-sm-9">
                    <select
                        class="form-select"
                        id="investment_group_id"
                        name="investment_group_id"
                    >
                        @forelse($allInvestmentGropus as $id => $name)
                            <option
                                value="{{ $id }}"
                                @if (old())
                                    @if (old('investment_group_id') == $id)
                                        selected="selected"
                                    @endif
                                @elseif(isset($investment))
                                    @if ($investment['investment_group_id'] == $id)
                                        selected="selected"
                                    @endif
                                @endif
                            >
                                {{ $name }}
                            </option>
                        @empty

                        @endforelse

                    </select>
                </div>
            </div>

            <div class="row mb-3">
                <label for="currency_id" class="col-form-label col-sm-3">
                    {{ __('Currency') }}
                </label>
                <div class="col-sm-9">
                    <select
                        class="form-select"
                        id="currency_id"
                        name="currency_id"
                        data-original-currency-id="{{ $investment['currency_id'] ?? '' }}"
                    >
                        @forelse($allCurrencies as $id => $name)
                            <option
                                value="{{ $id }}"
                                @if (old())
                                    @if (old('currency_id') == $id)
                                        selected="selected"
                                    @endif
                                @elseif(isset($investment))
                                    @if ($investment['currency_id'] == $id)
                                        selected="selected"
                                    @endif
                                @endif
                            >
                                {{ $name }}
                            </option>
                        @empty

                        @endforelse

                    </select>
                </div>
            </div>

            <div class="row mb-3">
                <div id="auto_update_label" class="col-form-label col-sm-3 pt-0">
                    {{ __('Price') }}
                </div>
                <div class="col-sm-9" role="group" aria-labelledby="auto_update_label">
                    <div class="form-check">
                        <input
                            id="auto_update"
                            class="form-check-input"
                            name="auto_update"
                            type="checkbox"
                            value="1"
                            @checked(old() ? old('auto_update') == '1' : ($investment->auto_update ?? false))
                        >
                        <label for="auto_update" class="form-check-label">{{ __('Update automatically') }}</label>
                    </div>
                </div>
            </div>

            <div id="investmentProviderFormApp">
                <investment-provider-form
                    :provider-options='@json($allInvestmentPriceProviders)'
                    :current-investment='@json($investment ?? null)'
                    :old-input='@json(session()->getOldInput())'
                    symbol-field-id="symbol"
                    price-factor-field-id="provider_price_factor"
                ></investment-provider-form>
            </div>

            <div class="row mb-3">
                <label for="provider_price_factor" class="col-form-label col-sm-3">
                    {{ __('Provider quotes prices in') }}
                </label>
                <div class="col-sm-9">
                    @php($selectedPriceFactor = (float) (string) old('provider_price_factor', $investment->provider_price_factor ?? 1))
                    <select
                        class="form-select"
                        id="provider_price_factor"
                        name="provider_price_factor"
                        aria-describedby="provider_price_factor_help"
                    >
                        <option value="1" @selected($selectedPriceFactor === 1.0)>{{ __('Main currency unit (e.g. GBP, USD)') }}</option>
                        <option value="0.01" @selected($selectedPriceFactor === 0.01)>{{ __('1/100 of the currency (e.g. GBX pence)') }}</option>
                        <option value="0.001" @selected($selectedPriceFactor === 0.001)>{{ __('1/1000 of the currency (e.g. fils)') }}</option>
                    </select>
                    <div class="form-text" id="provider_price_factor_help">
                        {{ __('Downloaded prices are converted to the investment currency before they are saved. Prices that are already stored are not changed.') }}
                    </div>
                </div>
            </div>

        </div>
        <div class="card-footer text-end">
            @csrf

            <a href="{{ route('investments.index') }}" class="btn btn-secondary cancel confirm-needed">{{ __('Cancel') }}</a>
            <input class="btn btn-primary" type="submit" value="{{ __('Save') }}">
        </div>
    </div>
</form>
@stop
