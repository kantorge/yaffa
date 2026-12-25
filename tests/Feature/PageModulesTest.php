<?php

use App\Models\AccountEntity;
use App\Models\User;
use App\Support\PageModules;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['yaffa.sandbox_mode' => false]);

    // A small fake build, so the expected tags don't depend on the real bundle layout
    $this->publicPath = sys_get_temp_dir() . '/yaffa-page-modules-' . uniqid();
    File::ensureDirectoryExists($this->publicPath . '/build');
    File::put($this->publicPath . '/build/manifest.json', json_encode([
        'resources/sass/theme-modern.scss' => ['src' => 'resources/sass/theme-modern.scss', 'file' => 'assets/theme-modern.css', 'isEntry' => true],
        'resources/sass/theme-classic.scss' => ['src' => 'resources/sass/theme-classic.scss', 'file' => 'assets/theme-classic.css', 'isEntry' => true],
        'resources/js/app.js' => ['src' => 'resources/js/app.js', 'file' => 'assets/app.js', 'isEntry' => true, 'imports' => ['_shared.js'], 'css' => ['assets/app.css']],
        '_shared.js' => ['file' => 'assets/shared.js'],
        'resources/js/dashboard/index.js' => [
            'file' => 'assets/dashboard.js',
            'imports' => ['resources/js/app.js', '_shared.js', '_chart.js'],
            'css' => ['assets/dashboard.css'],
        ],
        '_chart.js' => ['file' => 'assets/chart.js', 'css' => ['assets/chart.css']],
        'resources/js/transactions/investment.js' => ['file' => 'assets/investment.js'],
        'node_modules/datatables.net-plugins/i18n/en-GB.mjs' => ['file' => 'assets/en-GB.js'],
        'node_modules/datatables.net-plugins/i18n/hu.mjs' => ['file' => 'assets/hu.js'],
        'translations/en.js' => ['file' => 'assets/translations-en.js'],
    ]));
    $this->app->usePublicPath($this->publicPath);
});

afterEach(function () {
    File::deleteDirectory($this->publicPath);
});

/**
 * Render the tags as they would be for a request to a route with the given name.
 */
function pageModuleTags(string $routeName, string $viewModule = ''): string
{
    Route::get('/__page-modules-test', fn () => PageModules::tags($viewModule)->toHtml())->name($routeName);

    return test()->get('/__page-modules-test')->assertOk()->getContent();
}

it('preloads the page module of a known route with its imports and CSS, but not the entry\'s own files', function () {
    $html = pageModuleTags('home');

    expect($html)
        ->toContain('<meta name="yaffa-page-modules" content="dashboard/index">')
        ->toContain('<link rel="modulepreload" href="' . asset('build/assets/dashboard.js') . '" />')
        ->toContain('<link rel="modulepreload" href="' . asset('build/assets/chart.js') . '" />')
        ->toContain('<link rel="preload" as="style" crossorigin href="' . asset('build/assets/dashboard.css') . '" />')
        ->toContain('<link rel="preload" as="style" crossorigin href="' . asset('build/assets/chart.css') . '" />')
        ->not->toContain('assets/app.js')
        ->not->toContain('assets/app.css')
        ->not->toContain('assets/shared.js');
});

it('preloads only the DataTables language file for a route without a page module', function () {
    $html = pageModuleTags('some.unmapped.route');

    expect($html)->not->toContain('yaffa-page-modules')
        ->and(mb_substr_count($html, '<link'))->toBe(1)
        ->and($html)->toContain('assets/en-GB.js');
});

it('preloads the DataTables language file of the user\'s language, falling back to English', function (?string $language, string $file) {
    if ($language !== null) {
        $this->actingAs(User::factory()->make(['language' => $language]));
    }

    expect(pageModuleTags('home'))->toContain("assets/{$file}");
})->with([
    'Hungarian user' => ['hu', 'hu.js'],
    'unknown language' => ['xx', 'en-GB.js'],
    'guest' => [null, 'en-GB.js'],
]);

it('lets a view-declared module win over the route map', function () {
    expect(pageModuleTags('home', 'transactions/investment'))
        ->toContain('content="transactions/investment"')
        ->toContain('assets/investment.js')
        ->not->toContain('assets/dashboard.js');
});

it('adds the sandbox modules in sandbox mode', function () {
    config(['yaffa.sandbox_mode' => true]);

    expect(PageModules::resolve('login'))->toBe(['auth/login', 'sandbox-components/login-helper'])
        ->and(PageModules::resolve('home'))->toBe(['dashboard/index', 'sandbox-components/reset-timer'])
        ->and(PageModules::resolve(null))->toBe(['sandbox-components/reset-timer']);
});

it('only prints the module list while the Vite dev server is running', function () {
    File::put($this->publicPath . '/hot', 'http://localhost:5173');

    expect(mb_trim(pageModuleTags('home')))->toBe('<meta name="yaffa-page-modules" content="dashboard/index">');
});

it('maps only existing routes to existing modules', function () {
    $map = json_decode(File::get(resource_path('js/page-modules.json')), true);

    foreach ($map['routes'] as $routeName => $module) {
        expect(Route::has($routeName))->toBeTrue("Route {$routeName} does not exist")
            ->and(resource_path("js/{$module}.js"))->toBeFile();
    }

    foreach ($map['dataTablesLanguages'] as $file) {
        expect(base_path("node_modules/datatables.net-plugins/i18n/{$file}.mjs"))->toBeFile();
    }
});

it('declares only existing modules in views', function () {
    $declared = collect(File::allFiles(resource_path('views')))
        ->flatMap(fn ($file) => preg_match_all("/@section\('page_module', '([^']+)'( \. \\\$type)?\)/", $file->getContents(), $m, PREG_SET_ORDER) ? $m : [])
        ->flatMap(fn ($match) => isset($match[2]) ? [$match[1] . 'standard', $match[1] . 'investment'] : [$match[1]]);

    expect($declared)->not->toBeEmpty();
    $declared->each(fn ($module) => expect(resource_path("js/{$module}.js"))->toBeFile());
});

it('tells app.js which module the rendered view needs', function () {
    $user = User::factory()->create(['language' => 'en']);
    $payee = AccountEntity::factory()->asPayee($user)->create();

    // account-entity.show serves both accounts and payees; the view decides
    $this->actingAs($user)
        ->get(route('account-entity.show', ['account_entity' => $payee->id]))
        ->assertOk()
        ->assertSee('<meta name="yaffa-page-modules" content="payee/show">', false);
});
