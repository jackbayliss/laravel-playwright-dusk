<?php

declare(strict_types=1);

namespace Tests\Browser;

use Tests\TestCase;

class SelectTest extends TestCase
{
    public function test_it_can_select_a_specific_option(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/select')
                ->select('colour', 'green')
                ->click('#submit')
                ->assertSee('green');
        });
    }

    public function test_it_can_select_a_random_option(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/select')
                ->select('colour')
                ->click('#submit');

            $this->assertContains($browser->text('#result'), ['red', 'green', 'blue']);
        });
    }
}
