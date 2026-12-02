<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Exceptions;

use RuntimeException;

class PlaywrightConnectionException extends RuntimeException
{
    public static function closed(string $method): self
    {
        return new self("The Playwright server closed the connection while waiting for [{$method}].");
    }

    public static function unresponsive(string $method, int $seconds): self
    {
        return new self("Playwright did not respond to [{$method}] within {$seconds} seconds.");
    }
}
