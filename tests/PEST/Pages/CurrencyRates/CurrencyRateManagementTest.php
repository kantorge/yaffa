<?php

use App\Models\CurrencyRate;
use App\Models\User;

const RATE_MODAL_OPEN = "document.querySelector('#currencyRateModal.show')";
const RATE_MODAL_CLOSED = "!document.querySelector('#currencyRateModal.show')";
const RATE_ADD_BUTTON = 'button.btn-primary.add-currency-rate-button';

beforeEach(function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);

    $this->from = $user->currencies()->where('iso_code', 'EUR')->firstOrFail();
    $this->to = $user->currencies()->where('iso_code', 'USD')->firstOrFail();
    // A closure, because route() does not have the URL of the test server yet in beforeEach()
    $this->url = fn () => route('currency-rate.index', ['from' => $this->from, 'to' => $this->to]);
    $this->createRate = fn (string $date, float $rate) => CurrencyRate::factory()
        ->betweenCurrencies($this->from, $this->to)
        ->create(['date' => $date, 'rate' => $rate]);
});

it('adds a currency rate', function () {
    $page = visit(($this->url)());
    $this->waitUntil($page, "document.querySelector('" . RATE_ADD_BUTTON . "')");
    $page->click(RATE_ADD_BUTTON);
    $this->waitUntil($page, RATE_MODAL_OPEN);
    $page->assertSeeIn('#currencyRateModal', 'Add currency rate')
        ->type('#rateDate', '2024-01-15')
        ->type('#rateValue', '1.2345')
        ->click('#currencyRateModal button.btn-primary');

    $this->waitUntil($page, RATE_MODAL_CLOSED);
    $this->waitForTextIn($page, '.toast.bg-success', 'Currency rate added');
    $page->assertNoJavaScriptErrors();
    $this->assertDatabaseHas('currency_rates', [
        'from_id' => $this->from->id,
        'to_id' => $this->to->id,
        'date' => '2024-01-15',
        'rate' => 1.2345,
    ]);
})->group('extended');

it('edits a currency rate', function () {
    $rate = ($this->createRate)('2024-02-01', 1.1111);
    $edit = ".edit-rate[data-id=\"{$rate->id}\"]";

    $page = visit(($this->url)());
    $this->waitUntil($page, "document.querySelector('{$edit}')");
    $page->click($edit);
    $this->waitUntil($page, RATE_MODAL_OPEN);
    $page->assertSeeIn('#currencyRateModal', 'Edit currency rate')
        ->type('#rateValue', '1.2222')
        ->click('#currencyRateModal button.btn-primary');

    $this->waitUntil($page, RATE_MODAL_CLOSED);
    $this->waitForTextIn($page, '.toast.bg-success', 'Currency rate updated');
    $page->assertNoJavaScriptErrors();
    $this->assertDatabaseHas('currency_rates', ['id' => $rate->id, 'date' => '2024-02-01', 'rate' => 1.2222]);
})->group('extended');

it('deletes a currency rate after confirmation', function () {
    $rate = ($this->createRate)('2024-02-02', 150.0);
    $delete = ".delete-rate[data-id=\"{$rate->id}\"]";

    $page = visit(($this->url)());
    $this->waitUntil($page, "document.querySelector('{$delete}')");
    $page->click($delete);
    $this->waitForTextIn($page, '.swal2-popup', 'Are you sure you want to delete this item?');
    $this->confirmSwal($page);

    $this->waitForTextIn($page, '.toast.bg-success', 'Currency rate deleted');
    $page->assertNoJavaScriptErrors();
    $this->assertModelMissing($rate);
})->group('extended');

it('filters the currency rates with a date preset', function () {
    // Last month, so never in "this month"
    $lastMonth = now()->subMonthNoOverflow();
    foreach ([10 => 1.1, 15 => 1.2, 20 => 1.3] as $day => $rate) {
        ($this->createRate)($lastMonth->copy()->day($day)->format('Y-m-d'), $rate);
    }

    $page = visit(($this->url)());
    $this->waitForTableRowCount($page, '#ratesTable', 3);

    $page->select('#dateRangeFilterPresets', 'thisMonth');
    $this->waitForTableRowCount($page, '#ratesTable', 0);
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('rejects a second currency rate for the same date', function () {
    ($this->createRate)('2024-03-15', 0.75);

    $page = visit(($this->url)());
    $this->waitUntil($page, "document.querySelector('" . RATE_ADD_BUTTON . "')");
    $page->click(RATE_ADD_BUTTON);
    $this->waitUntil($page, RATE_MODAL_OPEN);
    $page->type('#rateDate', '2024-03-15')
        ->type('#rateValue', '0.76')
        ->click('#currencyRateModal button.btn-primary');

    $this->waitForTextIn($page, '#currencyRateModal .invalid-feedback', 'has already been taken');
    expect(CurrencyRate::where('from_id', $this->from->id)->where('to_id', $this->to->id)->where('date', '2024-03-15')->count())->toBe(1);
})->group('extended');
