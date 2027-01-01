<?php

it('reports the login of the demo user in the data layer', function () {
    config(['yaffa.gtm_container_id' => 'GTM-XXXXXXX', 'yaffa.sandbox_mode' => true]);

    $page = visit(route('login'));
    $this->waitUntil($page, 'window.dataLayer?.length > 0');

    $page->type('email', 'demo@yaffa.cc')
        ->type('password', 'demo')
        ->click('[dusk="login-button"]');

    $this->waitUntil($page, "location.pathname === '" . route('home', [], false) . "' && document.querySelector('footer')");
    $page->assertScript("window.dataLayer.filter((item) => item.event === 'loginSuccess' && item.is_generic_demo_user === true).length", 1);
})->group('extended');
