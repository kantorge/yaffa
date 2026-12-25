<?php

use App\Enums\Theme;
use App\Models\User;
use Illuminate\Support\Facades\DB;

const THEME_STATE = "[document.documentElement.dataset.themeLook, document.documentElement.getAttribute('data-coreui-theme'), document.querySelectorAll('#theme-stylesheet').length].join()";

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
});

it('switches the theme without losing form entries, and remembers it for the login page', function () {
    $this->actingAs($this->user);
    $page = visit('/transactions/create/standard');
    $this->waitUntil($page, THEME_STATE . " === 'modern,light,1' && document.querySelector('#standard-comment')");
    $page->type('#standard-comment', 'Keep me')->select('#theme-select', 'classic-dark');

    $this->waitUntil($page, THEME_STATE . " === 'classic,dark,1' && !document.querySelector('#theme-select').disabled");
    $page->assertValue('#standard-comment', 'Keep me');
    expect($this->user->fresh()->theme)->toBe(Theme::ClassicDark);

    $page->script("() => document.querySelector('form[action$=\"/logout\"]').submit()");
    $this->waitUntil($page, "document.querySelector('.auth-brand-panel')");
    $this->waitUntil($page, THEME_STATE . " === 'classic,dark,1'");
});

it('follows the color mode of the system', function () {
    $this->actingAs($this->user);
    $page = visit('/')->inDarkMode();

    $this->waitUntil($page, THEME_STATE . " === 'modern,dark,1'");
});

it('takes over the color mode an existing user had stored in the browser', function () {
    DB::table('users')->where('id', $this->user->id)->update(['theme' => null]);
    $this->actingAs($this->user->fresh());
    $page = visit('/');
    $this->waitUntil($page, THEME_STATE . " === 'classic,light,1'");
    $page->script("() => localStorage.setItem('yaffa-color-mode', 'dark')");

    $page->navigate('/categories');
    $this->waitUntil($page, THEME_STATE . " === 'classic,dark,1' && localStorage.getItem('yaffa-color-mode') === null");
    expect($this->user->fresh()->theme)->toBe(Theme::ClassicDark);
    $page->assertValue('#theme-select', 'classic-dark');
});
