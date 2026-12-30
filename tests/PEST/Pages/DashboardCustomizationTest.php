<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($this->user);

    $this->startEditing = function (object $page): void {
        $this->waitUntil($page, "document.querySelector('[data-testid=\"dashboard-customize\"]')");
        $page->click('[data-testid="dashboard-customize"]');
        $this->waitUntil($page, "document.querySelector('[data-testid=\"dashboard-save\"]')");
    };
    $this->save = function (object $page): void {
        $page->click('[data-testid="dashboard-save"]');
        $this->waitUntil($page, "document.querySelector('[data-testid=\"dashboard-customize\"]')");
    };
    $this->remove = function (object $page, string $type): void {
        $page->click("[data-widget=\"{$type}\"] .btn-close");
        $this->waitUntil($page, "!document.querySelector('[data-widget=\"{$type}\"]')");
    };
});

it('keeps a customized layout after reload', function () {
    $this->user->forceFill(['dashboard_layout' => [
        ['type' => 'accountBalance', 'x' => 0, 'w' => 5],
        ['type' => 'transactionTemplates', 'x' => 0, 'w' => 5],
        ['type' => 'scheduleCalendar', 'x' => 5, 'w' => 7],
    ]])->save();

    $page = visit(route('home'));
    ($this->startEditing)($page);
    ($this->remove)($page, 'scheduleCalendar');

    $page->click('[data-testid="dashboard-add-widget"]');
    $this->waitUntil($page, "document.querySelector('#widgetGallery.show')");
    $page->click('[data-gallery-widget="categoryWaterfall"] button');
    $this->waitUntil($page, "document.querySelector('[data-widget=\"categoryWaterfall\"]')");
    $page->click('#widgetGallery .modal-header .btn-close');
    // The focus goes to the added widget
    $this->waitUntil($page, "!document.querySelector('.modal-backdrop') && document.activeElement.closest('[data-widget=\"categoryWaterfall\"]')");

    // Below the other two: move it above one of them, and make it wider
    $page->keys('[data-widget="categoryWaterfall"] [data-widget-move]', 'ArrowUp');
    $page->keys('[data-widget="categoryWaterfall"] [data-widget-move]', 'Shift+ArrowRight');
    $this->waitUntil($page, "document.querySelector('[data-widget=\"categoryWaterfall\"]').getAttribute('gs-w') === '8'");
    $page->assertScript("!!document.activeElement.closest('[data-widget=\"categoryWaterfall\"]')");
    ($this->save)($page);

    $expected = [
        ['type' => 'accountBalance', 'x' => 0, 'w' => 5],
        ['type' => 'categoryWaterfall', 'x' => 0, 'w' => 8],
        ['type' => 'transactionTemplates', 'x' => 0, 'w' => 5],
    ];
    expect($this->user->fresh()->dashboard_layout)->toEqual($expected);

    $page = visit(route('home'));
    $this->waitUntil($page, "document.querySelectorAll('[data-widget] .card[aria-busy=\"false\"]').length === 3");
    $page->assertScript("[...document.querySelectorAll('[data-widget]')].map((item) => item.dataset.widget)", array_column($expected, 'type'))
        ->assertNoJavaScriptErrors();
})->group('critical');

it('moves and resizes a widget with the mouse', function () {
    $this->user->forceFill(['dashboard_layout' => [
        ['type' => 'accountBalance', 'x' => 0, 'w' => 5],
        ['type' => 'transactionTemplates', 'x' => 0, 'w' => 5],
    ]])->save();

    $page = visit(route('home'));
    ($this->startEditing)($page);
    $this->waitUntil($page, "document.querySelectorAll('[data-widget] .card[aria-busy=\"false\"]').length === 2");

    // Not awaited, because the plugin runs a script again if it takes longer than a second
    $page->script(<<<'JS'
        () => { (async () => {
            const frame = () => new Promise((resolve) => setTimeout(resolve, 60));
            const dragBy = async (element, dx, dy) => {
                const box = element.getBoundingClientRect();
                const x = box.x + box.width / 2;
                const y = box.y + box.height / 2;
                const send = (target, type, step) => target.dispatchEvent(new MouseEvent(type, {
                    bubbles: true, cancelable: true, view: window, button: 0, buttons: type === 'mouseup' ? 0 : 1,
                    clientX: x + (dx * step) / 10, clientY: y + (dy * step) / 10,
                }));
                send(element, 'mousedown', 0);
                for (let step = 1; step <= 10; step++) {
                    send(document, 'mousemove', step);
                    await frame();
                }
                send(document, 'mouseup', 10);
                await frame();
            };
            const column = document.querySelector('.grid-stack').offsetWidth / 12;
            await dragBy(document.querySelector('[data-widget="transactionTemplates"] .card-title'), column * 6.4, -270);
            await dragBy(document.querySelector('[data-widget="accountBalance"] .ui-resizable-e'), column * 1.2, 0);
            window.dragged = true;
        })(); }
    JS);
    $this->waitUntil($page, 'window.dragged');
    ($this->save)($page);

    expect($this->user->fresh()->dashboard_layout)->toEqual([
        ['type' => 'accountBalance', 'x' => 0, 'w' => 6],
        ['type' => 'transactionTemplates', 'x' => 6, 'w' => 5],
    ]);
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('asks before discarding changes only if there are any', function () {
    $page = visit(route('home'));
    ($this->startEditing)($page);
    $page->click('[data-testid="dashboard-cancel"]');
    $this->waitUntil($page, "document.querySelector('[data-testid=\"dashboard-customize\"]')");
    $page->assertNotPresent('.swal2-container');

    ($this->startEditing)($page);
    ($this->remove)($page, 'scheduleCalendar');
    $page->click('[data-testid="dashboard-cancel"]');
    $this->confirmSwal($page);

    $this->waitUntil($page, "document.querySelector('[data-testid=\"dashboard-customize\"]') && document.querySelector('[data-widget=\"scheduleCalendar\"]')");
    expect($this->user->fresh()->dashboard_layout)->toBeNull();
})->group('extended');

it('counts unknown widgets dropped by a reset as a change', function () {
    // The default layout, and a widget that is not shown: a reset changes nothing visible
    $layout = [
        ['type' => 'onboarding', 'x' => 0, 'w' => 5],
        ['type' => 'accountBalance', 'x' => 0, 'w' => 5],
        ['type' => 'payeeCategoryRecommendation', 'x' => 0, 'w' => 5],
        ['type' => 'transactionTemplates', 'x' => 0, 'w' => 5],
        ['type' => 'aiDocumentSummary', 'x' => 0, 'w' => 5],
        ['type' => 'categoryWaterfall', 'x' => 5, 'w' => 7],
        ['type' => 'scheduleCalendar', 'x' => 5, 'w' => 7],
        ['type' => 'fromTheFuture', 'x' => 0, 'w' => 4],
    ];
    $this->user->forceFill(['dashboard_layout' => $layout])->save();
    $warnsOnLeaving = "!window.dispatchEvent(new Event('beforeunload', { cancelable: true }))";

    $page = visit(route('home'));
    ($this->startEditing)($page);
    $page->assertScript($warnsOnLeaving, false);

    $page->click('[data-testid="dashboard-reset"]');
    $this->waitUntil($page, $warnsOnLeaving);
    $page->click('[data-testid="dashboard-cancel"]');
    $this->confirmSwal($page);

    $this->waitUntil($page, "document.querySelector('[data-testid=\"dashboard-customize\"]')");
    $page->assertScript($warnsOnLeaving, false);
    expect($this->user->fresh()->dashboard_layout)->toEqual($layout);
})->group('extended');

it('does not accept changes while the layout is being saved', function () {
    $page = visit(route('home'));
    ($this->startEditing)($page);
    ($this->remove)($page, 'scheduleCalendar');

    // The save fails only when the test says so
    $page->script("() => { window.axios.put = () => new Promise((resolve, reject) => { window.failSave = reject; }); }");
    $page->click('[data-testid="dashboard-save"]');
    $this->waitUntil($page, "document.querySelector('[data-widget]').closest('[inert]')");
    $page->assertScript("['add-widget', 'reset', 'cancel', 'save'].every((name) => document.querySelector(`[data-testid=\"dashboard-\${name}\"]`).disabled)");

    // Editing goes on after a failed save
    $page->script('() => { window.failSave(new Error()); }');
    $this->waitUntil($page, "!document.querySelector('[data-widget]').closest('[inert]')");
    ($this->remove)($page, 'accountBalance');
})->group('extended');

it('follows the default layout again after a reset is saved', function () {
    $this->user->forceFill(['dashboard_layout' => [['type' => 'accountBalance', 'x' => 3, 'w' => 6]]])->save();

    $page = visit(route('home'));
    ($this->startEditing)($page);
    $page->click('[data-testid="dashboard-reset"]');
    $this->waitUntil($page, "document.querySelectorAll('[data-widget]').length === 7");
    ($this->save)($page);

    expect($this->user->fresh()->dashboard_layout)->toBeNull();
})->group('extended');

it('brings a dismissed onboarding card back from the gallery', function () {
    $this->user->flag('dismissOnboardingWidgetDashboard');

    $page = visit(route('home'));
    ($this->startEditing)($page);
    $page->assertNotPresent('[data-widget="onboarding"]');
    $page->click('[data-testid="dashboard-add-widget"]');
    $this->waitUntil($page, "document.querySelector('#widgetGallery.show')");
    $page->click('[data-gallery-widget="onboarding"] button');
    $page->click('#widgetGallery .modal-header .btn-close');
    $this->waitUntil($page, "!document.querySelector('.modal-backdrop')");
    ($this->save)($page);

    $this->waitUntil($page, "document.querySelector('[data-testid=\"dismiss-onboarding\"]')");
    expect($this->user->hasFlag('dismissOnboardingWidgetDashboard'))->toBeFalse();
})->group('extended');

it('keeps unknown widgets and a dismissal made elsewhere when another widget is edited', function () {
    $this->user->forceFill(['dashboard_layout' => [
        ['type' => 'onboarding', 'x' => 0, 'w' => 5],
        ['type' => 'fromTheFuture', 'x' => 0, 'w' => 4],
        ['type' => 'accountBalance', 'x' => 0, 'w' => 5],
        ['type' => 'transactionTemplates', 'x' => 0, 'w' => 5],
    ]])->save();

    $page = visit(route('home'));
    ($this->startEditing)($page);
    $this->user->flag('dismissOnboardingWidgetDashboard');
    ($this->remove)($page, 'accountBalance');
    ($this->save)($page);

    expect($this->user->fresh()->dashboard_layout)->toEqual([
        ['type' => 'onboarding', 'x' => 0, 'w' => 5],
        ['type' => 'fromTheFuture', 'x' => 0, 'w' => 4],
        ['type' => 'transactionTemplates', 'x' => 0, 'w' => 5],
    ])->and($this->user->hasFlag('dismissOnboardingWidgetDashboard'))->toBeTrue();

    // A reset drops them
    ($this->startEditing)($page);
    $page->click('[data-testid="dashboard-reset"]');
    $this->waitUntil($page, "document.querySelectorAll('[data-widget]').length === 7");
    ($this->save)($page);
    expect($this->user->fresh()->dashboard_layout)->toBeNull();
})->group('extended');

it('hides a dismissed onboarding card even if the screen gets narrow meanwhile', function () {
    $page = visit(route('home'));
    $this->waitUntil($page, "document.querySelector('.grid-stack [data-testid=\"dismiss-onboarding\"]')");

    // The answer comes only when the test says so
    $page->script("() => { window.axios.post = () => new Promise((resolve) => { window.finishDismissal = resolve; }); }");
    $page->click('[data-testid="dismiss-onboarding"]');
    $this->waitUntil($page, 'window.finishDismissal');
    $page->resize(400, 800);
    $this->waitUntil($page, "!document.querySelector('.grid-stack') && document.querySelector('[data-widget=\"onboarding\"]')");

    $page->script('() => { window.finishDismissal(); }');
    $this->waitUntil($page, "!document.querySelector('[data-widget=\"onboarding\"]')");
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('reorders and removes widgets on a phone, and keeps their columns', function () {
    $this->user->forceFill(['dashboard_layout' => [
        ['type' => 'accountBalance', 'x' => 0, 'w' => 5],
        ['type' => 'transactionTemplates', 'x' => 0, 'w' => 5],
        ['type' => 'scheduleCalendar', 'x' => 5, 'w' => 7],
    ]])->save();

    $page = visit(route('home'))->resize(400, 800);
    $this->waitUntil($page, "document.querySelector('[data-widget]') && !document.querySelector('.grid-stack')");
    ($this->startEditing)($page);
    $page->assertSee('Their width can be changed only on a wider screen');
    $page->click('[data-widget="scheduleCalendar"] [data-move="-1"]');
    ($this->remove)($page, 'accountBalance');
    ($this->save)($page);

    expect($this->user->fresh()->dashboard_layout)->toEqual([
        ['type' => 'scheduleCalendar', 'x' => 5, 'w' => 7],
        ['type' => 'transactionTemplates', 'x' => 0, 'w' => 5],
    ]);

    $page = visit(route('home'))->resize(400, 800);
    $this->waitUntil($page, "!document.querySelector('.grid-stack') && document.querySelectorAll('[data-widget]').length === 2");
    $page->assertScript("[...document.querySelectorAll('[data-widget]')].map((item) => item.dataset.widget)", ['scheduleCalendar', 'transactionTemplates'])
        ->assertNoJavaScriptErrors();
})->group('extended');

it('keeps widgets with nothing to show in place, with an explanation', function () {
    // Has no data at all; without a base currency, the first currency would be used as one
    $this->actingAs(User::factory()->create(['language' => 'en']));

    $page = visit(route('home'));
    $this->waitForTextIn($page, '[data-widget="aiDocumentSummary"]', 'Set up an AI provider');
    $this->waitForTextIn($page, '[data-widget="payeeCategoryRecommendation"]', 'No suggestions right now');
    $this->waitForTextIn($page, '[data-widget="categoryWaterfall"]', 'Set your base currency');
    $this->waitForTextIn($page, '[data-widget="accountBalance"]', 'Set your base currency');
    $page->assertScript("document.querySelectorAll('[data-widget] .card').length", 7);
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('does not change the height of the waterfall in a month without data', function () {
    $page = visit(route('home'));
    $card = "document.querySelector('#widgetCategoryWaterfall')";
    $this->waitUntil($page, "{$card}?.getAttribute('aria-busy') === 'false'");

    // The answers are set here, so both months are shown for sure
    $page->script(<<<'JS'
        () => {
            const get = window.axios.get;
            window.waterfallData = [];
            window.axios.get = (url, ...args) => url.includes('/reports/waterfall/')
                ? Promise.resolve({ data: { chartData: window.waterfallData } })
                : get(url, ...args);
        }
    JS);
    $page->click('#widgetCategoryWaterfall .waterfall-toolbar button:last-child');
    $this->waitForTextIn($page, '#widgetCategoryWaterfall', 'no data to show in this month');
    $emptyHeight = $page->script("() => {$card}.offsetHeight");

    $page->script("() => { window.waterfallData = [{ category: 'Food', value: -10, valueType: 'standard' }]; }");
    $page->click('#widgetCategoryWaterfall .waterfall-toolbar button:last-child');
    $this->waitUntil($page, "document.querySelector('#widgetCategoryWaterfall .card-body canvas, #widgetCategoryWaterfall .card-body svg')");

    expect($page->script("() => {$card}.offsetHeight"))->toBe($emptyHeight);
})->group('extended');

it('marks new widgets until the gallery was opened once', function () {
    $dot = '[data-testid="dashboard-customize"] .dashboard-new-dot';

    $page = visit(route('home'));
    ($this->startEditing)($page);
    $page->click('[data-testid="dashboard-add-widget"]');
    $this->waitUntil($page, "document.querySelector('#widgetGallery.show')");
    $page->assertScript("[...document.querySelectorAll('#widgetGallery li:has(.badge)')].map((item) => item.dataset.galleryWidget)", ['currentMonth', 'investmentPortfolio', 'investmentPortfolioChart', 'portfolioByGroup', 'portfolioByAccount', 'freeCash']);

    $page->click('#widgetGallery .modal-header .btn-close');
    $this->waitUntil($page, "!document.querySelector('.modal-backdrop')");
    $page->click('[data-testid="dashboard-cancel"]');
    $this->waitUntil($page, "document.querySelector('[data-testid=\"dashboard-customize\"]')");
    $page->assertNotPresent($dot);

    $page = visit(route('home'));
    $this->waitUntil($page, "document.querySelector('[data-testid=\"dashboard-customize\"]')");
    $page->assertNotPresent($dot)->assertNoJavaScriptErrors();
})->group('extended');
