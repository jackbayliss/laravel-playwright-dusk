<?php

declare(strict_types=1);

namespace Tests\Browser;

use Tests\TestCase;

class ConsoleLogTest extends TestCase
{
    public function test_it_captures_console_logs(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/console')
                ->storeConsoleLog('console-test');
        });

        $log = file_get_contents(base_path('tests/Browser/console/console-test.log'));
        $entries = json_decode($log, true);

        $messages = array_column($entries, 'message');

        $this->assertContains('hello from playwright-dusk', $messages);
        $this->assertContains('a warning', $messages);
    }
}
