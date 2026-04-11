<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk\Playwright;

use Amp\Websocket\Client\WebsocketConnection;
use Generator;
use Jackbayliss\LaravelPlaywrightDusk\Exceptions\PlaywrightOutdatedException;
use PHPUnit\Framework\ExpectationFailedException;

use function Amp\Websocket\Client\connect;

class Client
{
    private static ?Client $instance = null;

    private ?WebsocketConnection $websocketConnection = null;

    private int $timeout = 30_000;

    public static function instance(): self
    {
        if (! self::$instance instanceof self) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function reset(): void
    {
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
            'metadata' => $meta,
        ]);

        $this->websocketConnection->sendText($requestJson);

        while (true) {
            $responseJson = $this->fetch($this->websocketConnection);
            /** @var array{id: string|null, params: array{add: string|null}, error: array{error: array{message: string|null}}} $response */
            $response = json_decode($responseJson, true);

            if (isset($response['error']['error']['message'])) {
                $message = $response['error']['error']['message'];

                if (str_contains($message, 'Playwright was just installed or updated')) {
                    throw new PlaywrightOutdatedException();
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

    private function fetch(WebsocketConnection $client): string
    {
        return (string) $client->receive()?->read();
    }
}
