<?php

use App\Models\InvestmentPrice;
use App\Models\Transaction;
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
    'dashboard' => [function (User $user) {
        // The dashboard chart shows the current month, where the random demo data can have no transactions
        Transaction::factory()->withdrawal($user)->create(['date' => now()->toDateString()]);

        return route('home');
    }],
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
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }");
    $release = true;

    // amCharts renders each investment's bar as a menuitem
    $this->waitUntil($page, 'window.chartData.length > 0');
    $this->waitUntil($page, AMCHARTS_DRAWN . " && document.querySelectorAll('#chart [role=menuitem]').length === 0");
    $page->assertNoJavaScriptErrors();

    $page->script("() => {
        const input = document.getElementById('table_filter_search_text');
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }");
    $this->waitUntil($page, "document.querySelectorAll('#chart [role=menuitem]').length === window.chartData.length");
})->group('extended');

it('keeps the axis of the running total when the theme changes', function () {
    // Labels of the second value axis, on the right of the chart
    $rightLabels = "(() => { const box = document.querySelector('#chartdiv').getBoundingClientRect();"
        . " return [...document.querySelectorAll('#chartdiv text')].filter((el) => /\\d/.test(el.textContent)"
        . " && el.checkVisibility({ visibilityProperty: true, opacityProperty: true })"
        . " && el.getBoundingClientRect().left > box.right - 100 && el.getBoundingClientRect().top < box.bottom - 120"
        . " && el.getBoundingClientRect().top > box.top + 80).length; })()";
    $allLabels = "[...document.querySelectorAll('#chartdiv text')].filter((el) => /\\d/.test(el.textContent)).length";
    $switchTo = function (object $page, string $theme, string $mode) {
        $page->script("() => document.querySelector('#chartdiv svg').setAttribute('data-old', '')");
        $page->select('#theme-select', $theme);
        $this->waitUntil($page, "document.documentElement.getAttribute('data-coreui-theme') === '{$mode}' && !document.querySelector('#chartdiv svg[data-old]')");
    };

    $page = visit(route('reports.cashflow'));
    $this->waitUntil($page, AMCHARTS_DRAWN . " && !document.querySelector('#btnReload').disabled", 20000);
    // The demo data has no monthly summaries, and an axis without data has no labels
    $page->script("() => {
        const chartData = ['2025-01-01', '2025-02-01', '2025-03-01'].map((month, i) => ({
            month, account_balance: 100 * (i + 1), account_balance_running_total: 5000 * (i + 1), investment_value: 50,
        }));
        window.fetch = async () => new Response(JSON.stringify({ chartData }));
        document.querySelector('#btnReload').click();
    }");
    $this->waitUntil($page, "{$allLabels} > 5 && {$rightLabels} === 0");
    $switchTo($page, 'modern-dark', 'dark');
    $this->waitUntil($page, "{$allLabels} > 5 && {$rightLabels} === 0");

    $page->click('label[for="singleAxis"]');
    $this->waitUntil($page, "{$rightLabels} > 1");
    $switchTo($page, 'modern-light', 'light');
    $this->waitUntil($page, "{$rightLabels} > 1");
    $page->assertNoJavaScriptErrors();
})->group('extended');

/** Loads three months into the cash flow chart: a change of 100 each, so the balance stays far below the band */
function loadCashflow(object $page, string $band): void
{
    $page->script("() => {
        document.querySelector('#chartdiv svg').setAttribute('data-old', '');
        const chartData = ['2025-01-01', '2025-02-01', '2025-03-01'].map((month, i) => ({
            month, account_balance: 100, account_balance_running_total: 100 * (i + 1), investment_value: 0,
        }));
        window.fetch = async () => new Response(JSON.stringify({ chartData, band: {$band} }));
        document.querySelector('#btnReload').click();
    }");
}

const CASHFLOW_REDRAWN = "document.querySelector('#chartdiv svg') && !document.querySelector('#chartdiv svg[data-old]')";

it('shows the cash band on the axis of the running total, only when the response has one', function () {
    // The highest visible label of the value axis on one side of the chart, -1 without labels
    $axisMax = fn (string $side) => "(() => { const box = document.querySelector('#chartdiv').getBoundingClientRect();"
        . " return Math.max(-1, ...[...document.querySelectorAll('#chartdiv text')].filter((el) => {"
        . " const rect = el.getBoundingClientRect();"
        . " return /^\\D*[\\d.,\\s]+\\D*$/.test(el.textContent) && el.checkVisibility({ visibilityProperty: true, opacityProperty: true })"
        . " && rect.top > box.top + 80 && rect.top < box.bottom - 120"
        . " && " . ($side === 'left' ? 'rect.right < box.left + 140' : 'rect.left > box.right - 100')
        . "; }).map((el) => Number(el.textContent.replace(/\\D/g, '')))); })()";
    $legend = "[...document.querySelectorAll('#chartdiv text')].some((el) => el.textContent.trim() === '" . __('Cash plan band') . "')";
    // Only the monthly changes (100) are left on the left axis: with the running total it would reach 300
    $separated = "{$axisMax('right')} >= 5000 && {$axisMax('left')} >= 100 && {$axisMax('left')} < 300";

    // The axis titles: text without digits, outside the legend. That of a disabled axis has no size.
    $titles = fn (string ...$expected) => "JSON.stringify([...document.querySelectorAll('#chartdiv text')]"
        . ".filter((el) => !el.closest('[role=switch]') && !/\\d/.test(el.textContent) && el.getBoundingClientRect().width > 0"
        . " && el.checkVisibility({ visibilityProperty: true, opacityProperty: true }))"
        . ".map((el) => el.textContent.trim())) === JSON.stringify(" . json_encode($expected, JSON_UNESCAPED_SLASHES) . ')';
    $separateTitles = $titles(__('Monthly balance change') . ' /', __('Investment value'), __('Running total'));

    $page = visit(route('reports.cashflow'));
    $this->waitUntil($page, AMCHARTS_DRAWN . " && !document.querySelector('#btnReload').disabled", 20000);

    loadCashflow($page, '{ min: 2000, max: 5000 }');
    $this->waitUntil($page, CASHFLOW_REDRAWN . " && {$titles(__('Amount'))} && {$legend} && {$axisMax('left')} >= 5000 && {$axisMax('right')} === -1");

    $page->click('label[for="singleAxis"]');
    $this->waitUntil($page, "{$separated} && {$separateTitles}");

    $page->script("() => document.querySelector('#chartdiv svg').setAttribute('data-old', '')");
    $page->select('#theme-select', 'modern-dark');
    $this->waitUntil($page, CASHFLOW_REDRAWN . " && {$legend} && {$separated} && {$separateTitles}");

    loadCashflow($page, 'null');
    $this->waitUntil($page, CASHFLOW_REDRAWN . " && !{$legend} && {$axisMax('right')} >= 300 && {$axisMax('right')} < 5000");
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('keeps series hidden in the legend of the cash flow chart when it is rebuilt', function () {
    $item = fn (string $name) => "[...document.querySelectorAll('#chartdiv [role=switch]')].find((el) => el.textContent.includes('{$name}'))";
    $state = fn (string $name, string $checked) => "{$item($name)}?.getAttribute('aria-checked') === '{$checked}'";
    $toggle = fn (object $page, string $name) => $page->script("() => {
        const item = {$item($name)};
        item.focus();
        for (const type of ['keydown', 'keyup']) {
            item.dispatchEvent(new KeyboardEvent(type, { key: 'Enter', code: 'Enter', keyCode: 13, which: 13, bubbles: true }));
        }
    }");
    $band = __('Cash plan band');
    $total = __('Running total');
    $monthly = __('Monthly balance change');

    $page = visit(route('reports.cashflow'));
    $this->waitUntil($page, AMCHARTS_DRAWN . " && !document.querySelector('#btnReload').disabled", 20000);

    loadCashflow($page, '{ min: 2000, max: 5000 }');
    $this->waitUntil($page, CASHFLOW_REDRAWN . " && {$state($band, 'true')} && {$state($total, 'true')}");
    $toggle($page, $band);
    $toggle($page, $total);
    $this->waitUntil($page, "{$state($band, 'false')} && {$state($total, 'false')}");

    // Without a band, and with one again
    loadCashflow($page, 'null');
    $this->waitUntil($page, CASHFLOW_REDRAWN . " && !{$item($band)} && {$state($total, 'false')} && {$state($monthly, 'true')}");
    loadCashflow($page, '{ min: 2000, max: 5000 }');
    $this->waitUntil($page, CASHFLOW_REDRAWN . " && {$state($band, 'false')} && {$state($total, 'false')} && {$state($monthly, 'true')}");

    // A series that is shown again stays shown
    $toggle($page, $total);
    $this->waitUntil($page, $state($total, 'true'));
    loadCashflow($page, '{ min: 2000, max: 5000 }');
    $this->waitUntil($page, CASHFLOW_REDRAWN . " && {$state($band, 'false')} && {$state($total, 'true')}");
    $page->assertNoJavaScriptErrors();
})->group('extended');
