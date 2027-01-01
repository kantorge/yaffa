<?php

use App\Models\User;

// The "Yearly inflation" field was once only shown for budgets, although the backend supports it for every
// schedule. It is a v-if in a Vue template, so no Feature test can catch this.
it('offers the inflation field for a scheduled transaction', function (string $type, string $form) {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());
    $field = 'input[id^="schedule_inflation_"]';

    $page = visit(route('transaction.create', ['type' => $type]));
    $this->waitUntil($page, "document.querySelector('{$form} label[dusk=\"checkbox-transaction-schedule\"]')");
    $page->click('label[dusk="checkbox-transaction-schedule"]');

    $this->waitUntil($page, "document.querySelector('{$field}')");
    $page->assertVisible($field)
        ->type($field, '3.5')
        ->assertValue($field, '3.5')
        ->assertNoJavaScriptErrors();
})->with([
    'standard' => ['standard', '#transactionFormStandard'],
    'investment' => ['investment', '#transactionFormInvestment'],
])->group('critical');
