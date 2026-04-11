<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverPoint;
use Jackbayliss\LaravelPlaywrightDusk\Playwright\Context;
use Jackbayliss\LaravelPlaywrightDusk\Playwright\Page;

/**
 * A duck-typed WebDriver adapter that proxies to a Playwright Page.
 *
 * Dusk's Browser class and its traits call methods on $this->driver
 * (navigate, manage, executeScript, findElement, getTitle, etc.).
 * This class provides those methods backed by Playwright.
 */
class PlaywrightDriver
{
    public function __construct(
        private readonly Page $page,
        private readonly Context $context,
    ) {}

    public function page(): Page
    {
        return $this->page;
    }

    public function context(): Context
    {
        return $this->context;
    }

    // -------------------------------------------------------------------------
    // Navigation
    // -------------------------------------------------------------------------

    public function navigate(): object
    {
        $page = $this->page;

        return new class($page)
        {
            public function __construct(private readonly Page $page) {}

            public function to(string $url): void
            {
                $this->page->goto($url);
            }

            public function refresh(): void
            {
                $this->page->reload();
            }

            public function back(): void
            {
                $this->page->back();
            }

            public function forward(): void
            {
                $this->page->forward();
            }
        };
    }

    // -------------------------------------------------------------------------
    // Management (window, cookies, logs)
    // -------------------------------------------------------------------------

    public function manage(): object
    {
        $page = $this->page;
        $context = $this->context;

        return new class($page, $context)
        {
            public function __construct(
                private readonly Page $page,
                private readonly Context $context,
            ) {}

            public function window(): object
            {
                $page = $this->page;

                return new class($page)
                {
                    public function __construct(private readonly Page $page) {}

                    public function maximize(): void
                    {
                        $this->page->setViewportSize(1920, 1080);
                    }

                    public function setSize(WebDriverDimension $size): void
                    {
                        $this->page->setViewportSize($size->getWidth(), $size->getHeight());
                    }

                    public function setPosition(WebDriverPoint $point): void
                    {
                        // No-op: viewport position is not meaningful in headless mode.
                    }
                };
            }

            public function getCookieNamed(string $name): ?array
            {
                foreach ($this->context->getCookies() as $cookie) {
                    if (($cookie['name'] ?? '') === $name) {
                        return $cookie;
                    }
                }

                return null;
            }

            /** @return array<int, array<string, mixed>> */
            public function getCookies(): array
            {
                return $this->context->getCookies();
            }

            /** @param  array<string, mixed>  $cookie */
            public function addCookie(array $cookie): void
            {
                // Playwright requires domain or url; ensure at least url is set.
                if (! isset($cookie['url']) && ! isset($cookie['domain'])) {
                    $cookie['url'] = $this->page->url();
                }

                $this->context->addCookies([$cookie]);
            }

            public function deleteCookieNamed(string $name): void
            {
                $this->context->clearCookies(['name' => $name]);
            }

            /** @return array<int, array<string, mixed>> */
            public function getLog(string $type): array
            {
                if ($type === 'browser') {
                    return $this->page->consoleLogs();
                }

                return [];
            }
        };
    }

    // -------------------------------------------------------------------------
    // Frame / Alert switching
    // -------------------------------------------------------------------------

    public function switchTo(): object
    {
        $page = $this->page;

        return new class($page)
        {
            public function __construct(private readonly Page $page) {}

            public function defaultContent(): void
            {
                // Playwright handles frame context through frame locators,
                // not a global "switch" — no action needed.
            }

            public function frame(mixed $element): void
            {
                // Advanced iframe switching can be done via
                // frameLocator() on a Locator. No-op for the default case.
            }

            public function alert(): object
            {
                // Dialog handling can be wired via page.on('dialog').
                // For now return a stub that prevents crashes.
                return new class
                {
                    public function getText(): string
                    {
                        return '';
                    }

                    public function accept(): void {}

                    public function dismiss(): void {}
                };
            }
        };
    }

    // -------------------------------------------------------------------------
    // JavaScript execution
    // -------------------------------------------------------------------------

    public function executeScript(string $script, array $arguments = []): mixed
    {
        // Wrap the script in a self-invoking function so WebDriver-style
        // scripts ("return document.title") work in Playwright's evaluate().
        $wrapped = "(function(args) { {$script} })(".json_encode($arguments).")";

        return $this->page->evaluate($wrapped);
    }

    public function executeAsyncScript(string $script, array $arguments = []): mixed
    {
        // Wrap as an async IIFE.
        $wrapped = "(async function(args) { {$script} })(".json_encode($arguments).")";

        return $this->page->evaluate($wrapped);
    }

    // -------------------------------------------------------------------------
    // Element finding
    // -------------------------------------------------------------------------

    public function findElement(WebDriverBy $by): PlaywrightElement
    {
        $selector = $this->byToSelector($by);

        return new PlaywrightElement($this->page->locator($selector), $this->page);
    }

    /** @return PlaywrightElement[] */
    public function findElements(WebDriverBy $by): array
    {
        $selector = $this->byToSelector($by);
        $locator = $this->page->locator($selector);
        $count = $locator->count();

        $elements = [];
        for ($i = 0; $i < $count; $i++) {
            $elements[] = new PlaywrightElement($locator->nth($i), $this->page);
        }

        return $elements;
    }

    // -------------------------------------------------------------------------
    // Page info
    // -------------------------------------------------------------------------

    public function getTitle(): string
    {
        return $this->page->title();
    }

    public function getCurrentURL(): string
    {
        return $this->page->url();
    }

    public function getPageSource(): string
    {
        return $this->page->content();
    }

    // -------------------------------------------------------------------------
    // Screenshots
    // -------------------------------------------------------------------------

    public function takeScreenshot(string $filePath): void
    {
        $this->page->screenshotToFile($filePath);
    }

    // -------------------------------------------------------------------------
    // Capabilities stub (used by Dusk to check if browser supports remote logs)
    // -------------------------------------------------------------------------

    public function getCapabilities(): object
    {
        return new class
        {
            public function getBrowserName(): string
            {
                // Returning 'chrome' tells Dusk this browser supports remote logs.
                // PlaywrightBrowser overrides storeConsoleLog() so this is a fallback.
                return 'chrome';
            }
        };
    }

    // -------------------------------------------------------------------------
    // Mouse (stub — actual mouse ops are handled in PlaywrightBrowser overrides)
    // -------------------------------------------------------------------------

    public function getMouse(): object
    {
        $page = $this->page;

        return new class($page)
        {
            public function __construct(private readonly Page $page) {}

            public function mouseMove(mixed $coordinates): void
            {
                if (is_array($coordinates)) {
                    $x = $coordinates['x'] ?? 0;
                    $y = $coordinates['y'] ?? 0;
                    $this->page->evaluate("() => document.elementFromPoint({$x}, {$y})?.dispatchEvent(new MouseEvent('mouseover', {bubbles: true}))");
                }
            }
        };
    }

    // -------------------------------------------------------------------------
    // Wait (used by WaitsForElements for driver-level waits)
    // -------------------------------------------------------------------------

    public function wait(int $timeout = 30, int $interval = 250): object
    {
        return new class($timeout, $interval)
        {
            public function __construct(
                private readonly int $timeout,
                private readonly int $interval,
            ) {}

            public function until(callable $condition, string $message = ''): mixed
            {
                $started = microtime(true);

                while (true) {
                    try {
                        $result = $condition();

                        if ($result) {
                            return $result;
                        }
                    } catch (\Exception) {
                        //
                    }

                    if (microtime(true) - $started > $this->timeout) {
                        throw new \Exception($message ?: "Timed out after {$this->timeout} seconds.");
                    }

                    usleep($this->interval * 1000);
                }
            }
        };
    }

    // -------------------------------------------------------------------------
    // Lifecycle
    // -------------------------------------------------------------------------

    public function quit(): void
    {
        $this->page->close();
        $this->context->close();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function byToSelector(WebDriverBy $by): string
    {
        return match ($by->getMechanism()) {
            'id' => '#'.$by->getValue(),
            'tag name' => $by->getValue(),
            'xpath' => 'xpath='.$by->getValue(),
            default => $by->getValue(), // css selector, name, etc.
        };
    }
}
