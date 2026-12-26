<?php

use Illuminate\Validation\Rules\Password;

it('offers every language with its flag and native name on the auth pages', function (string $route) {
    $html = $this->get(route($route))->assertOk()->getContent();

    foreach (config('app.available_languages') as $code => $name) {
        expect($html)->toContain('href="?language=' . $code . '"')->toContain($name);
    }
})->with(['login', 'register', 'password.request']);

it('has translation files and a bundled flag for every language', function () {
    preg_match('/\$flag-icons-included-countries: \((.*)\);/', file_get_contents(resource_path('sass/_app.scss')), $flags);

    foreach (array_keys(config('app.available_languages')) as $code) {
        expect(lang_path("{$code}.json"))->toBeFile()
            ->and(lang_path("{$code}/validation.php"))->toBeFile()
            ->and($flags[1])->toContain('"' . ($code === 'en' ? 'gb' : $code) . '"');
    }
});

it('switches the login page to Spanish and marks it as current', function () {
    $this->get('/login?language=es')
        ->assertOk()
        ->assertSee('<html lang="es"', false)
        ->assertSee('Iniciar sesión')
        ->assertSee('Idioma: Español');
});

it('preselects a locale matching the current language on the registration page', function (string $language, string $locale) {
    $html = $this->get('/register?language=' . $language)->assertOk()->getContent();

    expect($html)->toMatch('/<option value="' . $locale . '"\s+selected/')
        ->and(preg_match_all('/<option value="[a-z]{2}-[A-Z]{2}"\s+selected/', $html))->toBe(1);
})->with([['en', 'en-GB'], ['es', 'es-ES'], ['hu', 'hu-HU']]);

it('keeps the submitted locale after a failed registration', function () {
    $this->from('/register?language=es')
        ->followingRedirects()
        ->post('/register', ['language' => 'es', 'locale' => 'es-MX'])
        ->assertSee('<option value="es-MX" selected', false);
});

it('explains a weak password in every language', function (string $language) {
    app()->setLocale($language);

    $rule = Password::min(8)->letters()->mixedCase()->numbers()->symbols();
    $messages = collect(['aaaaaaaaaa', '1111111111'])
        ->flatMap(fn ($password) => validator(['password' => $password], ['password' => $rule])->errors()->all());

    expect($messages)->not->toBeEmpty();
    $messages->each(fn ($message) => expect($message)->not->toContain('validation.'));
})->with(['en', 'es', 'fr', 'hu', 'pl']);
