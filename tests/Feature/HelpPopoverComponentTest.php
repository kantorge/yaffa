<?php

use Illuminate\Support\Facades\Blade;

it('renders field help as a labelled button that describes the field', function () {
    $html = Blade::render(
        '<x-help-popover id="alias-help" subject="Import alias" content="One name per line." />'
    );

    expect($html)
        ->toContain('type="button"')
        ->toContain('aria-label="Help: Import alias"')
        ->toContain('aria-describedby="alias-help"')
        ->toContain('data-help-content="One name per line."')
        ->toContain('<span id="alias-help" class="visually-hidden">One name per line.</span>');
});

it('falls back to a generic accessible name and escapes the help text', function () {
    $html = Blade::render('<x-help-popover :content="$content" />', ['content' => '"><script>x</script>']);

    expect($html)
        ->toContain('aria-label="More information"')
        ->not->toContain('<script>');
});
