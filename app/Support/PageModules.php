<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;

/**
 * Decides which page modules app.js loads (route map in resources/js/page-modules.json,
 * or a view's `page_module` section), and preloads them with their static imports and CSS,
 * plus the DataTables language file, so they download in parallel with app.js.
 */
class PageModules
{
    private const string ENTRY = 'resources/js/app.js';

    /**
     * @return list<string> module paths relative to resources/js, without extension
     */
    public static function resolve(?string $routeName, string $viewModule = ''): array
    {
        $modules = [];
        $pageModule = $viewModule !== '' ? $viewModule : (self::map()['routes'][$routeName] ?? null);
        if ($pageModule) {
            $modules[] = $pageModule;
        }

        if (config('yaffa.sandbox_mode')) {
            $modules[] = $routeName === 'login' ? 'sandbox-components/login-helper' : 'sandbox-components/reset-timer';
        }

        return $modules;
    }

    /**
     * Same language → file resolution as resources/js/shared/lib/i18n/datatables.js, English as fallback.
     */
    public static function dataTablesLanguageSource(?string $language): string
    {
        $files = self::map()['dataTablesLanguages'];

        return 'node_modules/datatables.net-plugins/i18n/' . ($files[mb_strtolower((string) $language)] ?? $files['en']) . '.mjs';
    }

    public static function tags(string $viewModule = ''): HtmlString
    {
        $modules = self::resolve(Route::currentRouteName(), mb_trim($viewModule));
        $html = $modules ? '<meta name="yaffa-page-modules" content="' . e(implode(' ', $modules)) . '">' : '';

        $manifestPath = public_path('build/manifest.json');
        if (Vite::isRunningHot() || !is_file($manifestPath)) {
            return new HtmlString($html);
        }

        // ponytail: decodes the manifest a second time per request (Vite keeps its copy protected); cache if it ever shows up in profiles
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $sources = array_map(fn (string $module) => "resources/js/{$module}.js", $modules);
        $sources[] = self::dataTablesLanguageSource(Auth::user()?->language);

        // The entry's own files are already preloaded by @vite
        $files = array_diff(self::files($manifest, $sources), self::files($manifest, [self::ENTRY]));

        foreach ($files as $file) {
            $href = e(asset("build/{$file}"));
            // crossorigin matches the <link rel="stylesheet"> Vite's runtime inserts, so the preload is reused
            $html .= str_ends_with($file, '.css')
                ? "<link rel=\"preload\" as=\"style\" crossorigin href=\"{$href}\" />"
                : "<link rel=\"modulepreload\" href=\"{$href}\" />";
        }

        return new HtmlString($html);
    }

    /**
     * Files of the given manifest chunks and of their static imports, CSS included, nearest first.
     *
     * @param  array<string, array<string, mixed>>  $manifest
     * @param  list<string>  $keys
     * @return list<string>
     */
    private static function files(array $manifest, array $keys): array
    {
        $files = [];
        $seen = [];
        while ($keys) {
            $key = array_shift($keys);
            if (isset($seen[$key]) || !isset($manifest[$key])) {
                continue;
            }
            $seen[$key] = true;
            $files[] = $manifest[$key]['file'];
            array_push($files, ...($manifest[$key]['css'] ?? []));
            array_push($keys, ...($manifest[$key]['imports'] ?? []));
        }

        return array_values(array_unique($files));
    }

    /**
     * @return array{routes: array<string, string>, dataTablesLanguages: array<string, string>}
     */
    private static function map(): array
    {
        static $map;

        return $map ??= json_decode((string) file_get_contents(resource_path('js/page-modules.json')), true);
    }
}
