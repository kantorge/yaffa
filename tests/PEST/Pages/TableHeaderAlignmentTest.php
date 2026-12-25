<?php

use App\Models\User;

it('keeps the headers of a scrolling table above their columns when the window is resized', function (string $route) {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());

    $isAligned = <<<'JS'
        (() => {
            const lefts = (selector) => [...document.querySelectorAll(selector)].map((cell) => cell.getBoundingClientRect().left);
            const headers = lefts('.dt-scroll-head thead th');
            const cells = lefts('.dt-scroll-body tbody tr:first-child > td');

            return headers.length > 1 && headers.length === cells.length
                && headers.every((left, index) => Math.abs(left - cells[index]) <= 1);
        })()
        JS;

    $page = visit(route($route))->resize(1500, 900);
    $this->waitUntil($page, $isAligned);

    foreach ([1900, 1100, 1500] as $width) {
        $page->resize($width, 900);
        $this->waitUntil($page, "innerWidth === {$width} && {$isAligned}");
    }

    $page->assertNoJavaScriptErrors();
})->with(['investments.index', 'categories.index', 'currencies.index']);
