<?php

use App\Http\Middleware\SetLocale;
use App\Models\User;

it('keeps the user\'s language on the login page after logout', function () {
    $user = User::factory()->create(['language' => 'es']);

    $cookie = $this->actingAs($user)->post(route('logout'))
        ->assertCookie(SetLocale::COOKIE, 'es')
        ->getCookie(SetLocale::COOKIE);
    $this->assertGuest();

    $this->withCookie(SetLocale::COOKIE, $cookie->getValue())
        ->get(route('login'))
        ->assertSee('<html lang="es"', false);
});

it('remembers the language picked by a guest, over the earlier one', function () {
    $this->withCookie(SetLocale::COOKIE, 'hu')
        ->get('/login?language=es')
        ->assertSee('<html lang="es"', false)
        ->assertCookie(SetLocale::COOKIE, 'es');
});

it('prefers the user setting over the cookie, and updates the cookie', function () {
    $user = User::factory()->create(['language' => 'fr']);

    $this->actingAs($user)->withCookie(SetLocale::COOKIE, 'es')
        ->get(route('user.settings'))
        ->assertSee('<html lang="fr"', false)
        ->assertCookie(SetLocale::COOKIE, 'fr');
});

it('ignores unsupported languages', function () {
    app()->setLocale('en');

    $this->withCookie(SetLocale::COOKIE, '../xx')
        ->get('/login?language[]=es')
        ->assertOk()
        ->assertSee('<html lang="en"', false)
        ->assertCookieMissing(SetLocale::COOKIE);
});

it('does not send the cookie again when it is unchanged', function () {
    $this->withCookie(SetLocale::COOKIE, 'es')
        ->get(route('login'))
        ->assertSee('<html lang="es"', false)
        ->assertCookieMissing(SetLocale::COOKIE);
});
