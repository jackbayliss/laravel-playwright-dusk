<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright;

class BrowserFactory
{
    private ?PlaywrightBrowserInstance $browser = null;

    public function __construct(
        private readonly string $guid,
        private readonly string $name,
        private readonly bool $headless,
    ) {}

    public function prelaunch(string $guid): void
    {
        $this->browser = new PlaywrightBrowserInstance($guid);
    }

    public function launch(): PlaywrightBrowserInstance
    {
        if ($this->browser instanceof PlaywrightBrowserInstance) {
            return $this->browser;
        }

        $response = Client::instance()->execute($this->guid, 'launch', [
            'browserType' => $this->name,
            'headless' => $this->headless,
            'ignoreHttpsErrors' => true,
            'bypassCSP' => true,
        ]);

        /** @var array{result: array{browser: array{guid: string|null}}} $message */
        foreach ($response as $message) {
            if (isset($message['result']['browser']['guid'])) {
                $this->browser = new PlaywrightBrowserInstance($message['result']['browser']['guid']);
            }
        }

        assert($this->browser instanceof PlaywrightBrowserInstance, 'Browser was not created successfully.');

        return $this->browser;
    }

    public function close(): void
    {
        $this->browser?->close();
        $this->browser = null;
    }
}
