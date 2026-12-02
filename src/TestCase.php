<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk;

use Exception;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as FoundationTestCase;
use JackBayliss\LaravelPlaywrightDusk\Concerns\SupportsPlaywright;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Config;
use Laravel\Dusk\Browser;
use Laravel\Dusk\Concerns\ProvidesBrowser;

/**
 * Base test case for Playwright-backed Dusk tests.
 *
 * Extend this instead of Laravel\Dusk\TestCase. The public API is identical.
 * browse(), assertSee(), visit(), etc. all work, but the browser is driven by Playwright.
 */
abstract class TestCase extends FoundationTestCase
{
    use ProvidesBrowser, SupportsPlaywright;

    /**
     * Refresh the application and ensure the console kernel is bootstrapped
     * so that facades, providers, and config are all wired up before setUp runs.
     */
    protected function refreshApplication(): void
    {
        $this->app = $this->createApplication();
        $this->app->make(Kernel::class)->bootstrap();
    }

    protected function setUp(): void
    {
        parent::setUp();

        Browser::$baseUrl = $this->baseUrl();
        Browser::$storeScreenshotsAt = base_path('tests/Browser/screenshots');
        Browser::$storeConsoleLogAt = base_path('tests/Browser/console');
        Browser::$storeSourceAt = base_path('tests/Browser/source');

        Browser::$userResolver = function () {
            return $this->user();
        };
    }

    /**
     * Create the Playwright driver for a new browser instance.
     *
     * Called by ProvidesBrowser::createWebDriver() (with retries).
     * Each call creates a fresh browser context + page inside the shared browser.
     */
    protected function driver(): PlaywrightDriver
    {
        $browser = static::$playwrightBrowserFactory->launch();
        $context = $browser->newContext($this->contextOptions());
        $page = $context->newPage();

        // Inject a console-log collector so storeConsoleLog() works.
        $page->addInitScript(<<<'JS'
            window.__playwrightDuskConsoleLogs = [];
            ['log', 'warn', 'error', 'info', 'debug'].forEach(function(level) {
                var _orig = console[level].bind(console);
                console[level] = function() {
                    var msg = Array.prototype.slice.call(arguments).join(' ');
                    window.__playwrightDuskConsoleLogs.push({ level: level, message: msg });
                    _orig.apply(console, arguments);
                };
            });
        JS);

        // Intercept native browser dialogs so Dusk's waitForDialog/assertDialogOpened/
        // acceptDialog/dismissDialog work without relying on the WebDriver alert API.
        // The override stores the message in window.__playwrightDuskDialog and returns
        // window.__playwrightDuskNextDialogResult (default false = dismiss).
        $page->addInitScript(<<<'JS'
            window.__playwrightDuskDialog = null;
            window.__playwrightDuskNextDialogResult = false;
            (function () {
                function intercept(type) {
                    return function (message) {
                        window.__playwrightDuskDialog = { type: type, message: String(message == null ? '' : message) };
                        var result = window.__playwrightDuskNextDialogResult;
                        window.__playwrightDuskNextDialogResult = false;
                        return result;
                    };
                }
                window.confirm = intercept('confirm');
                window.alert   = intercept('alert');
                window.prompt  = function (message) {
                    window.__playwrightDuskDialog = { type: 'prompt', message: String(message == null ? '' : message) };
                    var result = window.__playwrightDuskNextDialogResult;
                    window.__playwrightDuskNextDialogResult = false;
                    return result === true ? '' : null;
                };
            })();
        JS);

        return new PlaywrightDriver($page, $context);
    }

    /**
     * The options used to create each browser context, e.g. viewport, userAgent or locale.
     *
     * @see https://playwright.dev/docs/api/class-browser#browser-new-context
     *
     * @return array<string, mixed>
     */
    protected function contextOptions(): array
    {
        return [];
    }

    /**
     * Wrap the driver in a PlaywrightBrowser instead of Dusk's default Browser.
     */
    protected function newBrowser($driver): PlaywrightBrowser
    {
        return new PlaywrightBrowser($driver);
    }

    /**
     * Determine the application's base URL.
     */
    protected function baseUrl(): string
    {
        return rtrim(config('app.url'), '/');
    }

    /**
     * Return the default user to authenticate.
     *
     * @throws Exception
     */
    protected function user(): mixed
    {
        throw new Exception('User resolver has not been set.');
    }

    /**
     * Determine whether the Dusk command has disabled headless mode.
     */
    protected function hasHeadlessDisabled(): bool
    {
        return isset($_SERVER['DUSK_HEADLESS_DISABLED']) || isset($_ENV['DUSK_HEADLESS_DISABLED']);
    }

    /**
     * Determine if the browser window should start maximized.
     */
    protected function shouldStartMaximized(): bool
    {
        return isset($_SERVER['DUSK_START_MAXIMIZED']) || isset($_ENV['DUSK_START_MAXIMIZED']);
    }
}
