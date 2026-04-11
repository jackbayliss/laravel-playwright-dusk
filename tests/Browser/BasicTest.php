<?php

declare(strict_types=1);

namespace Tests\Browser;

use Tests\TestCase;

class BasicTest extends TestCase
{
    public function test_it_can_visit_a_page_and_assert_text(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/')
                    ->assertSee('Welcome');
        });
    }

    public function test_it_can_click_a_link(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/')
                    ->click('#go-to-form')
                    ->assertPathIs('/form')
                    ->assertSee('Say Hello');
        });
    }

    public function test_it_can_fill_and_submit_a_form(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/form')
                    ->type('name', 'Taylor')
                    ->click('#submit')
                    ->assertPathIs('/')
                    ->assertSee('Hello, Taylor!');
        });
    }

    public function test_it_can_assert_the_page_title(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/')
                    ->assertTitle('Playwright Dusk Test App');
        });
    }

    public function test_it_can_take_a_screenshot(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/')->screenshot('home');
        });

        $this->assertFileExists(base_path('tests/Browser/screenshots/home.png'));
    }
}
