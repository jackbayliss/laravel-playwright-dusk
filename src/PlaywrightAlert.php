<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk;

use JackBayliss\LaravelPlaywrightDusk\Playwright\Client;

/**
 * A duck-typed WebDriverAlert for an open dialog, which Dusk's dialog methods use via switchTo()->alert().
 */
class PlaywrightAlert
{
    public function __construct(
        private readonly string $guid,
        private readonly string $message,
    ) {}

    public function getText(): string
    {
        return $this->message;
    }

    public function sendKeys(string $value): static
    {
        Client::instance()->typeInDialog($this->guid, $value);

        return $this;
    }

    public function accept(): void
    {
        Client::instance()->closeDialog($this->guid, accept: true);
    }

    public function dismiss(): void
    {
        Client::instance()->closeDialog($this->guid, accept: false);
    }
}
