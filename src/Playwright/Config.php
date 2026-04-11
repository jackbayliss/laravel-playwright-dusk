<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk\Playwright;

class Config
{
    private static bool $headless = true;

    private static string $defaultBrowser = 'chromium';

    private static int $timeout = 30_000;

    /** @var array<string, BrowserFactory> */
    private static array $browserFactories = [];

    public static function isHeadless(): bool
    {
        return self::$headless;
    }

    public static function headed(): void
    {
        self::$headless = false;
    }

    public static function headless(): void
    {
        self::$headless = true;
    }

    public static function defaultBrowserType(): string
    {
        return self::$defaultBrowser;
    }

    public static function setBrowserType(string $type): void
    {
        self::$defaultBrowser = $type;
    }

    public static function setTimeout(int $milliseconds): void
    {
        self::$timeout = $milliseconds;
        Client::instance()->setTimeout($milliseconds);
    }

    public static function timeout(): int
    {
        return self::$timeout;
    }

    /**
     * Get (or lazily initialize) a BrowserFactory for the given browser type.
     */
    public static function browser(?string $type = null): BrowserFactory
    {
        $type ??= self::$defaultBrowser;

        if (isset(self::$browserFactories[$type])) {
            return self::$browserFactories[$type];
        }

        return self::initialize($type);
    }

    public static function close(): void
    {
        foreach (self::$browserFactories as $factory) {
            $factory->close();
        }
        self::$browserFactories = [];
    }

    public static function reset(): void
    {
        self::$browserFactories = [];
        self::$headless = true;
        self::$defaultBrowser = 'chromium';
        self::$timeout = 30_000;
    }

    private static function initialize(string $browser): BrowserFactory
    {
        $response = Client::instance()->execute('', 'initialize', [
            'sdkLanguage' => 'javascript',
        ]);

        /** @var array{method: string|null, params: array{type: string|null, guid: string, initializer: array{name: string|null, preLaunchedBrowser?: array{guid: string}}}} $message */
        foreach ($response as $message) {
            if (
                isset($message['method'])
                && $message['method'] === '__create__'
                && isset($message['params']['type'])
                && $message['params']['type'] === 'Playwright'
                && isset($message['params']['initializer']['preLaunchedBrowser'])
                && isset(self::$browserFactories[$browser])
            ) {
                self::$browserFactories[$browser]->prelaunch(
                    $message['params']['initializer']['preLaunchedBrowser']['guid'],
                );
            }

            if (
                isset($message['method'])
                && $message['method'] === '__create__'
                && isset($message['params']['type'])
                && $message['params']['type'] === 'BrowserType'
            ) {
                $name = $message['params']['initializer']['name'] ?? '';

                self::$browserFactories[$name] = new BrowserFactory(
                    $message['params']['guid'],
                    $name,
                    self::$headless,
                );
            }
        }

        return self::$browserFactories[$browser];
    }
}
