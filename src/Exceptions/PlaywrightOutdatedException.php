<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk\Exceptions;

use RuntimeException;

class PlaywrightOutdatedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'Playwright was just installed or updated. Run: npx playwright install'
        );
    }
}
