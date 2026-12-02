<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk;

use Facebook\WebDriver\Exception\NoSuchElementException;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverKeys;
use Facebook\WebDriver\WebDriverPoint;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Locator;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Page;
use JackBayliss\LaravelPlaywrightDusk\Support\Visibility;

/**
 * A WebElement adapter that proxies to a Playwright Locator.
 *
 * Dusk's traits call methods on the element returned by the resolver
 * (getText, getAttribute, isDisplayed, isEnabled, click, clear, sendKeys, etc.).
 * This class implements that surface area against Playwright's protocol.
 */
class PlaywrightElement
{
    /** Playwright's names for WebDriverKeys characters. */
    private const KEYS = [
        WebDriverKeys::NULL => 'NULL',
        WebDriverKeys::CANCEL => 'Cancel',
        WebDriverKeys::HELP => 'Help',
        WebDriverKeys::BACKSPACE => 'Backspace',
        WebDriverKeys::TAB => 'Tab',
        WebDriverKeys::CLEAR => 'Clear',
        WebDriverKeys::RETURN_KEY => 'Enter',
        WebDriverKeys::ENTER => 'Enter',
        WebDriverKeys::SHIFT => 'Shift',
        WebDriverKeys::CONTROL => 'Control',
        WebDriverKeys::ALT => 'Alt',
        WebDriverKeys::PAUSE => 'Pause',
        WebDriverKeys::ESCAPE => 'Escape',
        WebDriverKeys::SPACE => 'Space',
        WebDriverKeys::PAGE_UP => 'PageUp',
        WebDriverKeys::PAGE_DOWN => 'PageDown',
        WebDriverKeys::END => 'End',
        WebDriverKeys::HOME => 'Home',
        WebDriverKeys::ARROW_LEFT => 'ArrowLeft',
        WebDriverKeys::ARROW_UP => 'ArrowUp',
        WebDriverKeys::ARROW_RIGHT => 'ArrowRight',
        WebDriverKeys::ARROW_DOWN => 'ArrowDown',
        WebDriverKeys::INSERT => 'Insert',
        WebDriverKeys::DELETE => 'Delete',
        WebDriverKeys::SEMICOLON => ';',
        WebDriverKeys::EQUALS => '=',
        WebDriverKeys::NUMPAD0 => 'Numpad0',
        WebDriverKeys::NUMPAD1 => 'Numpad1',
        WebDriverKeys::NUMPAD2 => 'Numpad2',
        WebDriverKeys::NUMPAD3 => 'Numpad3',
        WebDriverKeys::NUMPAD4 => 'Numpad4',
        WebDriverKeys::NUMPAD5 => 'Numpad5',
        WebDriverKeys::NUMPAD6 => 'Numpad6',
        WebDriverKeys::NUMPAD7 => 'Numpad7',
        WebDriverKeys::NUMPAD8 => 'Numpad8',
        WebDriverKeys::NUMPAD9 => 'Numpad9',
        WebDriverKeys::MULTIPLY => 'NumpadMultiply',
        WebDriverKeys::ADD => 'NumpadAdd',
        WebDriverKeys::SEPARATOR => 'NumpadDecimal',
        WebDriverKeys::SUBTRACT => 'NumpadSubtract',
        WebDriverKeys::DECIMAL => 'NumpadDecimal',
        WebDriverKeys::DIVIDE => 'NumpadDivide',
        WebDriverKeys::F1 => 'F1',
        WebDriverKeys::F2 => 'F2',
        WebDriverKeys::F3 => 'F3',
        WebDriverKeys::F4 => 'F4',
        WebDriverKeys::F5 => 'F5',
        WebDriverKeys::F6 => 'F6',
        WebDriverKeys::F7 => 'F7',
        WebDriverKeys::F8 => 'F8',
        WebDriverKeys::F9 => 'F9',
        WebDriverKeys::F10 => 'F10',
        WebDriverKeys::F11 => 'F11',
        WebDriverKeys::F12 => 'F12',
        WebDriverKeys::META => 'Meta',
        WebDriverKeys::RIGHT_SHIFT => 'Shift',
        WebDriverKeys::RIGHT_CONTROL => 'Control',
        WebDriverKeys::RIGHT_ALT => 'Alt',
        WebDriverKeys::RIGHT_META => 'Meta',
    ];

    private const MODIFIERS = ['Shift', 'Control', 'Alt', 'Meta'];

    public function __construct(
        private readonly Locator $locator,
        private readonly Page $page,
    ) {}

    public function getLocator(): Locator
    {
        return $this->locator;
    }

    public function getText(): string
    {
        return $this->locator->innerText();
    }

    public function getAttribute(string $name): ?string
    {
        // Special case: 'value' on inputs should use inputValue for accuracy
        if ($name === 'value') {
            try {
                return $this->locator->inputValue();
            } catch (\Throwable) {
                return $this->locator->getAttribute($name);
            }
        }

        return $this->locator->getAttribute($name);
    }

    public function getTagName(): string
    {
        $tag = $this->page->evaluate(
            "(selector) => { const el = document.querySelector(selector); return el ? el.tagName.toLowerCase() : ''; }",
            $this->locator->selector()
        );

        return is_string($tag) ? $tag : '';
    }

    public function getSize(): WebDriverDimension
    {
        $box = $this->elementBoundingBox();

        return new WebDriverDimension(
            (int) ($box['width'] ?? 0),
            (int) ($box['height'] ?? 0),
        );
    }

    public function getLocation(): WebDriverPoint
    {
        $box = $this->elementBoundingBox();

        return new WebDriverPoint(
            (int) ($box['x'] ?? 0),
            (int) ($box['y'] ?? 0),
        );
    }

    /** @return array{x: float, y: float, width: float, height: float} */
    public function getCoordinates(): array
    {
        return $this->elementBoundingBox();
    }

    public function isDisplayed(): bool
    {
        return (bool) $this->locator->evaluateAll('(els) => { '.Visibility::IS_DISPLAYED.' return els.length > 0 && isDisplayed(els[0]); }');
    }

    public function isEnabled(): bool
    {
        return $this->locator->isEnabled();
    }

    public function isSelected(): bool
    {
        return $this->locator->isChecked();
    }

    public function click(): void
    {
        $this->locator->clickLikeWebDriver();
    }

    public function clear(): static
    {
        $this->locator->clear();

        return $this;
    }

    /**
     * Send keys to this element like WebDriver: text is typed at the end, WebDriverKeys characters are pressed,
     * and modifiers stay held until a NULL key or the end, so chords such as ['{shift}', 'a'] work.
     */
    public function sendKeys(mixed $value): void
    {
        $this->locator->focusAtEnd();

        $text = '';
        $heldModifiers = [];

        // Flattening as php-webdriver does turns chords into the modifier, the keys, then a NULL key.
        foreach (mb_str_split(WebDriverKeys::encode($value, true)) as $character) {
            $key = self::KEYS[$character] ?? null;

            if ($key === null && $heldModifiers === []) {
                $text .= $character;

                continue;
            }

            if ($text !== '') {
                $this->page->keyboardType($text);
                $text = '';
            }

            if ($character === WebDriverKeys::NULL) {
                $this->releaseModifiers($heldModifiers);
            } elseif (in_array($key, self::MODIFIERS, true)) {
                $this->page->keyboardDown($key);
                $heldModifiers[] = $key;
            } elseif ($key !== null) {
                $this->page->keyboardPress($key);
            } else {
                // Pressed individually so held modifiers apply, e.g. Control+a, but Playwright doesn't capitalise for a held Shift.
                $this->page->keyboardPress(in_array('Shift', $heldModifiers, true) ? mb_strtoupper($character) : $character);
            }
        }

        if ($text !== '') {
            $this->page->keyboardType($text);
        }

        $this->releaseModifiers($heldModifiers);
    }

    /** @param  list<string>  $heldModifiers */
    private function releaseModifiers(array &$heldModifiers): void
    {
        foreach (array_reverse($heldModifiers) as $modifier) {
            $this->page->keyboardUp($modifier);
        }

        $heldModifiers = [];
    }

    public function takeElementScreenshot(string $filePath): void
    {
        $binary = $this->locator->screenshot();
        $dir = dirname($filePath);
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($filePath, base64_decode($binary));
    }

    /** @return self[] */
    public function findElements(WebDriverBy $by): array
    {
        $childLocator = $this->locator->locator($by->getValue());
        $count = $childLocator->count();

        $elements = [];
        for ($i = 0; $i < $count; $i++) {
            $elements[] = new self($childLocator->nth($i), $this->page);
        }

        return $elements;
    }

    public function findElement(WebDriverBy $by): self
    {
        $locator = $this->locator->locator($by->getValue());

        if ($locator->count() === 0) {
            throw new NoSuchElementException('Unable to locate element: '.$by->getValue());
        }

        return new self($locator->first(), $this->page);
    }

    /** @return array{x: float, y: float, width: float, height: float} */
    private function elementBoundingBox(): array
    {
        $element = $this->locator->elementHandle();

        if ($element !== null) {
            $box = $element->boundingBox();
            if ($box !== null) {
                return $box;
            }
        }

        return ['x' => 0.0, 'y' => 0.0, 'width' => 0.0, 'height' => 0.0];
    }
}
