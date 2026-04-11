<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright\Concerns;

use Generator;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Client;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Element;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Support\JavaScriptSerializer;

trait InteractsWithPlaywright
{
    private function sendMessage(string $method, array $params = []): Generator
    {
        return Client::instance()->execute($this->guid, $method, $params);
    }

    private function processResultResponse(Generator $response): mixed
    {
        /** @var array{result?: array{value: mixed}} $message */
        foreach ($response as $message) {
            if (isset($message['result']['value'])) {
                return JavaScriptSerializer::parseValue($message['result']['value']);
            }
        }

        return null;
    }

    private function processStringResponse(Generator $response): string
    {
        $result = $this->processResultResponse($response);

        if (! is_string($result) && ! is_numeric($result)) {
            return '';
        }

        return (string) $result;
    }

    private function processNullableStringResponse(Generator $response): ?string
    {
        $result = $this->processResultResponse($response);

        if ($result === null) {
            return null;
        }

        if (! is_string($result) && ! is_numeric($result)) {
            return null;
        }

        return (string) $result;
    }

    private function processBooleanResponse(Generator $response): bool
    {
        $result = $this->processResultResponse($response);

        return is_bool($result) && $result;
    }

    /** @return array<mixed> */
    private function processArrayResponse(Generator $response): array
    {
        $result = $this->processResultResponse($response);

        return (array) ($result ?? []);
    }

    private function processVoidResponse(Generator $response): void
    {
        iterator_to_array($response);
    }

    private function processElementCreationResponse(Generator $response): ?Element
    {
        /** @var array{method: string|null, params: array{type: string|null, guid: string}} $message */
        foreach ($response as $message) {
            if (
                isset($message['method'], $message['params']['type'], $message['params']['guid'])
                && $message['method'] === '__create__'
                && $message['params']['type'] === 'ElementHandle'
            ) {
                return new Element($message['params']['guid']);
            }
        }

        return null;
    }

    private function processBinaryResponse(Generator $response): string
    {
        /** @var array{result: array{binary: string|null}} $message */
        foreach ($response as $message) {
            if (isset($message['result']['binary'])) {
                return $message['result']['binary'];
            }
        }

        return '';
    }

    private function processFrameCreationResponse(Generator $response): ?string
    {
        /** @var array{result?: array{frame?: array{guid?: string}}} $message */
        foreach ($response as $message) {
            if (isset($message['result']['frame']['guid'])) {
                return $message['result']['frame']['guid'];
            }
        }

        return null;
    }
}
