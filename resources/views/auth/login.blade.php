@extends('template.layouts.auth')

@section('content')
    <div class="auth-page-bg min-vh-100 d-flex flex-row align-items-center">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="card-group d-block d-md-flex row">
                        <div class="card col-md-7 p-4 mb-0">
                            <div class="card-body">
                                @include('template.components.language-selector')

                                <h1>
                                    {{ __('Login') }}
                                </h1>
                                <p class="text-medium-emphasis">
                                    {{ __('Sign in to start your session') }}
                                </p>

                                @includeWhen(config('yaffa.sandbox_mode'), 'template.sandbox-components.login-helper')

                                <form method="POST" action="{{ route('login') }}">
                                    @csrf

                                    @include('auth.components.email', ['autofocus' => true])

                                    @include('auth.components.password')

                                    <div class="row">
                                        <div class="col-5">
                                            <button class="btn btn-primary px-4" type="submit" dusk="login-button" id="login">
                                                {{ __('Login') }}
                                            </button>
                                        </div>
                                        <div class="col-7 text-end">
                                            <a href="{{ route('password.request') }}" class="btn" role="button">
                                                {{ __('Forgot Your Password?') }}
                                            </a>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                        <div class="card col-md-5 auth-brand-panel py-5">
                            <div class="card-body text-center">
                                <div>
                                    <h2>
                                        <img src="{{ asset('images/logo.png')}}" alt="YAFFA Logo">
                                        YAFFA
                                    </h2>
                                    <p>
                                        {{ __('YAFFA is an easy to use personal finance tracker.') }}
                                    </p>
                                    <a href="{{ route('register') }}" class="btn btn-outline-primary mt-3">
                                        {{ __('Register a new account') }}
                                    </a>
                                    <a href="https://yaffa.cc/" target="_blank" class="btn btn-link mt-3">
                                        {{ __('Learn more') }}
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection