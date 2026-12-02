<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright;

use Generator;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Support\JavaScriptSerializer;

class Page
{
    private const PENDING_REQUESTS_SECONDS = 5;

    private const PENDING_REQUESTS_POLL_MICROSECONDS = 25_000;

    private bool $closed = false;

    public function __construct(
        private readonly Context $context,
        private readonly string $guid,
        private readonly string $frameGuid,
    ) {}

    public function context(): Context
    {
        return $this->context;
    }

    public function guid(): string
    {
        return $this->guid;
    }

    public function frameGuid(): string
    {
        return $this->frameGuid;
    }

    public function url(): string
    {
        $result = $this->evaluate('() => window.location.href');

        return is_string($result) ? $result : '';
    }

    /** @param  array<string, mixed>  $options */
    public function goto(string $url, array $options = []): self
    {
        $response = $this->sendMessage('goto', [
            ...['url' => $url, 'waitUntil' => 'load'],
            ...$options,
        ]);

        $this->processVoidResponse($response);

        return $this;
    }

    public function title(): string
    {
        return $this->processStringResponse($this->sendMessage('title'));
    }

    public function content(): string
    {
        return $this->processStringResponse($this->sendMessage('content'));
    }

    public function reload(): self
    {
        $this->processVoidResponse($this->sendMessage('reload', ['waitUntil' => 'load']));

        return $this;
    }

    public function back(): self
    {
        $this->processVoidResponse($this->sendMessage('goBack'));

        return $this;
    }

    public function forward(): self
    {
        $this->processVoidResponse($this->sendMessage('goForward'));

        return $this;
    }

    public function setViewportSize(int $width, int $height): self
    {
        $this->processVoidResponse($this->sendMessage('setViewportSize', [
            'viewportSize' => ['width' => $width, 'height' => $height],
        ]));

        return $this;
    }

    /**
     * Give the page's fetch and XHR requests a moment to finish before navigating away aborts them.
     *
     * Playwright drives the browser quickly enough to navigate while a fire-and-forget request (e.g. saving
     * a reordered list) is still in flight, where ChromeDriver's slower commands happen to leave it time.
     * Gives up after a few seconds rather than failing, in case the page is long polling.
     */
    public function waitForPendingRequests(): void
    {
        $deadline = microtime(true) + self::PENDING_REQUESTS_SECONDS;

        while ((int) $this->evaluate('() => window.__playwrightDuskPendingRequests ?? 0') > 0 && microtime(true) < $deadline) {
            usleep(self::PENDING_REQUESTS_POLL_MICROSECONDS);
        }
    }

    public function mouseMove(float $x, float $y, int $steps = 1): self
    {
        $this->processVoidResponse($this->sendMessage('mouseMove', ['x' => $x, 'y' => $y, 'steps' => $steps]));

        return $this;
    }

    public function mouseDown(): self
    {
        $this->processVoidResponse($this->sendMessage('mouseDown'));

        return $this;
    }

    public function mouseUp(): self
    {
        $this->processVoidResponse($this->sendMessage('mouseUp'));

        return $this;
    }

    public function keyboardDown(string $key): self
    {
        $this->processVoidResponse($this->sendMessage('keyboardDown', ['key' => $key]));

        return $this;
    }

    public function keyboardUp(string $key): self
    {
        $this->processVoidResponse($this->sendMessage('keyboardUp', ['key' => $key]));

        return $this;
    }

    public function keyboardPress(string $key): self
    {
        $this->processVoidResponse($this->sendMessage('keyboardPress', ['key' => $key]));

        return $this;
    }

    public function keyboardType(string $text): self
    {
        $this->processVoidResponse($this->sendMessage('keyboardType', ['text' => $text]));

        return $this;
    }

    /** @return array{width: int, height: int} */
    public function viewportSize(): array
    {
        /** @var array{width: int, height: int} $result */
        $result = $this->evaluate('() => ({ width: window.innerWidth, height: window.innerHeight })');

        return $result;
    }

    public function locator(string $selector): Locator
    {
        return new Locator($this->frameGuid, $selector);
    }

    public function evaluate(string $expression, mixed $arg = null): mixed
    {
        $response = $this->sendMessage('evaluateExpression', [
            'expression' => $expression,
            'arg' => JavaScriptSerializer::serializeArgument($arg),
        ]);

        return $this->processResultResponse($response);
    }

    /**
     * Evaluate a JS expression that returns a Promise and await its resolution.
     * Use this when the expression needs to wait for async events (e.g. transitionend).
     */
    public function evaluateAsync(string $expression, mixed $arg = null): mixed
    {
        $response = $this->sendMessage('evaluateExpression', [
            'expression' => $expression,
            'arg' => JavaScriptSerializer::serializeArgument($arg),
            'awaitPromise' => true,
        ]);

        return $this->processResultResponse($response);
    }

    public function waitForLoadState(string $state = 'load'): self
    {
        Client::instance()->execute($this->guid, 'waitForLoadState', ['state' => $state]);

        return $this;
    }

    /**
     * Take a screenshot and return binary data (base64-encoded from Playwright).
     */
    public function screenshotBinary(bool $fullPage = true): ?string
    {
        $response = Client::instance()->execute($this->guid, 'screenshot', [
            'type' => 'png',
            'fullPage' => $fullPage,
            'caret' => 'hide',
            'animations' => 'disabled',
            'scale' => 'css',
        ]);

        foreach ($response as $message) {
            if (isset($message['result']['binary'])) {
                return $message['result']['binary'];
            }
        }

        return null;
    }

    /**
     * Screenshot the page and save to a file path.
     */
    public function screenshotToFile(string $filePath, bool $fullPage = true): void
    {
        $binary = $this->screenshotBinary($fullPage);

        if ($binary !== null) {
            $dir = dirname($filePath);
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($filePath, base64_decode($binary));
        }
    }

    /** @return array<int, array{message: string}> */
    public function consoleLogs(): array
    {
        $logs = $this->evaluate('() => window.__playwrightDuskConsoleLogs || []');

        return is_array($logs) ? $logs : [];
    }

    public function close(): void
    {
        if ($this->context->browser()->isClosed() || $this->context->isClosed() || $this->closed) {
            return;
        }

        $this->processVoidResponse($this->sendMessage('close'));
        $this->closed = true;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function addInitScript(string $script): self
    {
        $this->processVoidResponse($this->sendMessage('addInitScript', ['source' => $script]));

        return $this;
    }

    private function sendMessage(string $method, array $params = []): Generator
    {
        $pageLevelOps = [
            'close', 'goForward', 'goBack', 'reload', 'screenshot',
            'waitForLoadState', 'waitForURL', 'setViewportSize',
            'addInitScript', 'mouseMove', 'mouseDown', 'mouseUp',
            'keyboardDown', 'keyboardUp', 'keyboardPress', 'keyboardType',
        ];

        $guid = in_array($method, $pageLevelOps, true) ? $this->guid : $this->frameGuid;

        return Client::instance()->execute($guid, $method, $params);
    }

    private function processResultResponse(Generator $response): mixed
    {
        $result = null;

        foreach ($response as $message) {
            if (isset($message['result']['value'])) {
                $result = JavaScriptSerializer::parseValue($message['result']['value']);
            }
        }

        return $result;
    }

    private function processStringResponse(Generator $response): string
    {
        $result = $this->processResultResponse($response);

        return is_string($result) || is_numeric($result) ? (string) $result : '';
    }

    private function processVoidResponse(Generator $response): void
    {
        iterator_to_array($response);
    }
}
