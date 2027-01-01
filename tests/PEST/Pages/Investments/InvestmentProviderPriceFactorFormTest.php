<?php

use App\Models\Investment;
use App\Models\User;

/*
 * The price unit field of the investment form follows the selected price provider.
 */

const PRICE_FACTOR = "document.querySelector('#provider_price_factor')";

beforeEach(function () {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());
    $this->investment = Investment::where('name', 'Test investment USD')->firstOrFail();
    $this->investment->update(['investment_price_provider' => 'alpha_vantage', 'provider_price_factor' => '0.01']);

    // A one-character name is rejected by the server only
    $this->submitInvalid = function (object $page): void {
        $page->script("() => { window.beforeSubmit = true; document.querySelector('#name').value = 'x'; document.querySelector('#name').form.submit(); }");
        $this->waitUntil($page, "!window.beforeSubmit && document.querySelector('#investment_price_provider') && document.querySelector('#name').value === 'x'");
    };
});

it('shows the stored factor, resets it when the provider changes and hides it without a provider', function () {
    $page = visit(route('investments.edit', $this->investment));
    $this->waitUntil($page, PRICE_FACTOR);
    $page->assertScript(PRICE_FACTOR . '.value', '0.01');

    $page->select('#investment_price_provider', 'web_scraping');
    $this->waitUntil($page, PRICE_FACTOR . ".value === '1'");

    $page->select('#provider_price_factor', '0.001');
    $page->select('#investment_price_provider', '');
    $this->waitUntil($page, '!' . PRICE_FACTOR . " && !document.querySelector('#provider_price_factor_help')");

    $page->select('#investment_price_provider', 'alpha_vantage');
    $this->waitUntil($page, PRICE_FACTOR . "?.value === '1'");
});

it('restores the submitted provider and factor after a failed validation', function () {
    $page = visit(route('investments.edit', $this->investment));
    $this->waitUntil($page, PRICE_FACTOR);
    $page->select('#provider_price_factor', '0.001');
    ($this->submitInvalid)($page);
    $page->assertScript(PRICE_FACTOR . '.value', '0.001');

    $page->select('#investment_price_provider', '');
    ($this->submitInvalid)($page);
    $page->assertScript("document.querySelector('#investment_price_provider').value", '');
    $page->assertScript(PRICE_FACTOR . ' === null', true);
});

it('drops the test fetch result when the factor changes, even if the response arrives later', function () {
    $page = visit(route('investments.edit', $this->investment));
    $this->waitUntil($page, PRICE_FACTOR);
    $button = "document.querySelector('.fa-plug, .fa-spinner')?.closest('button')";
    $alert = "document.querySelector('#investmentProviderFormApp .alert')";

    // Test fetches stay pending until the test answers them
    $page->script("() => { window.axios.post = () => new Promise((resolve) => { window.answer = () => resolve({ data: { price: 5, date: '2024-01-15' } }); }); }");

    $page->script("() => {$button}.click()");
    $this->waitUntil($page, "{$button}.disabled");
    $page->script('() => window.answer()');
    $this->waitUntil($page, $alert);

    $page->select('#provider_price_factor', '0.001');
    $this->waitUntil($page, "!{$alert}");

    $page->script("() => {$button}.click()");
    $this->waitUntil($page, "{$button}.disabled");
    $page->select('#provider_price_factor', '1');
    $page->script('() => window.answer()');
    $this->waitUntil($page, "!{$button}.disabled");
    $page->assertScript("{$alert} === null", true);
});
