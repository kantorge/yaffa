<?php

use App\Models\TransactionSchedule;
use App\Models\User;

it('shows the dashboard to the logged-in demo user', function () {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());

    visit(route('home'))
        ->assertRoute('home')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
})->group('critical');

it('hides a closed widget until reload, and a dismissed onboarding card for good', function () {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());

    $page = visit(route('home'));
    $this->waitUntil($page, "document.querySelector('[data-testid=\"dismiss-onboarding\"]')");

    $page->click('#widgetScheduleCalendar .card-header .btn-close');
    $this->waitUntil($page, "!document.querySelector('#widgetScheduleCalendar')");

    $page->click('[data-testid="dismiss-onboarding"]');
    $this->waitUntil($page, "!document.querySelector('[data-testid=\"dismiss-onboarding\"]')");

    $page = visit(route('home'));
    $this->waitUntil($page, "document.querySelector('#widgetScheduleCalendar[aria-busy=\"false\"]')");
    $this->waitUntil($page, "performance.getEntriesByType('resource').some((entry) => entry.name.includes('/onboarding/') && entry.responseEnd > 0)");
    $page->assertNotPresent('[data-testid="dismiss-onboarding"]')
        ->assertNoJavaScriptErrors();
})->group('extended');

it('stays on the viewed calendar month after a schedule instance is skipped', function () {
    $user = User::where('email', 'demo@yaffa.cc')->firstOrFail();
    $this->actingAs($user);

    // One instance in the current month, one in the next (to be skipped), and the rest later
    $start = now()->startOfMonth()->addDays(14);
    TransactionSchedule::whereIn('transaction_id', $user->transactions()->select('id'))
        ->orderBy('id')
        ->get()
        ->each(fn (TransactionSchedule $schedule, int $index) => $schedule->fill([
            'start_date' => $start,
            'next_date' => $start->copy()->addMonths(min($index, 1) * ($index === 1 ? 1 : 4)),
            'frequency' => 'MONTHLY',
            'interval' => 1,
            'count' => null,
            'end_date' => null,
        ])->save());

    $calendar = '#widgetScheduleCalendar .custom-calendar';
    $viewedMonth = $start->copy()->addMonth()->format('Y-m');
    $dayCell = "document.querySelector('{$calendar} .fc-day:not(.fc-day-other)[data-date^=\"{$viewedMonth}\"]')";

    $page = visit(route('home'));
    $this->waitUntil($page, "document.querySelector('{$calendar} .fc-next-button')");
    $page->click("{$calendar} .fc-next-button");
    $this->waitUntil($page, "{$dayCell} && document.querySelector('{$calendar} .fc-event')");

    $page->click("{$calendar} .fc-event");
    $this->waitUntil($page, "document.querySelector('[data-schedule-calendar-action=\"skip\"]')");

    // Hold back the reload that follows the skip: the outdated item must not be usable meanwhile
    $page->script(<<<'JS'
        () => {
            const get = window.axios.get;
            window.axios.get = (...args) => new Promise((resolve) => { window.releaseReload = resolve; })
                .then(() => get(...args));
        }
    JS);
    $page->click('[data-schedule-calendar-action="skip"]');
    $this->waitUntil($page, 'window.releaseReload');
    $page->click("{$calendar} .fc-event")
        ->assertNotPresent('.schedule-calendar-popover');
    $page->script('() => window.releaseReload()');

    // The skipped instance has left the month, and the month is still shown
    $this->waitUntil($page, "document.querySelector('{$calendar}') && !document.querySelector('{$calendar} .fc-event')");
    $this->waitUntil($page, $dayCell);
    $page->assertNoJavaScriptErrors();
})->group('extended');

it('ignores an outdated schedule list that arrives after a newer one', function () {
    $this->actingAs(User::where('email', 'demo@yaffa.cc')->firstOrFail());

    $page = visit(route('home'));
    $this->waitUntil($page, "document.querySelector('#widgetScheduleCalendar .fc')");

    // Two overlapping reloads: the newer one is answered first (nothing scheduled), then the older one
    $page->script(<<<'JS'
        () => {
            const answers = [];
            window.axios.get = () => new Promise((resolve) => answers.push(resolve));
            window.dispatchEvent(new CustomEvent('transaction-created'));
            window.dispatchEvent(new CustomEvent('transaction-created'));

            const outdated = {
                id: 1,
                transaction_type: 'withdrawal',
                transaction_schedule: { next_date: '2030-01-15' },
            };
            answers[1]({ data: { transactions: [] } });
            setTimeout(() => {
                answers[0]({ data: { transactions: [outdated] } });
                setTimeout(() => { window.outdatedAnswerHandled = true; });
            });
        }
    JS);
    $this->waitUntil($page, 'window.outdatedAnswerHandled');

    $page->assertNotPresent('#widgetScheduleCalendar .fc')
        ->assertNoJavaScriptErrors();
})->group('extended');
