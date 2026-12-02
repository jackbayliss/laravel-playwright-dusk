<?php

declare(strict_types=1);

namespace Tests\Browser;

use Tests\TestCase;

/**
 * Covers behaviour where Playwright's defaults differ from the WebDriver behaviour Dusk tests rely on.
 */
class DuskParityTest extends TestCase
{
    public function test_it_presses_buttons_by_their_text(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/visibility')
                ->press('Reveal clipped text')
                ->assertVisible('#clipped');
        });
    }

    public function test_it_ignores_selecting_a_value_without_an_option(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/select')
                ->select('colour', 'blue')
                ->select('colour', 'purple')
                ->assertSelected('colour', 'blue');
        });
    }

    public function test_it_selects_an_option_by_clicking_it(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/select')
                ->click('#colour option[value="green"]')
                ->assertSelected('colour', 'green');
        });
    }

    public function test_it_types_keys_at_the_end_of_existing_text(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/form')
                ->type('name', 'Tay')
                ->click('h1')
                ->keys('#name', 'lo')
                ->append('name', 'r')
                ->assertInputValue('name', 'Taylor')
                ->keys('#name', '{backspace}', '{backspace}')
                ->assertInputValue('name', 'Tayl')
                ->keys('#name', ['{shift}', 'or'], '!')
                ->assertInputValue('name', 'TaylOR!');
        });
    }

    public function test_it_treats_clipped_and_transparent_elements_as_hidden(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/visibility')
                ->assertVisible('#shown')
                ->assertMissing('#clipped')
                ->assertMissing('#transparent')
                ->click('#reveal')
                ->waitFor('#clipped');
        });
    }
}
