@extends('template.layouts.auth')

@section('content')
<div class="auth-page-bg min-vh-100 d-flex flex-row align-items-center">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card mb-4 mx-4">
                    <div class="card-body p-4">
                        @include('template.components.flag-bar')
                        <h1>{{ __('Register') }}</h1>
                        <p class="text-medium-emphasis">{{ __('Create an account to start using YAFFA') }}</p>
                        <form
                                method="POST"
                                action="{{ route('register') }}"
                                autocomplete="off"
                        >
                            @csrf

                            @include('auth.components.email', ['autofocus' => false])

                            <div class="input-group mb-3">
                                <span class="input-group-text">
                                    <i class="fa-regular fa-fw fa-user"></i>
                                </span>
                                <input
                                    @class([
                                        'form-control',
                                        'is-invalid' => $errors->has('name'),
                                    ])
                                    id="name"
                                    name="name"
                                    placeholder="{{ __('Name') }}"
                                    required
                                    type="text"
                                    value="{{ old('name') }}"
                                >
                                @error('name')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ __($message) }}</strong>
                                    </span>
                                @enderror
                            </div>

                            @include('auth.components.password')

                            @include('auth.components.password_confirmation')

                            <div class="form-check mb-3">
                                <input
                                        @class([
                                            "form-check-input",
                                        ])
                                        name="tos"
                                        required
                                        type="checkbox"
                                        value="yes"
                                        id="tos"
                                >
                                <label
                                        @class([
                                            "form-check-label",
                                            "is-invalid" => $errors->has('tos'),
                                        ])
                                        for="tos"
                                >
                                    {!! __('I accept the <a href=":toslink" target="_blank">terms of service</a>',
                                            ['toslink' => route('terms')]
                                            ) !!}
                                </label>
                                @error('tos')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                                @enderror
                            </div>

                            <h4
                                class="collapse-control collapsed mt-3"
                                data-coreui-toggle="collapse"
                                data-coreui-target="#customizeOnboarding"
                            >
                                <i class="fa fa-angle-down"></i>
                                {{ __('Customize YAFFA') }}
                            </h4>
                            <div class="collapse" aria-expanded="false" id="customizeOnboarding">
                                <div class="input-group mb-3">
                                    <span class="input-group-text">
                                        <i class="fa-solid fa-fw fa-language"></i>
                                        <span class="ms-2 d-none d-md-block">{{ __('Language') }}</span>
                                    </span>
                                    <select
                                        class="form-select @error('language') is-invalid @enderror"
                                        id="language"
                                        aria-describedby="language-help"
                                        name="language"
                                    >
                                        @foreach ($languages as $code => $language)
                                            <option
                                                value="{{ $code }}"
                                                @if ((old() && old('language') === $code) || Config::get('app.locale') === $code)
                                                    selected="selected"
                                                @endif
                                            >
                                                {{ __($language) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <span class="input-group-text">
                                        <x-help-popover
                                            id="language-help"
                                            :subject="__('Language')"
                                            :content="__('Controls the language used in YAFFA.')"
                                            placement="left"
                                        />
                                    </span>

                                    @error('language')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ __($message) }}</strong>
                                        </span>
                                    @enderror
                                </div>

                                <div class="input-group mb-3">
                                    <span class="input-group-text">
                                        <i class="fa-solid fa-fw fa-globe"></i>
                                        <span class="ms-2 d-none d-md-block">{{ __('Locale') }}</span>
                                    </span>
                                    <select
                                        class="form-select @error('locale') is-invalid @enderror"
                                        id="locale"
                                        aria-describedby="locale-help"
                                        name="locale"
                                    >
                                        @foreach ($locales as $code => $locale)
                                            <option value="{{ $code }}"
                                                @if ((old() && old('locale') === $code) || Config::get('app.locale') === $code)
                                                    selected="selected"
                                                @endif
                                            >
                                                {{ $locale }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <span class="input-group-text">
                                        <x-help-popover
                                            id="locale-help"
                                            :subject="__('Locale')"
                                            :content="__('Controls how numbers, dates, currencies are formatted.')"
                                            placement="left"
                                        />
                                    </span>

                                    @error('locale')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ __($message) }}</strong>
                                        </span>
                                    @enderror
                                </div>

                                <div class="input-group mb-3">
                                    <span class="input-group-text">
                                        <i class="fa-solid fa-fw fa-database"></i>
                                        <span class="ms-2 d-none d-md-block">{{ __('Starting assets') }}</span>
                                    </span>
                                    <select
                                            class="form-select @error('default_data') is-invalid @enderror"
                                            id="default_data"
                                            aria-describedby="default_data-help"
                                            name="default_data"
                                    >
                                        @foreach ($defaultAssetOptions as $key => $value)
                                            <option value="{{ $key }}"
                                                @if (old() && old('default_data') == $key) selected="selected"@endif>
                                                {{ __($value) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <span class="input-group-text">
                                        <x-help-popover
                                            id="default_data-help"
                                            :subject="__('Starting assets')"
                                            :content="__('Creates starter accounts, currencies and categories you can change later.')"
                                            placement="left"
                                        />
                                    </span>

                                    @error('default_data')
                                    <span class="invalid-feedback" role="alert">
                                            <strong>{{ __($message) }}</strong>
                                        </span>
                                    @enderror
                                </div>

                                <div class="input-group mb-3">
                                    <span class="input-group-text">
                                        <i class="fa-solid fa-fw fa-money-bill"></i>
                                        <span class="ms-2 d-none d-md-block">{{ __('Base currency') }}</span>
                                    </span>
                                    <select
                                            class="form-select @error('base_currency') is-invalid @enderror"
                                            id="base_currency"
                                        aria-describedby="base_currency-help"
                                            name="base_currency"
                                    >
                                        @foreach ($availableCurrencies as $key => $value)
                                            <option
                                                    value="{{ $key }}"
                                                    @if (old() && old('base_currency') === $key)
                                                        selected="selected"
                                                    @endif
                                            >
                                                {{ __($value) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <span class="input-group-text">
                                        <x-help-popover
                                            id="base_currency-help"
                                            :subject="__('Base currency')"
                                            :content="__('The currency that is generally used in reports, charts and summaries. You can add several other currencies to fit your needs, and change this setting later.')"
                                            placement="left"
                                        />
                                    </span>

                                    @error('base_currency')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ __($message) }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <button class="btn btn-block btn-success mt-3" type="submit">
                                {{ __('Register') }}
                            </button>
                        </form>
                        <p class="text-medium-emphasis mt-3">
                            {{ __('Do you have an account?') }}
                            <a href="{{ route('login') }}">{{ __('Click here to sign in') }}</a>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
