<?php

declare(strict_types=1);

namespace Tests\Browser;

use Tests\TestCase;

class ContextOptionsTest extends TestCase
{
    protected function contextOptions(): array
    {
        return [
            'viewport' => ['width' => 1024, 'height' => 768],
            'userAgent' => 'Laravel/Dusk',
            'locale' => 'en-GB',
        ];
    }

    public function test_it_creates_contexts_with_the_given_options(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/');

            $this->assertSame('Laravel/Dusk', $browser->script('return navigator.userAgent;')[0]);
            $this->assertSame('en-GB', $browser->script('return navigator.language;')[0]);
            $this->assertSame(1024, $browser->script('return window.innerWidth;')[0]);
        });
    }
}
