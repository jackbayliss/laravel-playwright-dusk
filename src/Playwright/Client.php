<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright;

use Amp\CancelledException;
use Amp\TimeoutCancellation;
use Amp\Websocket\Client\WebsocketConnection;
use Facebook\WebDriver\Exception\UnexpectedAlertOpenException;
use Generator;
use JackBayliss\LaravelPlaywrightDusk\Exceptions\PlaywrightConnectionException;
use JackBayliss\LaravelPlaywrightDusk\Exceptions\PlaywrightOutdatedException;
use PHPUnit\Framework\ExpectationFailedException;

use function Amp\Websocket\Client\connect;

class Client
{
    /**
     * Milliseconds to wait beyond Playwright's own timeout before giving up on a response.
     */
    private const RESPONSE_GRACE_PERIOD = 5_000;

    /**
     * Seconds to spend reading events the server sends between commands, such as a dialog opening.
     */
    private const EVENT_READ_SECONDS = 0.01;

    /** @var array<string, array{guid: string, type: string, message: string, promptText: string|null}> */
    private array $openDialogs = [];

    private static ?Client $instance = null;

    private ?WebsocketConnection $websocketConnection = null;

    private int $timeout = 30_000;

    public static function instance(): self
    {
        if (! self::$instance instanceof self) {
            self::$instance = new self;
        }

        return self::$instance;
    }

    /**
     * Close the connection, which also makes the server close any browser it launched for it.
     */
    public static function reset(): void
    {
        self::$instance?->websocketConnection?->close();
        self::$instance = null;
    }

    public function connectTo(string $url, string $browserType = 'chromium', bool $headless = true): void
    {
        if ($this->websocketConnection instanceof WebsocketConnection) {
            return;
        }

        $launchOptions = json_encode([
            'headless' => $headless,
            'ignoreHTTPSErrors' => true,
            'bypassCSP' => true,
        ]);

        $this->websocketConnection = connect(
            "ws://{$url}?browser={$browserType}&launch-options={$launchOptions}",
        );
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $meta
     * @return Generator<array<string, mixed>>
     */
    public function execute(string $guid, string $method, array $params = [], array $meta = []): Generator
    {
        assert($this->websocketConnection instanceof WebsocketConnection, 'WebSocket client is not connected.');

        // Like ChromeDriver, which dismisses an unhandled dialog and reports it, rather than the page staying blocked.
        if ($this->openDialogs !== [] && ! in_array($method, ['accept', 'dismiss'], true)) {
            $message = array_values($this->openDialogs)[0]['message'];

            foreach (array_keys($this->openDialogs) as $dialogGuid) {
                $this->closeDialog($dialogGuid, accept: false);
            }

            throw new UnexpectedAlertOpenException('unexpected alert open: '.$message);
        }

        $requestId = uniqid();

        $requestJson = (string) json_encode([
            'id' => $requestId,
            'guid' => $guid,
            'method' => $method,
            'params' => ['timeout' => $this->timeout, ...$params],
            'metadata' => ['timeout' => $this->timeout, ...$meta], // Newer Playwright versions only read the timeout from here.
        ]);

        $this->websocketConnection->sendText($requestJson);

        while (true) {
            $responseJson = $this->fetch($this->websocketConnection, $method);
            /** @var array{id: string|null, params: array{add: string|null}, error: array{error: array{message: string|null}}} $response */
            $response = json_decode($responseJson, true);

            // Like WebDriver, a command returns once it opens a dialog, rather than waiting until the dialog is handled.
            if ($this->trackDialogs($response)) {
                break;
            }

            // A late response to a command that an earlier dialog interrupted.
            if (isset($response['id']) && $response['id'] !== $requestId) {
                continue;
            }

            if (isset($response['error']['error']['message'])) {
                $message = $response['error']['error']['message'];

                if (str_contains($message, 'Playwright was just installed or updated')) {
                    throw new PlaywrightOutdatedException;
                }

                throw new ExpectationFailedException($message);
            }

            yield $response;

            if (
                (isset($response['id']) && $response['id'] === $requestId)
                || (isset($params['waitUntil']) && isset($response['params']['add']) && $params['waitUntil'] === $response['params']['add'])
            ) {
                break;
            }
        }
    }

    /**
     * The oldest dialog still open, after reading any the server sent while no command was running.
     *
     * @return array{guid: string, type: string, message: string, promptText: string|null}|null
     */
    public function openDialog(): ?array
    {
        assert($this->websocketConnection instanceof WebsocketConnection, 'WebSocket client is not connected.');

        if ($this->openDialogs !== []) {
            return array_values($this->openDialogs)[0];
        }

        $cancellation = new TimeoutCancellation(self::EVENT_READ_SECONDS);

        try {
            while (($message = $this->websocketConnection->receive($cancellation)) !== null) {
                $this->trackDialogs(json_decode($message->buffer($cancellation), true));
            }
        } catch (CancelledException) {
            //
        }

        return array_values($this->openDialogs)[0] ?? null;
    }

    public function typeInDialog(string $guid, string $text): void
    {
        $this->openDialogs[$guid]['promptText'] = $text;
    }

    public function closeDialog(string $guid, bool $accept): void
    {
        $promptText = $this->openDialogs[$guid]['promptText'] ?? null;

        unset($this->openDialogs[$guid]);

        $params = $accept && $promptText !== null ? ['promptText' => $promptText] : [];

        foreach ($this->execute($guid, $accept ? 'accept' : 'dismiss', $params) as $message) {
            //
        }
    }

    /**
     * Keep track of dialogs, which stay open (blocking the page) until accepted or dismissed, as with WebDriver.
     *
     * @param  array<string, mixed>|null  $message
     */
    private function trackDialogs(?array $message): bool
    {
        if (($message['method'] ?? null) !== '__create__' || ($message['params']['type'] ?? null) !== 'Dialog') {
            return false;
        }

        $this->openDialogs[$message['params']['guid']] = [
            'guid' => $message['params']['guid'],
            'type' => $message['params']['initializer']['type'],
            'message' => $message['params']['initializer']['message'],
            'promptText' => null,
        ];

        return true;
    }

    public function setTimeout(int $timeout): void
    {
        $this->timeout = $timeout;
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    /**
     * Wait for the next message, failing rather than hanging if Playwright stops responding.
     */
    private function fetch(WebsocketConnection $client, string $method): string
    {
        // Playwright enforces the timeout itself, so the grace period only catches it hanging or dying.
        $seconds = (int) (($this->timeout + self::RESPONSE_GRACE_PERIOD) / 1000);
        $cancellation = new TimeoutCancellation($seconds);

        try {
            $message = $client->receive($cancellation);

            if ($message === null) {
                throw PlaywrightConnectionException::closed($method);
            }

            return $message->buffer($cancellation);
        } catch (CancelledException) {
            throw PlaywrightConnectionException::unresponsive($method, $seconds);
        }
    }
}
