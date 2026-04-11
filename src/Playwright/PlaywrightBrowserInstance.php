<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright;

use JackBayliss\LaravelPlaywrightDusk\Playwright\Concerns\InteractsWithPlaywright;

class PlaywrightBrowserInstance
{
    use InteractsWithPlaywright;

    private bool $closed = false;

    /** @var array<int, Context> */
    private array $contexts = [];

    public function __construct(private readonly string $guid) {}

    /** @param  array<string, mixed>  $options */
    public function newContext(array $options = []): Context
    {
        $response = Client::instance()->execute($this->guid, 'newContext', $options);

        /** @var array{result: array{context: array{guid: string|null}}} $message */
        foreach ($response as $message) {
            if (isset($message['result']['context']['guid'])) {
                $context = new Context($this, $message['result']['context']['guid']);
            }
        }

        assert(isset($context), 'Browser context was not created successfully.');

        $this->contexts[] = $context;

        return $context;
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $response = $this->sendMessage('close');
        $this->processVoidResponse($response);

        $this->contexts = [];
        $this->closed = true;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }
}
