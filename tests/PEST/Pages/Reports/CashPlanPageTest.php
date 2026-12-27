<?php

use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\AccountEntity;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;

use function Amp\delay;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->user->update(['language' => 'en']);
    $this->actingAs($this->user);
    $this->account = AccountEntity::factory()->asAccount($this->user)->create(['name' => 'AAA plan account', 'active' => true]);
});

const PLAN_READY = "document.querySelector('#cashPlanApp table') !== null";

function planRow(): string
{
    return "[...document.querySelectorAll('#cashPlanApp tbody tr')].find((row) => row.textContent.includes('AAA plan account'))";
}

it('shows a card next to the settings while the summaries are calculated', function () {
    DB::table('job_batches')->insert([
        'id' => 'cash-plan-test', 'name' => CalculateAccountMonthlySummary::batchName($this->user->id, 'account_balance-fact'),
        'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => now()->getTimestamp(),
    ]);

    $page = visit(route('reports.cash-plan'));
    $this->waitForTextIn($page, '#cashPlanApp .row .card [role=status]', 'Account summary calculations are in progress.');

    DB::table('job_batches')->where('id', 'cash-plan-test')->delete();
    $this->waitUntil($page, PLAN_READY, 15000);
    $page->assertScript("document.querySelector('#cashPlanApp [data-testid=cash-plan-busy]') === null", true);
})->group('extended');

it('shows the card during an ordinary load too', function () {
    // Hold the plan back until the card has been seen
    $release = false;
    $this->app['events']->listen(RequestHandled::class, function (RequestHandled $event) use (&$release) {
        while (!$release && $event->request->is('api/v1/reports/cash-plan')) {
            delay(0.05);
        }
    });

    $page = visit(route('reports.cash-plan'));
    $this->waitForTextIn($page, '#cashPlanApp [data-testid=cash-plan-busy]', 'Loading…');
    $release = true;

    $this->waitUntil($page, PLAN_READY);
    $page->assertScript("document.querySelector('#cashPlanApp [data-testid=cash-plan-busy]') === null", true)
        ->assertNoJavaScriptErrors();
})->group('extended');

it('remembers the estimate, shared with the budget check, and keeps its other choices', function () {
    $page = visit(route('reports.budgetchart'));
    $page->script("() => localStorage.setItem('yaffa.budgetSuggestions.prefs', JSON.stringify({ sensitivity: 'high', bias: 'conservative' }))");

    $page->navigate(route('reports.cash-plan'));
    $this->waitUntil($page, PLAN_READY);
    $page->assertValue('#cashPlanBias', 'conservative')
        ->select('#cashPlanBias', 'conservative_rounded');
    $page->assertScript("localStorage.getItem('yaffa.budgetSuggestions.prefs')", '{"sensitivity":"high","bias":"conservative_rounded"}');
})->group('extended');

it('edits an account in place, and hides the band of an account that is not reviewed', function () {
    $page = visit(route('reports.cash-plan'));
    $this->waitUntil($page, PLAN_READY);
    $page->assertScript(planRow() . ".querySelector('.cp-range') !== null", true)
        ->script('() => { window.__noReload = true; ' . planRow() . ".querySelector('button[aria-label=\"Edit account\"]').click(); }");
    $this->waitUntil($page, "document.querySelector('#accountFormModal').classList.contains('show')");
    $page->uncheck('#accountFormModal-cash_plan_included')
        ->click('#accountFormModal button[type=submit]');

    // Hidden by default once it is not reviewed, until the filter asks for it
    $this->waitUntil($page, PLAN_READY . ' && ' . planRow() . ' === undefined', 20000);
    $page->script("() => document.querySelector('#cashPlanVerdict-not_reviewed').click()");
    $this->waitUntil($page, planRow() . ' !== undefined');
    $page->assertScript(planRow() . ".querySelector('.cp-range') === null", true);
    $page->assertScript(planRow() . ".children[2].textContent.trim()", 'Not reviewed')
        ->assertScript(planRow() . ".children[2].querySelector('span').classList.contains('text-muted')", true)
        ->assertScript('window.__noReload', true)
        ->assertNoJavaScriptErrors();

    expect($this->account->config->fresh()->cash_plan_included)->toBeFalse();
})->group('extended');

it('fills the band editor from the proposal, and does not question a band that differs from it', function () {
    // Six months of history, so that there is a proposal
    $payee = AccountEntity::factory()->asPayee($this->user)->create();
    for ($i = 1; $i <= 6; $i++) {
        $transaction = Transaction::factory()->for($this->user)->withdrawal($this->user)
            ->create(['date' => now()->startOfMonth()->subMonths($i)->toDateString(), 'schedule' => false]);
        $transaction->config->update(['account_from_id' => $this->account->id, 'account_to_id' => $payee->id, 'amount_from' => 800, 'amount_to' => 800]);
    }
    $this->account->config->update(['cash_band_min' => 10, 'cash_band_max' => 20]);

    $page = visit(route('reports.cash-plan'));
    $this->waitUntil($page, PLAN_READY);
    $page->assertScript(planRow() . ".querySelector('.fa-triangle-exclamation') === null", true)
        ->assertScript("[...document.querySelectorAll('.cp-dot')].every((dot) => getComputedStyle(dot).backgroundColor !== 'rgba(0, 0, 0, 0)')", true)
        ->script('() => ' . planRow() . ".querySelector('button').click()");

    $editor = "document.querySelector('[data-testid=band-editor]')";
    $this->waitUntil($page, "{$editor} !== null");
    $page->assertScript("[...{$editor}.querySelectorAll('input')].map((input) => input.value).join()", '10,20')
        ->script("() => [...{$editor}.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Use proposal').click()");
    $page->assertScript("[...{$editor}.querySelectorAll('input')].map((input) => input.value).join()", '800,1600')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('opens the account shown on the chart in the cash flow report', function () {
    $page = visit(route('reports.cash-plan'));
    $this->waitUntil($page, PLAN_READY);

    $href = "document.querySelector('[data-testid=chart-cashflow-link]').href";
    $page->assertScript("{$href}.includes('accountEntity')", false)
        ->select('#cashPlanApp .card-header select', (string) $this->account->id);
    $this->waitUntil($page, "{$href}.includes('accountEntity={$this->account->id}')");
})->group('extended');

it('shows a credit line as used credit, not as a band', function (int $limit, string $width, string $color, string $badge) {
    $this->account->config->update(['cash_plan_credit_line' => true, 'opening_balance' => -1800]);
    $this->account->config->update(['cash_band_min' => -$limit, 'cash_band_max' => 0]);
    dispatch_sync(new CalculateAccountMonthlySummary($this->user, 'account_balance-fact', $this->account));

    $page = visit(route('reports.cash-plan'));
    $this->waitUntil($page, PLAN_READY);
    $bar = planRow() . ".querySelector('[data-testid=credit-usage] .progress-bar')";
    $page->assertScript("{$bar}.style.width", $width)
        ->assertScript("{$bar}.classList.contains('{$color}')", true)
        ->assertScript(planRow() . ".querySelector('.cp-range') === null", true)
        ->assertScript(planRow() . ".children[2].textContent.includes('Peak debt')", true)
        ->assertScript(planRow() . ".children[3].textContent.includes('{$badge}')", true)
        ->script('() => ' . planRow() . ".querySelector('button').click()");

    // The months: only the part over the limit, in the last column
    $cell = "document.querySelector('.border-top [data-testid=gap-invest]')";
    $this->waitUntil($page, "{$cell} !== null");
    $page->assertScript("{$cell}.classList.contains('text-danger')", $badge === 'Over limit')
        ->assertScript("{$cell}.textContent.trim() === '–'", $badge === 'Within limit')
        ->assertScript("{$cell} === {$cell}.parentElement.lastElementChild", true)
        // Its explanation is a real button, so the keyboard reaches it
        ->script("() => { const help = {$cell}.closest('table').querySelector('th:last-child button'); help.focus(); help.click(); }");
    $this->waitUntil($page, "document.querySelector('.popover')?.textContent.includes('credit limit')");
    $page->assertNoJavaScriptErrors();
})->with([
    'within the limit' => [2000, '90%', 'bg-primary', 'Within limit'],
    'over the limit' => [1000, '100%', 'bg-danger', 'Over limit'],
])->group('extended');

it('filters the accounts by verdict label', function () {
    // Without history or a band: safe to invest or within band, but always provisional
    $page = visit(route('reports.cash-plan'));
    $this->waitUntil($page, PLAN_READY);
    $page->assertScript("document.querySelector('#cashPlanVerdict-reviewed').checked", true)
        ->assertScript("document.querySelector('#cashPlanVerdict-not_reviewed').checked", false)
        ->script("() => document.querySelector('#cashPlanVerdict-provisional').click()");

    $rows = "[...document.querySelectorAll('#cashPlanApp .table-responsive tbody tr')].filter((row) => row.querySelector('button[aria-label=\"Edit account\"]'))";
    $this->waitUntil($page, "!document.querySelector('#cashPlanVerdict-reviewed').checked");
    $page->assertScript(planRow() . ' !== undefined', true)
        ->assertScript("{$rows}.every((row) => row.children[3].textContent.includes('Provisional'))", true)
        ->script("() => document.querySelector('#cashPlanVerdict-provisional').click()");

    // Nothing selected falls back to the default
    $this->waitUntil($page, "document.querySelector('#cashPlanVerdict-reviewed').checked");
    $page->script("() => document.querySelector('#cashPlanVerdict-reviewed').click()");
    $page->assertScript("document.querySelector('#cashPlanVerdict-reviewed').checked", true)
        ->assertNoJavaScriptErrors();
})->group('extended');
