<?php

use App\Enums\Theme;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;

use function Amp\delay;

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

it('keeps the current theme when the new one cannot be loaded or saved', function (string $breakIt) {
    $this->actingAs($this->user);
    $page = visit('/categories');
    $this->waitUntil($page, THEME_STATE . " === 'modern,light,1'");
    $page->script("() => { {$breakIt} }");
    $page->select('#theme-select', 'classic-dark');

    $this->waitUntil($page, "document.querySelector('.toast') && !document.querySelector('#theme-select').disabled");
    $page->assertScript(THEME_STATE, 'modern,light,1')
        ->assertValue('#theme-select', 'modern-system');
    expect($this->user->fresh()->theme)->toBe(Theme::ModernSystem);
})->with([
    'stylesheet' => "document.querySelector('#theme-stylesheet').dataset.classic = '/missing.css'",
    'saving' => 'window.axios.put = () => Promise.reject(new Error())',
]);

it('keeps the theme chosen while the old color mode is still being saved', function () {
    DB::table('users')->where('id', $this->user->id)->update(['theme' => null]);
    $this->actingAs($this->user->fresh());

    // Hold back the response of the first save
    $release = false;
    $saved = [];
    $this->app['events']->listen(RequestHandled::class, function (RequestHandled $event) use (&$release, &$saved) {
        if (! $event->request->is('api/v1/users/me/theme')) {
            return;
        }
        $saved[] = $event->request->input('theme');
        while (! $release) {
            delay(0.05);
        }
    });

    $page = visit('/');
    $this->waitUntil($page, THEME_STATE . " === 'classic,light,1'");
    $page->script("() => localStorage.setItem('yaffa-color-mode', 'dark')");
    $page->navigate('/categories');
    $this->waitUntil($page, "document.querySelector('#theme-select').value === 'classic-dark'");
    $page->select('#theme-select', 'modern-light');
    $this->waitUntil($page, "document.querySelector('#theme-select').disabled");
    expect($saved)->toBe(['classic-dark']);
    $release = true;

    $this->waitUntil($page, THEME_STATE . " === 'modern,light,1' && !document.querySelector('#theme-select').disabled");
    expect($saved)->toBe(['classic-dark', 'modern-light'])
        ->and($this->user->fresh()->theme)->toBe(Theme::ModernLight);
});
