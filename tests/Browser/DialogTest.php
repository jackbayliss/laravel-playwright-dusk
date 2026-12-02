<?php

declare(strict_types=1);

namespace Tests\Browser;

use Tests\TestCase;

class DialogTest extends TestCase
{
    public function test_it_keeps_an_alert_open_until_accepted(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/dialogs')
                ->click('#alert')
                ->waitForDialog()
                ->assertDialogOpened('Hello')
                ->acceptDialog()
                ->waitForTextIn('#result', 'alerted');
        });
    }

    public function test_it_can_accept_or_dismiss_a_confirm(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/dialogs')
                ->click('#confirm')
                ->waitForDialog()
                ->assertDialogOpened('Sure?')
                ->acceptDialog()
                ->waitForTextIn('#result', 'confirmed')
                ->click('#confirm')
                ->waitForDialog()
                ->dismissDialog()
                ->waitForTextIn('#result', 'cancelled');
        });
    }

    public function test_it_can_type_in_a_prompt(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/dialogs')
                ->click('#prompt')
                ->waitForDialog()
                ->typeInDialog('Taylor')
                ->acceptDialog()
                ->waitForTextIn('#result', 'Taylor');
        });
    }
}
