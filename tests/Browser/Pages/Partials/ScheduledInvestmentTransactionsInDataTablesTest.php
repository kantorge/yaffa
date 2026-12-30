<?php

namespace Tests\Browser\Pages\Partials;

use App\Models\AccountEntity;
use App\Models\Currency;
use App\Models\Investment;
use App\Models\Transaction;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('critical')]
class ScheduledInvestmentTransactionsInDataTablesTest extends DuskTestCase
{
    protected static bool $migrationRun = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Migrate and seed only once for this file
        if (!static::$migrationRun) {
            $this->artisan('migrate:fresh');
            $this->artisan('db:seed');
            static::$migrationRun = true;
        }
    }

    public function test_details_of_a_buy_transaction_are_correct(): void
    {
        // Select main test user
        $user = User::firstWhere('email', $this::USER_EMAIL);

        // Create an investment transaction with specific data
        /** @var Transaction $transaction */
        $transaction = Transaction::factory()
            ->for($user)
            ->buy(
                $user,
                [
                    'account_id' => AccountEntity::where('name', 'Investment account USD')
                        ->where('user_id', $user->id)->first()->id,
                    'investment_id' => Investment::where('name', 'Test investment USD')
                        ->where('user_id', $user->id)->first()->id,
                    'price' => 100,
                    'quantity' => 2000,
                    'commission' => 300,
                    'tax' => 200,
                    'dividend' => null,
                ]
            )
            ->create([
                'comment' => 'Test comment',
                'reconciled' => false,
                'schedule' => true,
                // Normally, this would be set by the model created event
                'currency_id' => Currency::where('iso_code', 'USD')->first()->id,
            ]);

        // Run the test
        $this->browse(function (Browser $browser) use ($user, $transaction) {
            $browser->loginAs($user)
                // Load the list of scheduled transactions
                ->visitRoute('report.schedules')
                // Wait for the table to load, when the placeholder is gone
                ->waitUntilMissing('#table .dataTables_empty', 10)
                // Check that a row with the transaction is present
                ->waitFor($this->getTableRowSelector($transaction), 10)
                // The 7th column is the payee / investment, which contains the investment name and symbol
                ->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(7)'), 'Test investment USD (TIUSD)')
                // The 8th column is the category, which contains the investment type
                ->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(8)'), 'Buy');

            // Calculate the formatted value of the transaction using JavaScript
            $value = $this->toFloatOrZero($transaction->config->quantity) * $this->toFloatOrZero($transaction->config->price)
                + $this->toFloatOrZero($transaction->config->dividend)
                + $this->toFloatOrZero($transaction->config->commission) + $this->toFloatOrZero($transaction->config->tax);
            $formattedValue = "- " . $browser
                ->script("const value = {$value};
                    return value.toLocaleString(
                    '{$user->locale}',
                    {
                        style: 'currency',
                        currency: '{$transaction->config->account->config->currency->iso_code}',
                        currencyDisplay: 'narrowSymbol',
                        minimumFractionDigits: 0
                    });")[0];

            // The 9th column is the amount, which contains the formatted value
            $browser->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(9)'), $formattedValue);
        });
    }

    public function test_details_of_a_sell_transaction_are_correct(): void
    {
        // Select main test user
        $user = User::firstWhere('email', $this::USER_EMAIL);

        // Create an investment transaction with specific data
        $transaction = Transaction::factory()
            ->for($user)
            ->sell(
                $user,
                [
                    'account_id' => AccountEntity::where('name', 'Investment account USD')
                        ->where('user_id', $user->id)->first()->id,
                    'investment_id' => Investment::where('name', 'Test investment USD')
                        ->where('user_id', $user->id)->first()->id,
                    'price' => 100,
                    'quantity' => 2000,
                    'commission' => 300,
                    'tax' => 200,
                    'dividend' => null,
                ]
            )
            ->create([
                'comment' => 'Test comment',
                'reconciled' => false,
                'schedule' => true,
                // Normally, this would be set by the model created event
                'currency_id' => Currency::where('iso_code', 'USD')->first()->id,
            ]);

        // Run the test
        $this->browse(function (Browser $browser) use ($user, $transaction) {
            $browser->loginAs($user)
                // Load the list of scheduled transactions
                ->visitRoute('report.schedules')
                // Wait for the table to load, when the placeholder is gone
                ->waitUntilMissing('#table .dataTables_empty', 10)
                // Check that a row with the transaction is present
                ->waitFor($this->getTableRowSelector($transaction), 10)
                // The 7th column is the payee / investment, which contains the investment name and symbol
                ->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(7)'), 'Test investment USD (TIUSD)')
                // The 8th column is the category, which contains the investment type
                ->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(8)'), 'Sell');

            // Calculate the formatted value of the transaction using JavaScript
            $value = $this->toFloatOrZero($transaction->config->quantity) * $this->toFloatOrZero($transaction->config->price)
                + $this->toFloatOrZero($transaction->config->dividend)
                - $this->toFloatOrZero($transaction->config->commission) - $this->toFloatOrZero($transaction->config->tax);
            $formattedValue = "+ " . $browser
                ->script("const value = {$value};
                    return value.toLocaleString(
                    '{$user->locale}',
                    {
                        style: 'currency',
                        currency: '{$transaction->config->account->config->currency->iso_code}',
                        currencyDisplay: 'narrowSymbol',
                        minimumFractionDigits: 0
                    });")[0];

            // The 9th column is the amount, which contains the formatted value
            $browser->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(9)'), $formattedValue);
        });
    }

    public function test_details_of_a_dividend_transaction_are_correct(): void
    {
        // Select main test user
        /** @var User $user */
        $user = User::firstWhere('email', $this::USER_EMAIL);

        // Create an investment transaction with specific data
        /** @var Transaction $transaction */
        $transaction = Transaction::factory()
            ->for($user)
            ->dividend(
                $user,
                [
                    'account_id' => AccountEntity::where('name', 'Investment account USD')
                        ->where('user_id', $user->id)->first()->id,
                    'investment_id' => Investment::where('name', 'Test investment USD')
                        ->where('user_id', $user->id)->first()->id,
                    'quantity' => null,
                    'price' => null,
                    'commission' => 400,
                    'tax' => 300,
                    'dividend' => 10000,
                ]
            )
            ->create([
                'comment' => 'Test comment',
                'reconciled' => false,
                'schedule' => true,
                // Normally, this would be set by the model created event
                'currency_id' => Currency::where('iso_code', 'USD')->first()->id,
            ]);

        // Run the test
        $this->browse(function (Browser $browser) use ($user, $transaction) {
            $browser->loginAs($user)
                // Load the list of scheduled transactions
                ->visitRoute('report.schedules')
                // Wait for the table to load, when the placeholder is gone
                ->waitUntilMissing('#table .dataTables_empty', 10)
                // Check that a row with the transaction is present
                ->waitFor($this->getTableRowSelector($transaction), 10)
                // The 7th column is the payee / investment, which contains the investment name and symbol
                ->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(7)'), 'Test investment USD (TIUSD)')
                // The 8th column is the category, which contains the investment type
                ->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(8)'), 'Dividend');

            // Calculate the formatted value of the transaction using JavaScript
            $value = $this->toFloatOrZero($transaction->config->quantity) * $this->toFloatOrZero($transaction->config->price)
                + $this->toFloatOrZero($transaction->config->dividend)
                - $this->toFloatOrZero($transaction->config->commission) - $this->toFloatOrZero($transaction->config->tax);
            $formattedValue = "+ " . $browser
                ->script("const value = {$value};
                    return value.toLocaleString(
                    '{$user->locale}',
                    {
                        style: 'currency',
                        currency: '{$transaction->config->account->config->currency->iso_code}',
                        currencyDisplay: 'narrowSymbol',
                        minimumFractionDigits: 0
                    });")[0];

            // The 9th column is the amount, which contains the formatted value
            $browser->assertSeeIn($this->getTableRowSelector($transaction, 'td:nth-child(9)'), $formattedValue);
        });
    }

    private function getTableRowSelector(Transaction $transaction, string $postfix = ''): string
    {
        return '#table tbody tr[data-id="' . $transaction->id . '"][data-row-type="schedule"]' . ($postfix ? ' ' . $postfix : '');
    }

    /**
     * quantity/price/commission/tax/dividend are now DecimalCast/MoneyCast attributes
     * (BigDecimal/Money), not floats - unwrap to a float for the plain-JS arithmetic
     * this test embeds into the browser script.
     */
    private function toFloatOrZero(BigDecimal|Money|null $value): float
    {
        return match (true) {
            $value === null => 0.0,
            $value instanceof Money => $value->getAmount()->toFloat(),
            default => $value->toFloat(),
        };
    }
}
