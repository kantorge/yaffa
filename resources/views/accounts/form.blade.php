@extends('template.layouts.page')

@section('page_module', 'account/form')

@section('title_postfix',  __('Accounts'))

@section('content_container_classes', 'container-lg')

@section('content_header', __('Accounts'))

@section('content')
@isset($account)
<form
    accept-charset="UTF-8"
    action="{{ route('account-entity.update', ['type' => 'account', 'account_entity' => $account->id]) }}"
    autocomplete="off"
    method="POST"
>
@method('PATCH')
@else
<form
    accept-charset="UTF-8"
    action="{{ route('account-entity.store', ['type' => 'account']) }}"
    autocomplete="off"
    method="POST"
>
@endisset

    <div class="card">
        <div class="card-header">
            <div class="card-title">
                @isset($account->id)
                    {{ __('Modify account') }}
                @else
                    {{ __('Add new account') }}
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
                        value="{{old('name', $account->name ?? '' )}}"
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
                            @checked(old() ? old('active') == '1' : ($account->active ?? true))
                        >
                        <label for="active" class="form-check-label">{{ __('Active') }}</label>
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <label for="opening_balance" class="col-form-label col-sm-3">
                    {{ __('Opening balance') }}
                </label>
                <div class="col-sm-9">
                    <div
                        id="opening-balance"
                        data-value="{{ old('config.opening_balance', ($account ?? null)?->config?->opening_balance?->getAmount()->strippedOfTrailingZeros() ?? '' ) }}"
                    ></div>
                </div>
            </div>

            <div class="row mb-3">
                <label for="account_group_id" class="col-form-label col-sm-3">
                    {{ __('Account group') }}
                </label>
                <div class="col-sm-9">
                    <select
                        class="form-select"
                        id="account_group_id"
                        name="config[account_group_id]"
                    >
                        @forelse($allAccountGroups as $id => $name)
                            <option
                                value="{{ $id }}"
                                @if (old())
                                    @if (old('config.account_group_id') == $id)
                                        selected="selected"
                                    @endif
                                @elseif(isset($account))
                                    @if ($account['config']['account_group_id'] == $id)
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
                        name="config[currency_id]"
                        data-original-currency-id="{{ $account['config']['currency_id'] ?? '' }}"
                    >
                        @forelse($allCurrencies as $id => $name)
                            <option
                                value="{{ $id }}"
                                @if (old())
                                    @if (old('config.currency_id') == $id)
                                        selected="selected"
                                    @endif
                                @elseif(isset($account))
                                    @if ($account['config']['currency_id'] == $id)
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
                <div class="col-form-label col-sm-3">
                    <label for="alias" class="mb-0">{{ __('Import alias') }}</label>
                    <x-help-popover
                        id="alias-help"
                        :subject="__('Import alias')"
                        :content="__('One name per line, used to recognize this account in imported files and documents. The last four digits of a card also work.')"
                    />
                </div>
                <div class="col-sm-9">
                            <textarea
                                    class="form-control"
                                    id="alias"
                                    name="alias"
                                    aria-describedby="alias-help"
                            >{{old('alias', $account->alias ?? '' )}}</textarea>
                </div>
            </div>

            <div class="row mb-3">
                <label for="default_date_range" class="col-form-label col-sm-3">
                    {{ __('Default date range for transaction history') }}
                </label>
                <div class="col-sm-9">
                    <select
                        class="form-select"
                        id="default_date_range"
                        name="config[default_date_range]"
                    >
                        <option value="">{{ __('Inherit user setting') }}</option>
                        <option value="none">{{ __("Don't load data by default") }}</option>
                        @foreach (config('yaffa.account_date_presets') as $group)
                            <optgroup label="{{ __($group['label']) }}">
                                @foreach ($group['options'] as $option)
                                    <option
                                        value="{{ $option['value'] }}"
                                        @if (old())
                                            @if (old('config.default_date_range') == $option['value'])
                                                selected="selected"
                                            @endif
                                        @elseif(isset($account))
                                            @if (($account['config']['default_date_range'] ?? null) == $option['value'])
                                                selected="selected"
                                            @endif
                                        @endif
                                    >
                                        {{ __($option['label']) }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="row mb-3">
                <div class="col-form-label col-sm-3">
                    <label for="preferred_file_import_profile_id" class="mb-0">{{ __('Default import profile') }}</label>
                    <x-help-popover
                        id="preferred_file_import_profile_id-help"
                        :subject="__('Default import profile')"
                        :content="__('This profile will be pre-selected when you import QIF or CSV transactions for this account.')"
                    />
                </div>
                <div class="col-sm-9">
                    <select
                        class="form-select"
                        id="preferred_file_import_profile_id"
                        aria-describedby="preferred_file_import_profile_id-help"
                        name="config[preferred_file_import_profile_id]"
                    >
                        <option value="">{{ __('— None —') }}</option>
                        @foreach ($allFileImportProfiles->groupBy('file_type') as $fileType => $profiles)
                            <optgroup label="{{ strtoupper($fileType) }}">
                                @foreach ($profiles as $profile)
                                    <option
                                        value="{{ $profile->id }}"
                                        @if (old())
                                            @if (old('config.preferred_file_import_profile_id') == $profile->id)
                                                selected="selected"
                                            @endif
                                        @elseif(isset($account))
                                            @if (($account->config->preferred_file_import_profile_id ?? null) == $profile->id)
                                                selected="selected"
                                            @endif
                                        @endif
                                    >
                                        {{ $profile->name }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="row mb-3">
                <div id="cash_plan_label" class="col-form-label col-sm-3 pt-0">
                    {{ __('Cash plan') }}
                </div>
                <div class="col-sm-9" role="group" aria-labelledby="cash_plan_label">
                    @foreach ([
                        'cash_plan_included' => [true, __('Review band and verdict in the cash plan'), __('When off, the account still appears in the cash plan, without a band or verdict, and is left out of its totals.')],
                        'cash_plan_credit_line' => [false, __('Credit line'), __('The band is a credit limit: the balance may go down to minus the limit. Ignored when the account is not reviewed.')],
                    ] as $field => [$default, $label, $help])
                        <div class="form-check">
                            <input name="config[{{ $field }}]" type="hidden" value="0">
                            <input
                                id="{{ $field }}"
                                class="form-check-input"
                                name="config[{{ $field }}]"
                                type="checkbox"
                                value="1"
                                aria-describedby="{{ $field }}_help"
                                @checked(old() ? old("config.$field") == '1' : ($account->config->$field ?? $default))
                            >
                            <label for="{{ $field }}" class="form-check-label">{{ $label }}</label>
                            <div id="{{ $field }}_help" class="form-text mt-0">{{ $help }}</div>
                        </div>
                    @endforeach
                    @isset($account->id)
                        {{-- Read-only: the band is edited in the cash plan, next to its proposal; account/form.js formats the amounts --}}
                        <div
                            id="cash-band"
                            class="mt-2"
                            @if ($account->config->cash_band_min !== null)
                                data-min="{{ $account->config->cash_band_min->getAmount()->strippedOfTrailingZeros() }}"
                                data-max="{{ $account->config->cash_band_max->getAmount()->strippedOfTrailingZeros() }}"
                                data-credit-line="{{ $account->config->isCashPlanCreditLine() ? '1' : '0' }}"
                                data-currency="{{ json_encode($account->config->currency->only(['iso_code', 'generic_decimal_precision', 'detailed_decimal_precision'])) }}"
                            @endif
                        >
                            <span id="cash-band-text">{{ __('No band set') }}</span>
                            <a href="{{ route('reports.cash-plan') }}" class="ms-1">{{ __('Edit in the cash plan') }}</a>
                        </div>
                    @endisset
                    <div class="form-text">{{ __('Changing either option clears the band stored for the account.') }}</div>
                </div>
            </div>
        </div>
        <div class="card-footer text-end">
            @csrf
            <input name="config_type" type="hidden" value="account">

            <a href="{{ route('account-entity.index', ['type' => 'account']) }}" class="btn btn-secondary cancel confirm-needed">{{ __('Cancel') }}</a>
            <input class="btn btn-primary" type="submit" value="{{ __('Save') }}">
        </div>
    </div>
</form>
@stop
