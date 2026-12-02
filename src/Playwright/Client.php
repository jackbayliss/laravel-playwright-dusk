<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright;

use Amp\CancelledException;
use Amp\TimeoutCancellation;
use Amp\Websocket\Client\WebsocketConnection;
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
