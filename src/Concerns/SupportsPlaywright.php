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

        $host = '127.0.0.1';
        $port = Port::find();

        static::$playwrightServer = PlaywrightNpmServer::create(
            static::playwrightBaseDirectory(),
            $host,
            $port,
        );

        static::$playwrightServer->start();

        Client::instance()->connectTo(
            static::$playwrightServer->url(),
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
        if (static::$playwrightBrowserFactory !== null) {
            static::$playwrightBrowserFactory->close();
            static::$playwrightBrowserFactory = null;
        }

        if (static::$playwrightServer !== null) {
            static::$playwrightServer->stop();
            static::$playwrightServer = null;
        }

        Client::reset();
        Config::reset();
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
