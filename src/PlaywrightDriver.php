<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk;

use Facebook\WebDriver\Exception\NoSuchAlertException;
use Facebook\WebDriver\Exception\NoSuchElementException;
use Facebook\WebDriver\WebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Facebook\WebDriver\WebDriverPoint;
use JackBayliss\LaravelPlaywrightDusk\Exceptions\PlaywrightConnectionException;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Client;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Context;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Page;

/**
 * A duck-typed WebDriver adapter that proxies to a Playwright Page.
 *
 * Dusk's Browser class and its traits call methods on $this->driver
 * (navigate, manage, executeScript, findElement, getTitle, etc.).
 * This class provides those methods backed by Playwright.
 */
class PlaywrightDriver implements WebDriver
{
    public const MAX_WAIT_INTERVAL_MILLISECONDS = 20;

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

    public function navigate(): object
    {
        $page = $this->page;

        return new class($page)
        {
            public function __construct(private readonly Page $page) {}

            public function to(string $url): void
            {
                $this->page->waitForPendingRequests();
                $this->page->goto($url);
            }

            public function refresh(): void
            {
                $this->page->waitForPendingRequests();
                $this->page->reload();
            }

            public function back(): void
            {
                $this->page->waitForPendingRequests();
                $this->page->back();
            }

            public function forward(): void
            {
                $this->page->waitForPendingRequests();
                $this->page->forward();
            }
        };
    }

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

                    public function setPosition(WebDriverPoint $point): void {}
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

            public function timeouts(): object
            {
                return new class
                {
                    public function setScriptTimeout(mixed $seconds): void {}

                    public function implicitlyWait(mixed $seconds): void {}

                    public function pageLoadTimeout(mixed $seconds): void {}
                };
            }
        };
    }

    public function switchTo(): object
    {
        $page = $this->page;

        return new class($page)
        {
            public function __construct(private readonly Page $page) {}

            public function defaultContent(): void {}

            public function frame(mixed $element): void {}

            public function alert(): PlaywrightAlert
            {
                $dialog = Client::instance()->openDialog();

                if ($dialog === null) {
                    throw new NoSuchAlertException('No dialog is open.');
                }

                return new PlaywrightAlert($dialog['guid'], $dialog['message']);
            }
        };
    }

    public function executeScript(string $script, array $arguments = []): mixed
    {
        // Wraps WebDriver-style scripts ("return document.title") so they work in Playwright's evaluate().
        $wrapped = "(function(args) { {$script} })(".json_encode($arguments).')';

        return $this->page->evaluate($wrapped);
    }

    public function executeAsyncScript(string $script, array $arguments = []): mixed
    {
        $wrapped = "(async function(args) { {$script} })(".json_encode($arguments).')';

        return $this->page->evaluate($wrapped);
    }

    public function findElement(WebDriverBy $by): PlaywrightElement
    {
        $locator = $this->page->locator($this->byToSelector($by));

        // Like WebDriver, as Dusk's ElementResolver relies on it to fall through to its next way of finding an element.
        if ($locator->count() === 0) {
            throw new NoSuchElementException('Unable to locate element: '.$by->getValue());
        }

        return new PlaywrightElement($locator->first(), $this->page);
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

    public function takeScreenshot($filePath = null): static
    {
        if ($filePath !== null) {
            $this->page->screenshotToFile($filePath);
        }

        return $this;
    }

    public function getCapabilities(): object
    {
        return new class
        {
            public function getBrowserName(): string
            {
                // Returning 'chrome' tells Dusk this browser supports remote logs.
                return 'chrome';
            }
        };
    }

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

    public function wait($timeout = 30, $interval = 250)
    {
        $driver = $this;

        return new class($timeout, $interval, $driver)
        {
            public function __construct(
                private readonly int $timeout,
                private readonly int $interval,
                private readonly mixed $driver,
            ) {}

            public function until(mixed $condition, string $message = ''): mixed
            {
                $started = microtime(true);

                $fn = $condition instanceof WebDriverExpectedCondition
                    ? $condition->getApply()
                    : $condition;

                while (true) {
                    try {
                        $result = $fn($this->driver);

                        if ($result) {
                            return $result;
                        }
                    } catch (PlaywrightConnectionException $e) {
                        throw $e; // Retrying can't help once the connection has failed.
                    } catch (\Exception) {
                        //
                    }

                    if (microtime(true) - $started > $this->timeout) {
                        throw new \Exception($message ?: "Timed out after {$this->timeout} seconds.");
                    }

                    // Each check is a quick message on an open socket, so checking more often than Dusk asks finishes waits sooner.
                    usleep(min($this->interval, PlaywrightDriver::MAX_WAIT_INTERVAL_MILLISECONDS) * 1000);
                }
            }
        };
    }

    public function close(): static
    {
        $this->page->close();

        return $this;
    }

    public function get($url): static
    {
        $this->page->goto($url);

        return $this;
    }

    public function getWindowHandle(): string
    {
        return $this->page->guid();
    }

    public function getWindowHandles(): array
    {
        return [$this->page->guid()];
    }

    public function execute($name, $params): mixed
    {
        return null;
    }

    public function quit(): void
    {
        $this->page->close();
        $this->context->close();
    }

    private function byToSelector(WebDriverBy $by): string
    {
        return match ($by->getMechanism()) {
            'id' => '#'.$by->getValue(),
            'name' => '[name='.json_encode($by->getValue()).']',
            'class name' => '.'.$by->getValue(),
            'link text' => 'a:text-is('.json_encode($by->getValue()).')',
            'partial link text' => 'a:has-text('.json_encode($by->getValue()).')',
            'xpath' => 'xpath='.$by->getValue(),
            default => $by->getValue(), // css selector and tag name
        };
    }
}
