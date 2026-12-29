<?php

use App\Models\Category;
use App\Models\User;

/*
 * The items of an AI document's draft show the document's text and the match above their inputs.
 */

// The test calls visit() itself, see tests/CLAUDE.md
function openDraftWithSuggestions(object $page, User $user): object
{
    $category = Category::firstWhere('name', 'Groceries');
    $item = fn (string $description, ?string $matchType, ?float $confidence, float $amount) => [
        'description' => $description,
        'amount' => $amount,
        'match_type' => $matchType,
        'confidence_score' => $confidence,
        'recommended_category_id' => $matchType ? $category->id : null,
        'recommended_category_full_name' => $matchType ? $category->full_name : null,
    ];
    $draft = json_encode([
        'config_type' => 'standard',
        'transaction_type' => 'withdrawal',
        'date' => now()->toDateString(),
        'config' => ['account_from_id' => $user->accounts()->first()->id, 'account_to_id' => null, 'amount_from' => 14, 'amount_to' => 14],
        'transaction_items' => [
            $item('Tomatoes', 'exact', 1.0, 7),
            $item('Orange juice with a rather long name on the receipt', 'ai', 0.92, 4),
            $item('Sourdough bread', 'ai', 0.4, 2),
            $item('Bag', null, null, 1),
        ],
    ]);

    $page->script("() => {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '" . route('transactions.createFromDraft') . "';
        const add = (name, value) => form.append(Object.assign(document.createElement('input'), { type: 'hidden', name, value }));
        add('_token', document.querySelector('meta[name=\"csrf-token\"]').content);
        add('transaction', JSON.stringify({$draft}));
        document.body.append(form);
        form.submit();
    }");
    test()->waitUntil($page, "document.querySelector('#transactionFormStandard')?.dataset.loaded === 'true'
        && document.querySelectorAll('[data-testid=\"item-suggestion\"]').length === 4");

    return $page;
}

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);
});

it('keeps the suggestions of a draft inside the form at every width', function (int $width) {
    $page = openDraftWithSuggestions(visit(route('tags.index'))->resize($width, 900), $this->user);

    $page->assertScript("(() => {
        const card = document.querySelector('#transaction-items-card').getBoundingClientRect();
        return [...document.querySelectorAll('[data-testid=\"item-suggestion\"] *')]
            .filter((element) => element.offsetWidth > 1)
            .every((element) => {
                const box = element.getBoundingClientRect();
                return box.left >= card.left && box.right <= card.right;
            }) && document.documentElement.scrollWidth <= innerWidth;
    })()", true)
        ->assertScript("[...document.querySelectorAll('[data-testid=\"item-suggestion\"] .badge')].map((badge) => badge.textContent.trim()).join('|')", 'Exact|AI suggested 92%|AI suggested 40%|No AI match found');
})->with([360, 800, 1500]);

it('fits a long translated label on a phone', function () {
    $this->user->forceFill(['language' => 'hu'])->save();
    $page = openDraftWithSuggestions(visit(route('tags.index'))->resize(360, 900), $this->user);

    $page->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertScript("[...document.querySelectorAll('[data-testid=\"item-suggestion\"]')].every((caption) => caption.scrollWidth <= caption.clientWidth)", true);
});
