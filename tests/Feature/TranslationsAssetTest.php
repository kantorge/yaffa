<?php

use App\Http\View\Composers\JavaScriptVariablesComposer;
use App\Models\User;
use Illuminate\Support\Facades\File;

/**
 * @return array<string, mixed> the Vite manifest of the current build
 */
function builtManifest(): array
{
    return json_decode(File::get(public_path('build/manifest.json')), true);
}

it('builds one content-hashed translations script per language file', function () {
    $manifest = builtManifest();
    $languages = collect(File::glob(lang_path('*.json')))->map(fn ($file) => basename($file, '.json'));

    expect($languages)->toContain('en', 'es', 'fr', 'hu', 'pl');

    foreach ($languages as $language) {
        $file = $manifest["translations/{$language}.js"]['file'] ?? null;

        expect($file)->toMatch("#^assets/translations-{$language}-[\\w-]{8}\\.js$#");

        // window.YAFFA.config.translations=JSON.parse("<the language file as a JS string>");
        $script = File::get(public_path("build/{$file}"));
        expect($script)->toStartWith('window.YAFFA.config.translations=JSON.parse(');
        $jsString = mb_substr(mb_trim($script), mb_strlen('window.YAFFA.config.translations=JSON.parse('), -2);

        expect(json_decode(json_decode($jsString), true))
            ->toBe(json_decode(File::get(lang_path("{$language}.json")), true));
    }
})->skip(fn () => !is_file(public_path('build/manifest.json')), 'Needs a production build (npm run build)');

it('picks the app locale\'s translations, then the fallback locale\'s, then none', function (string $locale, string $fallback, ?string $expected) {
    app()->setLocale($locale);
    config(['app.fallback_locale' => $fallback]);

    expect(JavaScriptVariablesComposer::translationsLocale())->toBe($expected);
})->with([
    'existing language' => ['hu', 'en', 'hu'],
    'language without a file' => ['de', 'en', 'en'],
    'no file at all' => ['de', 'xx', null],
]);

it('loads the user\'s translations as a deferred script instead of embedding them', function () {
    $user = User::factory()->create(['language' => 'hu']);

    $html = $this->actingAs($user)->get(route('user.settings'))->assertOk()->getContent();

    $script = '<script defer fetchpriority="high" src="' . asset('build/' . builtManifest()['translations/hu.js']['file']) . '"></script>';
    expect($html)->toContain($script)
        ->and(mb_strpos($html, $script))->toBeLessThan(mb_strpos($html, '/build/assets/app-'))
        ->and($html)->not->toContain('"translations":')
        // a translation the settings page itself doesn't render
        ->and($html)->not->toContain('Nincs adatszolgáltató');
})->skip(fn () => !is_file(public_path('build/manifest.json')), 'Needs a production build (npm run build)');
