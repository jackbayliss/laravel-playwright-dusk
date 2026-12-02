<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright;

use Exception;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Concerns\InteractsWithPlaywright;

class Context
{
    use InteractsWithPlaywright;

    private bool $closed = false;

    public function __construct(
        private readonly PlaywrightBrowserInstance $browser,
        private readonly string $guid
    ) {}

    public function browser(): PlaywrightBrowserInstance
    {
        return $this->browser;
    }

    /**
     * Keep dialogs open until they're accepted or dismissed, as WebDriver does, instead of Playwright dismissing them.
     */
    public function keepDialogsOpen(): void
    {
        $this->processVoidResponse($this->sendMessage('updateSubscription', ['event' => 'dialog', 'enabled' => true]));
    }

    public function newPage(): Page
    {
        $response = Client::instance()->execute($this->guid, 'newPage');

        $frameGuid = '';
        $pageGuid = '';

        /** @var array{method: string|null, params: array{type: string|null, guid: string, initializer: array{url: string}}, result: array{page: array{guid: string|null}}} $message */
        foreach ($response as $message) {
            if (isset($message['method']) && $message['method'] === '__create__' && (isset($message['params']['type']) && $message['params']['type'] === 'Frame')) {
                $frameGuid = $message['params']['guid'];
            }

            if (isset($message['result']['page']['guid'])) {
                $pageGuid = $message['result']['page']['guid'];
            }
        }

        return new Page($this, $pageGuid, $frameGuid);
    }

    public function close(): void
    {
        if ($this->browser->isClosed() || $this->closed) {
            return;
        }

        try {
            $response = $this->sendMessage('close');
            $this->processVoidResponse($response);
        } catch (Exception $e) {
            if (str_contains($e->getMessage(), 'has been closed')) {
                return;
            }

            throw $e;
        }

        $this->closed = true;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function addInitScript(string $script): self
    {
        $response = $this->sendMessage('addInitScript', ['source' => $script]);
        $this->processVoidResponse($response);

        return $this;
    }

    /**
     * Get all cookies for the context.
     *
     * @param  string[]  $urls
     * @return array<int, array<string, mixed>>
     */
    public function getCookies(array $urls = []): array
    {
        $params = $urls ? ['urls' => $urls] : [];
        $response = $this->sendMessage('cookies', $params);

        /** @var array{result?: array{cookies?: array<int, array<string, mixed>>}} $message */
        foreach ($response as $message) {
            if (isset($message['result']['cookies'])) {
                return $message['result']['cookies'];
            }
        }

        return [];
    }

    /**
     * Add cookies to the context.
     *
     * @param  array<int, array<string, mixed>>  $cookies
     */
    public function addCookies(array $cookies): void
    {
        $response = $this->sendMessage('addCookies', ['cookies' => $cookies]);
        $this->processVoidResponse($response);
    }

    /**
     * Clear cookies from the context.
     *
     * @param  array<string, mixed>  $filter  Optional: {name?, domain?, path?}
     */
    public function clearCookies(array $filter = []): void
    {
        $params = $filter ? ['filter' => $filter] : [];
        $response = $this->sendMessage('clearCookies', $params);
        $this->processVoidResponse($response);
    }
}
