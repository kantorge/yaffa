<?php

namespace Tests\Browser\Pages\Partials;

use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('extended')]
class DataLayerTest extends DuskTestCase
{
    protected static bool $migrationRun = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Migrate and seed only once for this file
        if (!static::$migrationRun) {
            $this->artisan('migrate:fresh');
            $this->artisan('db:seed');
            static::$migrationRun = true;
        }
    }

    public function testDataLayerIsPresentIfGtmIdIsSetForDemoUser(): void
    {
        // Make sure the GTM ID is set in the .env file, and sandbox mode is enabled
        $originalGtmId = $this->getConfig('yaffa.gtm_container_id');
        $originalSandboxMode = $this->getConfig('yaffa.sandbox_mode');

        $this->setConfig('yaffa.gtm_container_id', 'GTM-XXXXXXX');
        $this->setConfig('yaffa.sandbox_mode', true);

        $this->browse(function ($browser) {
            // Open the login page
            $browser->visit(route('login'))
                // Wait for the page to load
                ->waitForLocation('/login', 10)
                ->waitFor('#login', 10);

            // Make sure the dataLayer is not empty
            $output = $browser->script('return window.dataLayer;');

            $this->assertNotEmpty($output[0]);

            // Log in using the generic test (demo) user by continuing with the current browser session
            $browser
                ->type('email', $this::USER_EMAIL)
                ->type('password', 'demo')
                ->press('@login-button')
                // Wait for the page to load
                ->waitForRoute('home', [], 10)
                ->waitFor('footer', 10);

            // Make sure the dataLayer exists and the loginSuccess event is present, with the correct demo user flag
            $browser->waitForDataLayerEvent('loginSuccess', ['is_generic_demo_user' => true]);
            $output = $browser->script('
                const events = window.dataLayer.filter(function(item) {
                    return item.event === "loginSuccess" && item.is_generic_demo_user === true;
                });

                return events.length;');

            $this->assertEquals(1, $output[0]);

            // Finally, log out by submitting the logout form
            $browser->logout();
        });

        // Reset the original GTM ID and sandbox mode
        $this->setConfig('yaffa.gtm_container_id', $originalGtmId);
        $this->setConfig('yaffa.sandbox_mode', $originalSandboxMode);
    }
}
