<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk\Exceptions;

use RuntimeException;

class PlaywrightNotInstalledException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'Playwright is not installed. Run: npm install && npx playwright install'
        );
    }
}
