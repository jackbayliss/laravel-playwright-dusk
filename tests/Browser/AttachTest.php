<?php

declare(strict_types=1);

namespace Tests\Browser;

use Tests\TestCase;

class AttachTest extends TestCase
{
    public function test_it_can_attach_a_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'attach').'.txt';
        file_put_contents($path, 'Hello from PHP');

        $this->browse(function ($browser) use ($path) {
            $browser->visit('/upload')
                ->attach('document', $path)
                ->click('#submit')
                ->assertSeeIn('#result', basename($path).': Hello from PHP');
        });

        unlink($path);
    }
}
