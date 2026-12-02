<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Concerns;

use JackBayliss\LaravelPlaywrightDusk\Playwright\BrowserFactory;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Client;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Config;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Servers\PlaywrightNpmServer;
use JackBayliss\LaravelPlaywrightDusk\Support\Port;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\BeforeClass;

trait SupportsPlaywright
{
    /**
     * The running Playwright server process.
     */
    protected static ?PlaywrightNpmServer $playwrightServer = null;

    /**
     * The Playwright browser factory (used to launch/reuse a browser).
     */
    protected static ?BrowserFactory $playwrightBrowserFactory = null;

    /**
     * Start the Playwright server and connect the WebSocket client.
     *
     * Called once per test class, before any tests run.
     */
    #[BeforeClass]
    public static function startPlaywright(): void
    {
        if (isset($_SERVER['DUSK_HEADLESS_DISABLED']) || isset($_ENV['DUSK_HEADLESS_DISABLED'])) {
            Config::headed();
        }

        $url = static::playwrightServerUrl();

        if ($url === null) {
            static::$playwrightServer = PlaywrightNpmServer::create(
                static::playwrightBaseDirectory(),
                '127.0.0.1',
                Port::find(),
            );

            static::$playwrightServer->start();

            $url = static::$playwrightServer->url();
        }

        Client::instance()->connectTo(
            $url,
            Config::defaultBrowserType(),
            Config::isHeadless(),
        );

        static::$playwrightBrowserFactory = Config::browser();
    }

    /**
     * Shut down the Playwright browser and server after all tests in the class.
     */
    #[AfterClass]
    public static function stopPlaywright(): void
    {
        try {
            static::$playwrightBrowserFactory?->close();
        } finally {
            // Closing the connection still frees the browser if closing it directly failed.
            static::$playwrightBrowserFactory = null;

            static::$playwrightServer?->stop();
            static::$playwrightServer = null;

            Client::reset();
            Config::reset();
        }
    }

    /**
     * The host:port of an already running Playwright server, e.g. one in a separate Docker container.
     *
     * Defaults to null, which starts a local server from node_modules instead.
     */
    protected static function playwrightServerUrl(): ?string
    {
        return null;
    }

    /**
     * The base directory where node_modules/.bin/playwright lives.
     *
     * Defaults to the Laravel application root. Override in your TestCase
     * if your package.json lives somewhere else.
     */
    protected static function playwrightBaseDirectory(): string
    {
        return getcwd();
    }
}
