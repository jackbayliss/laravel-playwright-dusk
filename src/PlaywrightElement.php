<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Facebook\WebDriver\WebDriverPoint;
use Jackbayliss\LaravelPlaywrightDusk\Playwright\Locator;
use Jackbayliss\LaravelPlaywrightDusk\Playwright\Page;

/**
 * A WebElement adapter that proxies to a Playwright Locator.
 *
 * Dusk's traits call methods on the element returned by the resolver
 * (getText, getAttribute, isDisplayed, isEnabled, click, clear, sendKeys, etc.).
 * This class implements that surface area against Playwright's protocol.
 */
class PlaywrightElement
{
    public function __construct(
        private readonly Locator $locator,
        private readonly Page $page,
    ) {}

    public function getLocator(): Locator
    {
        return $this->locator;
    }

    // -------------------------------------------------------------------------
    // Reading
    // -------------------------------------------------------------------------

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

    // -------------------------------------------------------------------------
    // State
    // -------------------------------------------------------------------------

    public function isDisplayed(): bool
    {
        return $this->locator->isVisible();
    }

    public function isEnabled(): bool
    {
        return $this->locator->isEnabled();
    }

    /** For checkboxes and radio buttons. */
    public function isSelected(): bool
    {
        return $this->locator->isChecked();
    }

    // -------------------------------------------------------------------------
    // Actions
    // -------------------------------------------------------------------------

    public function click(): void
    {
        $this->locator->click();
    }

    public function clear(): static
    {
        $this->locator->clear();

        return $this;
    }

    /**
     * Send keys to this element.
     *
     * Supports:
     * - string: filled directly via Playwright's type (character-by-character append)
     * - array: each entry is typed or pressed (handles WebDriverKeys constants)
     */
    public function sendKeys(mixed $value): void
    {
        if (is_array($value)) {
            foreach ($value as $key) {
                $key = (string) $key;
                $mapped = self::mapWebDriverKey($key);

                if ($mapped !== $key) {
                    // Special key — use press()
                    $this->locator->press($mapped);
                } else {
                    // Printable text — type character by character
                    $this->locator->type($key);
                }
            }
        } else {
            $this->locator->type((string) $value);
        }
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

    // -------------------------------------------------------------------------
    // Child element queries (used by Dusk's select(), multiSelect(), etc.)
    // -------------------------------------------------------------------------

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
        return new self($this->locator->locator($by->getValue()), $this->page);
    }

    // -------------------------------------------------------------------------
    // Internals
    // -------------------------------------------------------------------------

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

    /**
     * Map a WebDriverKeys Unicode constant to a Playwright key name.
     *
     * WebDriverKeys constants are Unicode PUA characters (e.g. "\xE007" for Enter).
     * Returns the original string if no mapping is found (i.e. it is regular text).
     */
    private static function mapWebDriverKey(string $key): string
    {
        return match ($key) {
            "\xE006", "\xE007" => 'Enter',
            "\xE004" => 'Tab',
            "\xE003" => 'Backspace',
            "\xE017" => 'Delete',
            "\xE00C" => 'Escape',
            "\xE013" => 'ArrowUp',
            "\xE015" => 'ArrowDown',
            "\xE012" => 'ArrowLeft',
            "\xE014" => 'ArrowRight',
            "\xE009" => 'Control',
            "\xE00A" => 'Alt',
            "\xE008" => 'Shift',
            "\xE03D", "\xE032" => 'Meta',
            "\xE011" => 'Home',
            "\xE010" => 'End',
            "\xE00E" => 'PageUp',
            "\xE00F" => 'PageDown',
            "\xE016" => 'Insert',
            "\xE031" => 'F1',
            "\xE032" => 'F2',
            "\xE033" => 'F3',
            "\xE034" => 'F4',
            "\xE035" => 'F5',
            "\xE036" => 'F6',
            "\xE037" => 'F7',
            "\xE038" => 'F8',
            "\xE039" => 'F9',
            "\xE03A" => 'F10',
            "\xE03B" => 'F11',
            "\xE03C" => 'F12',
            default => $key,
        };
    }
}
