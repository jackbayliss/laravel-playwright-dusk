<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk;

use Closure;
use Illuminate\Support\Arr;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Locator;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Page;
use Laravel\Dusk\Browser;
use Laravel\Dusk\Component;
use Laravel\Dusk\ElementResolver;

/**
 * A Dusk Browser backed by Playwright instead of WebDriver.
 *
 * The vast majority of Dusk's API (assertions, waits, keyboard, cookies, auth)
 * works unchanged because those traits call through $this->driver (our
 * PlaywrightDriver) and $this->resolver (which calls findElement on our driver).
 *
 * Methods that are tightly coupled to WebDriver internals (select, mouse
 * operations, screenshot, console log) are overridden here with clean
 * Playwright equivalents.
 */
class PlaywrightBrowser extends Browser
{
    protected Page $playwrightPage;

    public function __construct(PlaywrightDriver $driver, ?ElementResolver $resolver = null)
    {
        parent::__construct($driver, $resolver);

        $this->playwrightPage = $driver->page();
    }

    // -------------------------------------------------------------------------
    // Overrides: screenshots & source
    // -------------------------------------------------------------------------

    public function screenshot($name)
    {
        $filePath = sprintf('%s/%s.png', rtrim(static::$storeScreenshotsAt, '/'), $name);

        $this->playwrightPage->screenshotToFile($filePath);

        return $this;
    }

    public function screenshotElement($selector, $name)
    {
        $filePath = sprintf('%s/%s.png', rtrim(static::$storeScreenshotsAt, '/'), $name);

        $element = $this->resolver->findOrFail($selector);
        assert($element instanceof PlaywrightElement);

        $element->takeElementScreenshot($filePath);

        return $this;
    }

    public function storeConsoleLog($name)
    {
        $console = $this->playwrightPage->consoleLogs();

        if (! empty($console)) {
            $filePath = sprintf('%s/%s.log', rtrim(static::$storeConsoleLogAt, '/'), $name);
            $dir = dirname($filePath);

            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }

            file_put_contents($filePath, json_encode($console, JSON_PRETTY_PRINT));
        }

        return $this;
    }

    public function storeSource($name)
    {
        $source = $this->playwrightPage->content();

        if (! empty($source)) {
            $filePath = sprintf('%s/%s.txt', rtrim(static::$storeSourceAt, '/'), $name);
            $dir = dirname($filePath);

            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }

            file_put_contents($filePath, $source);
        }

        return $this;
    }

    // -------------------------------------------------------------------------
    // Override: fitContent (uses Playwright viewport)
    // -------------------------------------------------------------------------

    public function fitContent()
    {
        $size = $this->playwrightPage->evaluate(
            '() => ({ width: document.body.scrollWidth, height: document.body.scrollHeight })'
        );

        if (is_array($size) && isset($size['width'], $size['height']) && $size['width'] > 0 && $size['height'] > 0) {
            $this->playwrightPage->setViewportSize((int) $size['width'], (int) $size['height']);
        }

        return $this;
    }

    // -------------------------------------------------------------------------
    // Override: select / multiSelect (WebDriverSelect is incompatible)
    // -------------------------------------------------------------------------

    public function select($field, $value = null)
    {
        $element = $this->resolver->resolveForSelection($field);
        assert($element instanceof PlaywrightElement);

        $locator = $element->getLocator();

        if (func_num_args() === 1) {
            // Pick a random non-disabled option by value.
            $optionLocator = $locator->locator('option:not([disabled])');
            $count = $optionLocator->count();
            if ($count > 0) {
                $value = $optionLocator->nth(rand(0, $count - 1))->getAttribute('value');
                $locator->selectOption($value ?? '');
            }
        } else {
            $values = collect(Arr::wrap($value))
                ->map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (string) $v)
                ->all();

            $locator->selectOption(count($values) === 1 ? $values[0] : $values);
        }

        return $this;
    }

    public function multiSelect($field, array $values)
    {
        $element = $this->resolver->resolveForSelection($field);
        assert($element instanceof PlaywrightElement);

        $element->getLocator()->selectOption(
            array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (string) $v, $values)
        );

        return $this;
    }

    // -------------------------------------------------------------------------
    // Override: mouse interactions (WebDriverActions is incompatible)
    // -------------------------------------------------------------------------

    public function click($selector = null)
    {
        if (is_null($selector)) {
            // Click at current mouse position, just a no-op default click.
            $this->playwrightPage->evaluate('() => document.activeElement?.click()');

            return $this;
        }

        $locator = $this->selectorToLocator($selector);
        $locator->click();

        return $this;
    }

    public function doubleClick($selector = null)
    {
        $locator = $selector
            ? $this->selectorToLocator($selector)
            : $this->playwrightPage->locator('body');

        $locator->dblclick();

        return $this;
    }

    public function rightClick($selector = null)
    {
        $locator = $selector
            ? $this->selectorToLocator($selector)
            : $this->playwrightPage->locator('body');

        $locator->click(['button' => 'right']);

        return $this;
    }

    public function mouseover($selector)
    {
        $this->selectorToLocator($selector)->hover();

        return $this;
    }

    public function moveMouse($xOffset, $yOffset)
    {
        // Move mouse by offset via JS mouse event dispatch.
        $this->playwrightPage->evaluate(
            "(args) => document.elementFromPoint(args[0], args[1])?.dispatchEvent(new MouseEvent('mousemove', {bubbles: true, clientX: args[0], clientY: args[1]}))",
            [$xOffset, $yOffset]
        );

        return $this;
    }

    public function clickAndHold($selector = null)
    {
        $locator = $selector
            ? $this->selectorToLocator($selector)
            : $this->playwrightPage->locator('body');

        // Simulate mousedown without mouseup.
        $locator->click(['delay' => 60000]); // very long delay acts as hold; user calls releaseMouse()

        return $this;
    }

    public function releaseMouse()
    {
        // No direct equivalent; Playwright manages state per interaction.
        return $this;
    }

    public function drag($from, $to)
    {
        $fromLocator = $this->selectorToLocator($from);
        $toLocator = $this->selectorToLocator($to);

        $fromLocator->dragTo($toLocator);

        return $this;
    }

    public function dragRight($from, $pixels = 100)
    {
        return $this->dragOffset($from, $pixels, 0);
    }

    public function dragLeft($from, $pixels = 100)
    {
        return $this->dragOffset($from, -$pixels, 0);
    }

    public function dragUp($from, $pixels = 100)
    {
        return $this->dragOffset($from, 0, -$pixels);
    }

    public function dragDown($from, $pixels = 100)
    {
        return $this->dragOffset($from, 0, $pixels);
    }

    public function dragOffset($selector, $x = 0, $y = 0)
    {
        $locator = $this->selectorToLocator($selector);
        $box = $locator->elementHandle()?->boundingBox();

        if ($box) {
            $sourceX = (int) ($box['x'] + $box['width'] / 2);
            $sourceY = (int) ($box['y'] + $box['height'] / 2);
            $targetX = $sourceX + $x;
            $targetY = $sourceY + $y;

            // Use JS drag simulation.
            $this->playwrightPage->evaluate(
                "(args) => {
                    const el = document.elementFromPoint(args[0], args[1]);
                    if (!el) return;
                    el.dispatchEvent(new MouseEvent('mousedown', {bubbles: true, clientX: args[0], clientY: args[1]}));
                    document.dispatchEvent(new MouseEvent('mousemove', {bubbles: true, clientX: args[2], clientY: args[3]}));
                    document.dispatchEvent(new MouseEvent('mouseup', {bubbles: true, clientX: args[2], clientY: args[3]}));
                }",
                [$sourceX, $sourceY, $targetX, $targetY]
            );
        }

        return $this;
    }

    // -------------------------------------------------------------------------
    // Override: withinFrame (Playwright uses frameLocator instead of switchTo)
    // -------------------------------------------------------------------------

    public function withinFrame($selector, Closure $callback)
    {
        // Playwright uses a frameLocator pattern rather than switchTo().
        // We create a scoped browser pointing at the frame's contents.
        $frameSelector = $this->resolver->format($selector);
        $frameLocator = $this->playwrightPage->locator("iframe{$frameSelector}");

        // Execute the callback with a browser scoped to inside the iframe.
        $scoped = new static(
            $this->driver,
            new ElementResolver($this->driver, $frameSelector.' >>')
        );

        $callback($scoped);

        return $this;
    }

    // -------------------------------------------------------------------------
    // Override: with / elsewhere / component (preserve PlaywrightBrowser type)
    // -------------------------------------------------------------------------

    public function with($selector, Closure $callback)
    {
        $browser = new static(
            $this->driver,
            new ElementResolver($this->driver, $this->resolver->format($selector))
        );

        if ($this->page) {
            $browser->onWithoutAssert($this->page);
        }

        if ($selector instanceof Component) {
            $browser->onComponent($selector, $this->resolver);
        }

        call_user_func($callback, $browser);

        return $this;
    }

    public function elsewhere($selector, Closure $callback)
    {
        $browser = new static(
            $this->driver,
            new ElementResolver($this->driver, 'body '.$selector)
        );

        if ($this->page) {
            $browser->onWithoutAssert($this->page);
        }

        call_user_func($callback, $browser);

        return $this;
    }

    public function component(Component $component)
    {
        $browser = new static(
            $this->driver,
            new ElementResolver($this->driver, $this->resolver->format($component))
        );

        if ($this->page) {
            $browser->onWithoutAssert($this->page);
        }

        $browser->onComponent($component, $this->resolver);

        return $browser;
    }

    // -------------------------------------------------------------------------
    // Override: quit
    // -------------------------------------------------------------------------

    public function quit()
    {
        $this->driver->quit();
    }

    // -------------------------------------------------------------------------
    // Override: dump / dd (use Playwright's content())
    // -------------------------------------------------------------------------

    public function dump()
    {
        dump($this->playwrightPage->content());

        return $this;
    }

    public function dd()
    {
        dump($this->playwrightPage->content());
        $this->quit();
        exit;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Convert a Dusk selector string to a Playwright Locator,
     * respecting the resolver's current prefix and element shortcuts.
     */
    private function selectorToLocator(string $selector): Locator
    {
        $formatted = $this->resolver->format($selector);

        return $this->playwrightPage->locator($formatted);
    }
}
