<?php

use App\Models\InvestmentPrice;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;

use function Amp\delay;

const AMCHARTS_DRAWN = "[...document.querySelectorAll('svg')].some((svg) => svg.innerHTML.includes('amCharts'))";

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
});

// amCharts is loaded on demand (loadAmCharts.js), so a page can load without errors and still have no chart
it('draws the chart', function (Closure $url) {
    $page = visit($url->call($this, $this->user));

    $this->waitUntil($page, AMCHARTS_DRAWN, 20000);
    $page->assertNoJavaScriptErrors();
})->with([
    'dashboard' => [fn () => route('home')],
    'cashflow' => [fn () => route('reports.cashflow')],
    'cash plan' => [fn () => route('reports.cash-plan')],
    'budget chart' => [fn () => route('reports.budgetchart')],
    'investment timeline' => [fn () => route('reports.investment_timeline')],
    'payee' => [fn (User $user) => route('account-entity.show', $user->payees()->firstOrFail())],
    'category' => [fn (User $user) => route('categories.show', $user->categories()->firstOrFail())],
    'currency rates' => [fn (User $user) => route('currency-rate.index', [
        'from' => $user->currencies()->whereNull('base')->firstOrFail(),
        'to' => $user->currencies()->where('base', true)->firstOrFail(),
    ])],
    'investment' => [function (User $user) {
        // The demo data has no prices, and the price chart is only shown with data
        $investment = $user->investments()->firstOrFail();
        foreach ([1, 2, 3] as $daysAgo) {
            InvestmentPrice::factory()->create([
                'investment_id' => $investment->id,
                'date' => now()->subDays($daysAgo)->toDateString(),
            ]);
        }

        return route('investments.show', $investment);
    }],
])->group('extended');

it('explains when the cash plan chart cannot be drawn, and draws it on retry', function () {
    $page = visit(route('reports.cash-plan'));
    $this->waitUntil($page, AMCHARTS_DRAWN, 20000);

    // The next draw fails once, when it reads the user's settings
    $page->script("() => {
        const settings = window.YAFFA.userSettings;
        Object.defineProperty(window.YAFFA, 'userSettings', {
            configurable: true,
            get() {
                Object.defineProperty(window.YAFFA, 'userSettings', { value: settings, writable: true, configurable: true });
                throw new Error('drawing failed');
            },
        });
        document.dispatchEvent(new Event('yaffa:colorModeChange'));
    }");
    $this->waitUntil($page, "document.querySelector('#cashPlanApp [role=alert] button') !== null");
    $page->assertSee('The chart could not be displayed.');

    $page->script("() => document.querySelector('#cashPlanApp [role=alert] button').click()");
    $this->waitUntil($page, "document.querySelector('#cashPlanApp [role=alert]') === null && " . AMCHARTS_DRAWN, 20000);
})->group('extended');

it('applies a timeline filter that was changed while the data was still loading', function () {
    // Hold the data response back until the filter is set
    $release = false;
    $this->app['events']->listen(RequestHandled::class, function (RequestHandled $event) use (&$release) {
        while (!$release && $event->request->is('api/v1/investments/timeline')) {
            delay(0.05);
        }
    });

    $page = visit(route('reports.investment_timeline'));
    $this->waitUntil($page, "document.querySelector('#investment-group-tree-container .jstree-clicked')");
    $page->script("() => {
        const input = document.getElementById('table_filter_search_text');
        input.value = 'no such investment';
        input.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));
    }");
    $release = true;

    // amCharts renders each investment's bar as a menuitem
    $this->waitUntil($page, 'window.chartData.length > 0');
    $this->waitUntil($page, AMCHARTS_DRAWN . " && document.querySelectorAll('#chart [role=menuitem]').length === 0");
    $page->assertNoJavaScriptErrors();

    $page->script("() => {
        const input = document.getElementById('table_filter_search_text');
        input.value = '';
        input.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));
    }");
    $this->waitUntil($page, "document.querySelectorAll('#chart [role=menuitem]').length === window.chartData.length");
})->group('extended');
