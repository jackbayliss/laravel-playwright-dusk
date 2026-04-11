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
use PHPUnit\Framework\Assert;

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

    /** Selector of the most recently clicked element, used by acceptDialog() to re-trigger the action. */
    protected ?string $lastClickedSelector = null;

    public function __construct(PlaywrightDriver $driver, ?ElementResolver $resolver = null)
    {
        parent::__construct($driver, $resolver);

        $this->playwrightPage = $driver->page();
    }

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

    public function assertPresent($selector): static
    {
        Assert::assertTrue(
            $this->present($selector),
            "Element [{$this->resolver->format($selector)}] is not present."
        );

        return $this;
    }

    public function assertNotPresent($selector): static
    {
        Assert::assertFalse(
            $this->present($selector),
            "Element [{$this->resolver->format($selector)}] is present."
        );

        return $this;
    }

    public function assertSeeIn($selector, $text, $ignoreCase = false): static
    {
        $fullSelector = $this->resolver->format($selector);
        $content = (string) $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el ? el.innerText : ""; }',
            $fullSelector
        );

        Assert::assertTrue(
            $ignoreCase ? str_contains(mb_strtolower($content), mb_strtolower((string) $text)) : str_contains($content, (string) $text),
            "Did not see expected text [{$text}] within element [{$fullSelector}]."
        );

        return $this;
    }

    public function assertDontSeeIn($selector, $text, $ignoreCase = false): static
    {
        $fullSelector = $this->resolver->format($selector);
        $content = (string) $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el ? el.innerText : ""; }',
            $fullSelector
        );

        Assert::assertFalse(
            $ignoreCase ? str_contains(mb_strtolower($content), mb_strtolower((string) $text)) : str_contains($content, (string) $text),
            "Saw unexpected text [{$text}] within element [{$fullSelector}]."
        );

        return $this;
    }

    public function assertSeeAnythingIn($selector): static
    {
        $fullSelector = $this->resolver->format($selector);
        $content = (string) $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el ? el.innerText : ""; }',
            $fullSelector
        );

        Assert::assertNotEmpty(
            $content,
            "Saw unexpected text [''] within element [{$fullSelector}]."
        );

        return $this;
    }

    public function assertSeeNothingIn($selector): static
    {
        $fullSelector = $this->resolver->format($selector);
        $content = (string) $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el ? el.innerText : ""; }',
            $fullSelector
        );

        Assert::assertEmpty(
            $content,
            "Did not see expected text [''] within element [{$fullSelector}]."
        );

        return $this;
    }

    public function assertAttribute($selector, $attribute, $value): static
    {
        $fullSelector = $this->resolver->format($selector);
        $actual = $this->playwrightPage->evaluate(
            '(args) => { const el = document.querySelector(args[0]); return el ? el.getAttribute(args[1]) : null; }',
            [$fullSelector, $attribute]
        );

        Assert::assertNotNull(
            $actual,
            "Did not see expected attribute [{$attribute}] within element [{$fullSelector}]."
        );
        Assert::assertEquals(
            $value,
            $actual,
            "Expected '{$attribute}' attribute [{$value}] does not equal actual value [{$actual}]."
        );

        return $this;
    }

    public function assertAttributeMissing($selector, $attribute): static
    {
        $fullSelector = $this->resolver->format($selector);
        $actual = $this->playwrightPage->evaluate(
            '(args) => { const el = document.querySelector(args[0]); return el ? el.getAttribute(args[1]) : null; }',
            [$fullSelector, $attribute]
        );

        Assert::assertNull(
            $actual,
            "Saw unexpected attribute [{$attribute}] within element [{$fullSelector}]."
        );

        return $this;
    }

    public function assertAttributeContains($selector, $attribute, $value): static
    {
        $fullSelector = $this->resolver->format($selector);
        $actual = $this->playwrightPage->evaluate(
            '(args) => { const el = document.querySelector(args[0]); return el ? el.getAttribute(args[1]) : null; }',
            [$fullSelector, $attribute]
        );

        Assert::assertNotNull(
            $actual,
            "Did not see expected attribute [{$attribute}] within element [{$fullSelector}]."
        );
        Assert::assertStringContainsString(
            $value,
            $actual,
            "Attribute '{$attribute}' does not contain [{$value}]. Full attribute value was [{$actual}]."
        );

        return $this;
    }

    public function assertAttributeDoesntContain($selector, $attribute, $value): static
    {
        $fullSelector = $this->resolver->format($selector);
        $actual = $this->playwrightPage->evaluate(
            '(args) => { const el = document.querySelector(args[0]); return el ? el.getAttribute(args[1]) : null; }',
            [$fullSelector, $attribute]
        );

        if ($actual === null) {
            return $this;
        }

        Assert::assertStringNotContainsString(
            $value,
            $actual,
            "Attribute '{$attribute}' contains [{$value}]. Full attribute value was [{$actual}]."
        );

        return $this;
    }

    public function assertValue($selector, $value): static
    {
        $fullSelector = $this->resolver->format($selector);
        $actual = $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el && "value" in el ? el.value : null; }',
            $fullSelector
        );

        Assert::assertEquals(
            $value,
            $actual,
            "Did not see expected value [{$value}] within element [{$fullSelector}]."
        );

        return $this;
    }

    public function assertValueIsNot($selector, $value): static
    {
        $fullSelector = $this->resolver->format($selector);
        $actual = $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el && "value" in el ? el.value : null; }',
            $fullSelector
        );

        Assert::assertNotEquals(
            $value,
            $actual,
            "Saw unexpected value [{$value}] within element [{$fullSelector}]."
        );

        return $this;
    }

    public function waitFor($selector, $seconds = null)
    {
        $fullSelector = $this->resolver->format($selector);
        $message = $this->formatTimeOutMessage('Waited %s seconds for selector', $selector);

        return $this->waitUsing($seconds, 100, function () use ($fullSelector) {
            return (bool) $this->playwrightPage->evaluate(
                '(s) => {
                    const els = document.querySelectorAll(s);
                    if (els.length === 0) return false;
                    // Non-rendered elements are valid without layout dimensions
                    const nonRendered = ["OPTION", "DATALIST", "TEMPLATE", "SCRIPT", "STYLE"];
                    return Array.from(els).some(el => {
                        if (nonRendered.includes(el.tagName)) return true;
                        const style = window.getComputedStyle(el);
                        if (style.display === "none" || style.visibility === "hidden") return false;
                        const rect = el.getBoundingClientRect();
                        return rect.width > 0 || rect.height > 0;
                    });
                }',
                $fullSelector
            );
        }, $message);
    }

    public function assertMissing($selector): static
    {
        $fullSelector = $this->resolver->format($selector);

        $missing = (bool) $this->playwrightPage->evaluate(
            '(s) => {
                const els = document.querySelectorAll(s);
                if (els.length === 0) return true;
                return Array.from(els).every(el => {
                    const style = window.getComputedStyle(el);
                    if (style.display === "none" || style.visibility === "hidden") return true;
                    const rect = el.getBoundingClientRect();
                    return rect.width === 0 && rect.height === 0;
                });
            }',
            $fullSelector
        );

        Assert::assertTrue($missing, "Saw unexpected element [{$fullSelector}].");

        return $this;
    }

    public function waitUntilMissing($selector, $seconds = null)
    {
        $fullSelector = $this->resolver->format($selector);
        $message = $this->formatTimeOutMessage('Waited %s seconds for removal of selector', $selector);

        return $this->waitUsing($seconds, 100, function () use ($fullSelector) {
            return (bool) $this->playwrightPage->evaluate(
                '(s) => {
                    const els = document.querySelectorAll(s);
                    if (els.length === 0) return true;
                    return Array.from(els).every(el => {
                        const style = window.getComputedStyle(el);
                        if (style.display === "none" || style.visibility === "hidden") return true;
                        const rect = el.getBoundingClientRect();
                        return rect.width === 0 && rect.height === 0;
                    });
                }',
                $fullSelector
            );
        }, $message);
    }

    public function waitUntilEnabled($selector, $seconds = null)
    {
        $fullSelector = $this->resolver->format($selector);
        $message = $this->formatTimeOutMessage('Waited %s seconds for element to be enabled', $selector);

        return $this->waitUsing($seconds, 100, function () use ($fullSelector) {
            return ! (bool) $this->playwrightPage->evaluate(
                '(s) => { const el = document.querySelector(s); return el ? el.disabled : true; }',
                $fullSelector
            );
        }, $message);
    }

    public function waitUntilDisabled($selector, $seconds = null)
    {
        $fullSelector = $this->resolver->format($selector);
        $message = $this->formatTimeOutMessage('Waited %s seconds for element to be disabled', $selector);

        return $this->waitUsing($seconds, 100, function () use ($fullSelector) {
            return (bool) $this->playwrightPage->evaluate(
                '(s) => { const el = document.querySelector(s); return el ? el.disabled : false; }',
                $fullSelector
            );
        }, $message);
    }

    public function waitForEvent($type, $target = null, $seconds = null)
    {
        $seconds = is_null($seconds) ? static::$waitSeconds : $seconds;

        if ($target === null || $target === 'document') {
            $targetJs = 'document';
        } elseif ($target === 'window') {
            $targetJs = 'window';
        } else {
            $targetJs = 'document.querySelector('.json_encode($this->resolver->format($target)).')';
        }

        $this->playwrightPage->evaluateAsync(
            "(args) => new Promise((resolve) => {
                const el = args[0] === 'document' ? document : (args[0] === 'window' ? window : document.querySelector(args[0]));
                if (!el) { resolve(); return; }
                el.addEventListener(args[1], resolve, { once: true });
                setTimeout(resolve, args[2] * 1000);
            })",
            [$target ?? 'document', $type, $seconds]
        );

        return $this;
    }

    public function assertEnabled($field): static
    {
        $selector = $this->resolveFieldSelector($field);

        Assert::assertFalse(
            (bool) $this->playwrightPage->evaluate('(s) => { const el = document.querySelector(s); return el ? el.disabled : true; }', $selector),
            "Expected element [{$field}] to be enabled, but it wasn't."
        );

        return $this;
    }

    public function assertDisabled($field): static
    {
        $selector = $this->resolveFieldSelector($field);

        Assert::assertTrue(
            (bool) $this->playwrightPage->evaluate('(s) => { const el = document.querySelector(s); return el ? el.disabled : false; }', $selector),
            "Expected element [{$field}] to be disabled, but it wasn't."
        );

        return $this;
    }

    public function assertButtonEnabled($button): static
    {
        $selector = $this->resolver->format(
            $this->isFormFieldName($button) ? "button[name='{$button}'], input[type=submit][name='{$button}']" : $button
        );

        Assert::assertFalse(
            (bool) $this->playwrightPage->evaluate('(s) => { const el = document.querySelector(s); return el ? el.disabled : true; }', $selector),
            "Expected button [{$button}] to be enabled, but it wasn't."
        );

        return $this;
    }

    public function assertButtonDisabled($button): static
    {
        $selector = $this->resolver->format(
            $this->isFormFieldName($button) ? "button[name='{$button}'], input[type=submit][name='{$button}']" : $button
        );

        Assert::assertTrue(
            (bool) $this->playwrightPage->evaluate('(s) => { const el = document.querySelector(s); return el ? el.disabled : false; }', $selector),
            "Expected button [{$button}] to be disabled, but it wasn't."
        );

        return $this;
    }

    public function check($field, $value = null)
    {
        $this->playwrightPage->locator($this->resolveCheckboxSelector($field, $value))->check();

        return $this;
    }

    public function uncheck($field, $value = null)
    {
        $this->playwrightPage->locator($this->resolveCheckboxSelector($field, $value))->uncheck();

        return $this;
    }

    public function radio($field, $value)
    {
        $this->playwrightPage->locator($this->resolveRadioSelector($field, $value))->click();

        return $this;
    }

    public function assertChecked($field, $value = null): static
    {
        $selector = $this->resolveCheckboxSelector($field, $value);

        Assert::assertTrue(
            (bool) $this->playwrightPage->evaluate('(s) => { const el = document.querySelector(s); return el ? el.checked : false; }', $selector),
            "Expected checkbox [{$field}] to be checked, but it wasn't."
        );

        return $this;
    }

    public function assertNotChecked($field, $value = null): static
    {
        $selector = $this->resolveCheckboxSelector($field, $value);

        Assert::assertFalse(
            (bool) $this->playwrightPage->evaluate('(s) => { const el = document.querySelector(s); return el ? el.checked : false; }', $selector),
            "Checkbox [{$field}] was unexpectedly checked."
        );

        return $this;
    }

    public function assertRadioSelected($field, $value): static
    {
        $selector = $this->resolveRadioSelector($field, $value);

        Assert::assertTrue(
            (bool) $this->playwrightPage->evaluate('(s) => { const el = document.querySelector(s); return el ? el.checked : false; }', $selector),
            "Expected radio [{$field}] to be selected, but it wasn't."
        );

        return $this;
    }

    public function assertRadioNotSelected($field, $value = null): static
    {
        $selector = $this->resolveRadioSelector($field, $value);

        Assert::assertFalse(
            (bool) $this->playwrightPage->evaluate('(s) => { const el = document.querySelector(s); return el ? el.checked : false; }', $selector),
            "Radio [{$field}] was unexpectedly selected."
        );

        return $this;
    }

    public function present($selector): bool
    {
        $cssSelector = $this->resolver->format($selector);

        return (bool) $this->playwrightPage->evaluate(
            '(s) => document.querySelectorAll(s).length > 0',
            $cssSelector,
        );
    }

    public function assertCount($selector, $expected): static
    {
        $fullSelector = $this->resolver->format($selector);
        $actual = (int) $this->playwrightPage->evaluate(
            '(s) => document.querySelectorAll(s).length',
            $fullSelector
        );

        Assert::assertEquals(
            $expected,
            $actual,
            "Expected element [{$fullSelector}] exactly {$expected} times."
        );

        return $this;
    }

    public function seeLink($link): bool
    {
        $selector = $this->resolver->format('a') ?: 'a';

        return (bool) $this->playwrightPage->evaluate(
            '(args) => Array.from(document.querySelectorAll(args[0])).some(function (el) {
                var text = el.innerText || el.textContent || "";
                var style = window.getComputedStyle(el);
                return text.includes(args[1]) && style.display !== "none" && style.visibility !== "hidden";
            })',
            [$selector, $link]
        );
    }

    public function assertSelectHasOptions($field, array $values): static
    {
        $available = $this->getSelectOptionValues($field);
        $found = array_values(array_filter($values, fn ($v) => in_array((string) $v, $available)));

        Assert::assertCount(
            count($values),
            $found,
            'Expected options ['.implode(',', $values)."] for selection field [{$field}] to be available."
        );

        return $this;
    }

    public function assertSelectMissingOptions($field, array $values): static
    {
        $available = $this->getSelectOptionValues($field);
        $found = array_values(array_filter($values, fn ($v) => in_array((string) $v, $available)));

        Assert::assertCount(
            0,
            $found,
            'Unexpected options ['.implode(',', $values)."] for selection field [{$field}]."
        );

        return $this;
    }

    public function assertSelected($field, $value): static
    {
        $selector = $this->resolveSelectSelector($field);
        $selected = $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el ? el.value : null; }',
            $selector
        );

        Assert::assertEquals(
            (string) $value,
            (string) $selected,
            "Expected value [{$value}] to be selected for [{$field}], but [{$selected}] was selected.\nFull selector: [{$selector}]."
        );

        return $this;
    }

    public function assertNotSelected($field, $value): static
    {
        $selector = $this->resolveSelectSelector($field);
        $selected = $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el ? el.value : null; }',
            $selector
        );

        Assert::assertNotEquals(
            (string) $value,
            (string) $selected,
            "Unexpected value [{$value}] selected for [{$field}]."
        );

        return $this;
    }

    public function select($field, $value = null)
    {
        $locator = $this->playwrightPage->locator($this->resolveSelectSelector($field));

        if (func_num_args() === 1) {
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
        $locator = $this->playwrightPage->locator($this->resolveSelectSelector($field));

        $locator->selectOption(
            array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (string) $v, $values)
        );

        return $this;
    }

    public function type($field, $value)
    {
        $locator = $this->resolveTypingLocator($field);
        $locator->clear();
        $locator->type((string) $value);

        return $this;
    }

    public function append($field, $value)
    {
        $this->resolveTypingLocator($field)->type((string) $value);

        return $this;
    }

    public function clear($field)
    {
        $this->resolveTypingLocator($field)->clear();

        return $this;
    }

    public function inputValue($field)
    {
        $selector = $this->isFormFieldName($field)
            ? $this->resolver->format("input[name='{$field}'], textarea[name='{$field}']")
            : $this->resolver->format($field);

        return (string) $this->playwrightPage->evaluate(
            '(s) => { const el = document.querySelector(s); return el ? el.value : ""; }',
            $selector
        );
    }

    public function press($button)
    {
        $this->resolveButtonLocator($button)->click();

        return $this;
    }

    public function attach($field, $path)
    {
        $selector = $this->isFormFieldName($field)
            ? $this->resolver->format("input[type=file][name='{$field}']")
            : $this->resolver->format($field);

        $this->playwrightPage->locator($selector)->setInputFiles($path);

        return $this;
    }

    public function click($selector = null)
    {
        if (is_null($selector)) {
            $this->playwrightPage->evaluate('() => document.activeElement?.click()');

            return $this;
        }

        // Track the selector so acceptDialog() can re-trigger the same action.
        $this->lastClickedSelector = $selector;

        // Clear any previously captured dialog so waitForDialog() detects a fresh one.
        $this->playwrightPage->evaluate('() => { window.__playwrightDuskDialog = null; }');

        $locator = $this->selectorToLocator($selector);
        $locator->click();

        return $this;
    }

    public function waitForDialog($seconds = null)
    {
        $message = $this->formatTimeOutMessage('Waited %s seconds for dialog', '');

        return $this->waitUsing($seconds, 100, function () {
            return (bool) $this->playwrightPage->evaluate('() => window.__playwrightDuskDialog !== null');
        }, $message);
    }

    public function assertDialogOpened($message)
    {
        $actual = str_replace("\r\n", "\n", (string) $this->playwrightPage->evaluate('() => window.__playwrightDuskDialog ? window.__playwrightDuskDialog.message : ""'));

        Assert::assertEquals(
            $message,
            $actual,
            "Expected dialog message [{$message}] does not equal actual message [{$actual}]."
        );

        return $this;
    }

    public function dismissDialog()
    {
        // The dialog JS override already returned false (dismiss) when confirm() was called.
        // Just clear the captured state so subsequent waitForDialog() calls work correctly.
        $this->playwrightPage->evaluate('() => { window.__playwrightDuskDialog = null; }');

        return $this;
    }

    public function acceptDialog()
    {
        // Set the next dialog result to true (accept), clear the current dialog state,
        // then re-click the element that triggered the dialog so the action runs with
        // the accepted result this time.
        $this->playwrightPage->evaluate('() => { window.__playwrightDuskNextDialogResult = true; window.__playwrightDuskDialog = null; }');

        if ($this->lastClickedSelector !== null) {
            $this->selectorToLocator($this->lastClickedSelector)->click();
        }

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

    public function withinFrame($selector, Closure $callback)
    {
        $frameSelector = $this->resolver->format($selector);
        $frameLocator = $this->playwrightPage->locator("iframe{$frameSelector}");

        $scoped = new static(
            $this->driver,
            new ElementResolver($this->driver, $frameSelector.' >>')
        );

        $callback($scoped);

        return $this;
    }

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

    public function quit()
    {
        $this->driver->quit();
    }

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

    private function resolveSelectSelector(string $field): string
    {
        if (! $this->isFormFieldName($field)) {
            return $this->resolver->format($field);
        }

        return $this->resolver->format("select[name='{$field}']");
    }

    private function resolveFieldSelector(string $field): string
    {
        if (! $this->isFormFieldName($field)) {
            return $this->resolver->format($field);
        }

        return $this->resolver->format(
            "input[name='{$field}'], textarea[name='{$field}'], select[name='{$field}'], button[name='{$field}']"
        );
    }

    private function resolveTypingLocator(string $field): Locator
    {
        if (! $this->isFormFieldName($field)) {
            return $this->playwrightPage->locator($this->resolver->format($field));
        }

        return $this->playwrightPage->locator(
            $this->resolver->format("input[name='{$field}'], textarea[name='{$field}']")
        );
    }

    private function resolveButtonLocator(string $button): Locator
    {
        if (! $this->isFormFieldName($button)) {
            return $this->playwrightPage->locator($this->resolver->format($button));
        }

        return $this->playwrightPage->locator($this->resolver->format(implode(', ', [
            "button:has-text('{$button}')",
            "input[type=submit][value='{$button}']",
            "input[type=button][value='{$button}']",
            "button[name='{$button}']",
        ])));
    }

    private function resolveRadioSelector(string $field, mixed $value): string
    {
        if (! $this->isFormFieldName($field)) {
            return $this->resolver->format($field);
        }

        $selector = "input[type=radio][name='{$field}']";
        if ($value !== null) {
            $selector .= "[value='{$value}']";
        }

        return $this->resolver->format($selector);
    }

    private function resolveCheckboxSelector(string $field, mixed $value): string
    {
        if (! $this->isFormFieldName($field)) {
            return $this->resolver->format($field);
        }

        $selector = "input[type=checkbox][name='{$field}']";
        if ($value !== null) {
            $selector .= "[value='{$value}']";
        }

        return $this->resolver->format($selector);
    }

    private function getSelectOptionValues(string $field): array
    {
        $selector = $this->resolveSelectSelector($field);

        $values = $this->playwrightPage->evaluate(
            '(selector) => {
                const el = document.querySelector(selector);
                return el ? Array.from(el.options).map(o => o.value) : [];
            }',
            $selector,
        );

        return is_array($values) ? array_map('strval', $values) : [];
    }

    /**
     * Convert a Dusk selector string to a Playwright Locator,
     * respecting the resolver's current prefix and element shortcuts.
     */
    private function selectorToLocator(string $selector): Locator
    {
        $formatted = $this->resolver->format($selector);

        return $this->playwrightPage->locator($formatted);
    }

    /**
     * Return true if $field looks like an HTML form field name (including array notation),
     * rather than a CSS selector.
     *
     * This prevents bracket characters in array-notation field names from being
     * misidentified as CSS attribute selectors.
     */
    private function isFormFieldName(string $field): bool
    {
        return (bool) preg_match('/^[\w][\w\-]*(\[[\w\-]*\])*$/', $field);
    }
}
