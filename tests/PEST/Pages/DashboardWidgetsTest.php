<?php

use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\Budget;
use App\Models\CurrencyRate;
use App\Models\Investment;
use App\Models\InvestmentGroup;
use App\Models\InvestmentPrice;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->user->forceFill(['dashboard_layout' => [
        ['type' => 'currentMonth', 'x' => 0, 'w' => 3],
        ['type' => 'freeCash', 'x' => 3, 'w' => 4],
        ['type' => 'investmentPortfolio', 'x' => 7, 'w' => 5],
    ]])->save();
    $this->actingAs($this->user);

    $this->account = fn (string $name): AccountEntity => $this->user->accounts()->where('name', $name)->firstOrFail();
    $this->setBalance = function (AccountEntity $account, float $cash, float $investments): void {
        foreach (['account_balance' => $cash, 'investment_value' => $investments] as $type => $amount) {
            AccountMonthlySummary::create([
                'date' => now()->startOfMonth(),
                'user_id' => $this->user->id,
                'account_entity_id' => $account->id,
                'transaction_type' => $type,
                'data_type' => 'fact',
                'amount' => $amount,
            ]);
        }
    };
    $this->hold = function (string $name, float $quantity, array $attributes = []): Investment {
        $investment = Investment::factory()->withUser($this->user)->create(['name' => $name, 'active' => true, ...$attributes]);
        Transaction::factory()
            ->add_shares($this->user, ['investment_id' => $investment->id, 'quantity' => $quantity, 'price' => null])
            ->create(['date' => now()->subMonth()]);

        return $investment;
    };
    $this->waitForWidgets = fn (object $page) => $this->waitUntil($page, "document.querySelectorAll('[data-widget] .card[aria-busy=\"false\"]').length === 3");
});

it('shows the portfolio, the free cash and the current month', function () {
    // Nothing else of the seeded data is relied on, as it is partly random
    $holding = ($this->account)('Investment account EUR');
    $unpriced = ($this->hold)('Unpriced holding', 5, ['active' => false]);
    $notHeld = Investment::factory()->withUser($this->user)->create(['name' => 'Not held', 'active' => true]);

    AccountMonthlySummary::where('user_id', $this->user->id)->delete();
    ($this->setBalance)($holding, 1234, 5000);
    ($this->setBalance)(($this->account)('Wallet'), 777, 0);
    ($this->setBalance)(($this->account)('Inactive account'), 888, 5000);

    Budget::where('user_id', $this->user->id)->delete();
    Budget::factory()->for($this->user)->create([
        'category_id' => $this->user->categories()->firstOrFail()->id,
        'transaction_type' => 'withdrawal',
        'start_date' => now()->startOfMonth()->toDateString(),
        'frequency' => 'MONTHLY',
        'interval' => 1,
        'amount' => 500,
        'active' => true,
    ]);

    $page = visit(route('home'));
    ($this->waitForWidgets)($page);

    // Only the active account with investments
    $page->assertScript("[...document.querySelectorAll('#widgetFreeCash [data-account]')].map((row) => Number(row.dataset.account))", [$holding->id]);
    $this->waitForTextIn($page, '#widgetFreeCash li:first-child', '1,234');

    // Held investments only, the unknown value last, with a warning on its row and on the total
    $page->assertScript("document.querySelector('#widgetInvestmentPortfolio li:last-child').dataset.investment", (string) $unpriced->id)
        ->assertSeeIn("[data-investment=\"{$unpriced->id}\"] .text-end", 'No price')
        ->assertNotPresent("[data-investment=\"{$notHeld->id}\"]")
        ->assertPresent("[data-investment=\"{$unpriced->id}\"] .fa-triangle-exclamation")
        ->assertPresent('#widgetInvestmentPortfolio li:first-child .fa-triangle-exclamation');

    $this->waitForTextIn($page, '[data-testid="current-month-budget"]', '500');
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('draws the portfolio by investment, investment group and account', function () {
    $this->user->forceFill(['dashboard_layout' => [
        ['type' => 'investmentPortfolio', 'x' => 0, 'w' => 6],
        ['type' => 'investmentPortfolioChart', 'x' => 0, 'w' => 6],
        ['type' => 'portfolioByGroup', 'x' => 6, 'w' => 6],
        ['type' => 'portfolioByAccount', 'x' => 6, 'w' => 6],
    ]])->save();
    $account = ($this->account)('Investment account EUR');
    $group = InvestmentGroup::factory()->for($this->user)->create(['name' => 'Charted group']);
    $investment = Investment::factory()->withUser($this->user)->create([
        'name' => 'Charted investment',
        'active' => true,
        'investment_group_id' => $group->id,
        'currency_id' => $account->config->currency_id,
    ]);
    Transaction::factory()
        ->add_shares($this->user, ['investment_id' => $investment->id, 'account_id' => $account->id, 'quantity' => 5, 'price' => null])
        ->create(['date' => now()->subMonth()]);
    InvestmentPrice::factory()->for($investment)->create(['date' => now()->subMonth(), 'price' => 10]);

    $page = visit(route('home'));
    $this->waitUntil($page, "document.querySelectorAll('[data-widget] .card[aria-busy=\"false\"]').length === 4");
    // The slices are listed for assistive technology
    $slices = fn (string $widget, string $name) => $this->waitForTextIn($page, "#{$widget} ul.visually-hidden", $name);
    $slices('widgetInvestmentPortfolioChart', 'Charted investment: €50');
    $slices('widgetPortfolioByGroup', 'Charted group');
    $slices('widgetPortfolioByAccount', 'Investment account EUR');
    $page->assertPresent('#widgetPortfolioByAccount .portfolio-pie-chart svg')
        ->assertSeeIn('#widgetInvestmentPortfolioChart li', 'Total');
    // Every chart has the total of the investments
    $page->assertScript(<<<'JS'
        new Set(['InvestmentPortfolio', 'InvestmentPortfolioChart', 'PortfolioByGroup', 'PortfolioByAccount']
            .map((widget) => document.querySelector(`#widget${widget} li:first-child .text-nowrap`).textContent.trim())).size === 1
    JS);

    // The total lines up with the values of the investments
    $page->assertScript(<<<'JS'
        (() => {
            const right = (row) => row.querySelector('.text-nowrap').getBoundingClientRect().right;
            const [total, first] = document.querySelectorAll('#widgetInvestmentPortfolio li');
            return Math.round(right(total)) === Math.round(right(first));
        })()
    JS)->assertNoJavaScriptErrors();
})->group('extended');

it('lists free cash only if it is above zero in the currency of the account', function () {
    $create = function (string $isoCode, int $decimals): AccountEntity {
        $currency = $this->user->currencies()->where('iso_code', $isoCode)->firstOrFail();
        $currency->update(['generic_decimal_precision' => $decimals]);

        return AccountEntity::factory()->asAccount($this->user, ['currency_id' => $currency->id])->create(['active' => true]);
    };
    $whole = $create('USD', 0);
    $wholeRoundedUp = $create('USD', 0);
    $cents = $create('EUR', 2);
    $negative = $create('EUR', 2);

    AccountMonthlySummary::where('user_id', $this->user->id)->delete();
    ($this->setBalance)($whole, 0.4, 100);
    ($this->setBalance)($wholeRoundedUp, 0.6, 100);
    ($this->setBalance)($cents, 0.4, 100);
    ($this->setBalance)($negative, -50, 100);

    $page = visit(route('home'));
    ($this->waitForWidgets)($page);
    $page->assertScript(
        "[...document.querySelectorAll('#widgetFreeCash [data-account]')].map((row) => Number(row.dataset.account)).sort((a, b) => a - b)",
        [$wholeRoundedUp->id, $cents->id],
    )->assertNoJavaScriptErrors();
})->group('extended');

it('explains a missing exchange rate, and leaves out the budget if there is none', function () {
    Budget::where('user_id', $this->user->id)->delete();
    $foreign = ($this->hold)('Foreign holding', 5, [
        'currency_id' => $this->user->currencies()->where('iso_code', 'USD')->firstOrFail()->id,
    ]);
    InvestmentPrice::factory()->for($foreign)->create(['date' => now()->subMonth(), 'price' => 10]);

    $page = visit(route('home'));
    ($this->waitForWidgets)($page);
    $page->assertPresent('[data-testid="current-month-result"]')
        ->assertNotPresent('[data-testid="current-month-budget"]');

    CurrencyRate::query()->delete();
    Cache::flush();

    $page = visit(route('home'));
    ($this->waitForWidgets)($page);
    $this->waitForTextIn($page, '#widgetCurrentMonth', 'exchange rate of a currency to your base currency is missing');
    $page->assertPresent('#widgetCurrentMonth a.btn');
    $page->assertSeeIn("[data-investment=\"{$foreign->id}\"] .text-end", 'No exchange rate')
        ->assertNoJavaScriptErrors();
})->group('extended');
