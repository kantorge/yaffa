<?php

use App\Models\Budget;
use App\Models\Category;
use App\Models\User;

// `?categories[0]=<id>` and `?categories[]=<id>` are the same for the server, so the frontend reader
// must accept both (see getArrayParamFromUrl in resources/js/shared/lib/helpers)
it('loads the chart on its own from an indexed category parameter in the URL', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);

    $category = Category::factory()->for($user)->create(['name' => 'URL Preset Category']);
    Budget::factory()->create([
        'user_id' => $user->id,
        'category_id' => $category->id,
        'account_id' => null,
        'transaction_type' => 'withdrawal',
        'amount' => 42,
        'frequency' => 'MONTHLY',
        'interval' => 1,
        'start_date' => now(),
        'end_date' => null,
        'count' => null,
    ]);

    $page = visit('/reports/budgetchart?categories%5B0%5D=' . $category->id);

    // No interaction: the preset alone must start the first load
    $this->waitUntil($page, 'Array.isArray(window.chart?.data) && window.chart.data.length > 0', 20000);
    $this->waitForTextIn($page, '#table', 'URL Preset Category');
    $page->assertNoJavaScriptErrors();
})->group('extended');
