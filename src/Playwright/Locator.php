<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright;

use Generator;
use JackBayliss\LaravelPlaywrightDusk\Playwright\Support\JavaScriptSerializer;
use RuntimeException;

class Locator
{
    /**
     * Defines isReadyForPointer(el): whether the element can be clicked right now, i.e. it's enabled, has a size,
     * isn't moving, and is what's on top at its centre within the viewport.
     *
     * Playwright otherwise waits two animation frames (about 32ms) on every action to check an element is stable,
     * which WebDriver doesn't, so clicking ready elements directly keeps Playwright's waiting for those that aren't.
     */
    private const READY_FOR_POINTER_JS = <<<'JS'
        function isReadyForPointer(el) {
            if (el.matches(':disabled')) {
                return false;
            }

            const rect = el.getBoundingClientRect();
            const x = rect.left + rect.width / 2;
            const y = rect.top + rect.height / 2;

            // Wholly in view, so the click can't scroll anything after this check.
            if (rect.width === 0 || rect.height === 0 || rect.left < 0 || rect.top < 0 || rect.right > innerWidth || rect.bottom > innerHeight) {
                return false;
            }

            const moving = document.getAnimations().some(animation => {
                const target = animation.effect?.target;

                return animation.playState === 'running' && target instanceof Element && (target === el || target.contains(el));
            });

            if (moving) {
                return false;
            }

            const hit = document.elementFromPoint(x, y);

            return hit !== null && (hit === el || el.contains(hit));
        }
        JS;

    public function __construct(
        private readonly string $frameGuid,
        private readonly string $selector,
        private readonly bool $strictMode = false,
    ) {}

    public function selector(): string
    {
        return $this->selector;
    }

    public function getFrameGuid(): string
    {
        return $this->frameGuid;
    }

    public function isVisible(): bool
    {
        $response = $this->sendMessage('isVisible');

        return $this->processBooleanResponse($response);
    }

    public function isChecked(): bool
    {
        $response = $this->sendMessage('isChecked');

        return $this->processBooleanResponse($response);
    }

    public function isEnabled(): bool
    {
        $response = $this->sendMessage('isEnabled');

        return $this->processBooleanResponse($response);
    }

    public function isDisabled(): bool
    {
        $response = $this->sendMessage('isDisabled');

        return $this->processBooleanResponse($response);
    }

    public function isHidden(): bool
    {
        $response = $this->sendMessage('isHidden');

        return $this->processBooleanResponse($response);
    }

    public function isEditable(): bool
    {
        try {
            $response = $this->sendMessage('isEditable');

            return $this->processBooleanResponse($response);
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), 'not an <input>, <textarea>, <select> or [contenteditable]')) {
                return false;
            }

            throw $e;
        }
    }

    public function check(): void
    {
        $this->processVoidResponse($this->sendMessage('check'));
    }

    public function uncheck(): void
    {
        $this->processVoidResponse($this->sendMessage('uncheck'));
    }

    /** @param  array<string, mixed>|null  $options */
    public function click(?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('click', $options ?? []));
    }

    /** @param  array<string, mixed>|null  $options */
    public function dblclick(?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('dblclick', $options ?? []));
    }

    /** @param  array<string, mixed>|null  $options */
    public function fill(string $value, ?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('fill', array_merge(['value' => $value], $options ?? [])));
    }

    /** @param  array<string, mixed>|null  $options */
    public function type(string $text, ?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('type', array_merge(['text' => $text], $options ?? [])));
    }

    /**
     * Click the element, except that clicking an <option> selects it as WebDriver does,
     * since Playwright would wait for the option to become visible.
     */
    public function clickLikeWebDriver(): void
    {
        $state = $this->evaluateAll('(els) => {
            const el = els[0];
            if (! el) return "wait";

            const select = el.tagName === "OPTION" ? el.closest("select") : null;
            if (select) {
                if (select.multiple || ! el.selected) {
                    el.selected = select.multiple ? ! el.selected : true;
                    select.dispatchEvent(new Event("input", { bubbles: true }));
                    select.dispatchEvent(new Event("change", { bubbles: true }));
                }
                return "selected";
            }

            '.self::READY_FOR_POINTER_JS.'

            return isReadyForPointer(el) ? "ready" : "wait";
        }');

        match ($state) {
            'selected' => null,
            'ready' => $this->click(['force' => true]),
            default => $this->click(),
        };
    }

    /**
     * Focus the element with the caret after its text, as WebDriver does before typing.
     *
     * Playwright's own typing moves the caret to the start when it has to focus the element.
     */
    public function focusAtEnd(): void
    {
        $this->evaluateAll('(els) => {
            const el = els[0];
            if (! el || document.activeElement === el) return;
            el.focus();
            try { el.setSelectionRange(el.value.length, el.value.length); } catch {}
        }');
    }

    public function clear(): void
    {
        $this->processVoidResponse($this->sendMessage('fill', ['value' => '']));
    }

    public function focus(): void
    {
        $this->processVoidResponse($this->sendMessage('focus'));
    }

    /** @param  array<string, mixed>|null  $options */
    public function hover(?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('hover', $options ?? []));
    }

    /** @param  array<string, mixed>|null  $options */
    public function press(string $key, ?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('press', array_merge(['key' => $key], $options ?? [])));
    }

    /** @param  array<int, string|int>|string|int  $value */
    public function selectOption(array|string|int $value): void
    {
        $this->processVoidResponse($this->sendMessage('selectOption', [
            'options' => array_map(
                fn (string|int $e): array => ['value' => (string) $e],
                is_array($value) ? $value : [$value]
            ),
        ]));
    }

    public function textContent(): ?string
    {
        return $this->processNullableStringResponse($this->sendMessage('textContent'));
    }

    public function innerText(): string
    {
        return $this->processStringResponse($this->sendMessage('innerText'));
    }

    public function innerHTML(): string
    {
        return $this->processStringResponse($this->sendMessage('innerHTML'));
    }

    /** @param  array<string, mixed>|null  $options */
    public function inputValue(?array $options = null): string
    {
        return $this->processStringResponse($this->sendMessage('inputValue', $options ?? []));
    }

    public function getAttribute(string $name): ?string
    {
        return $this->processNullableStringResponse($this->sendMessage('getAttribute', ['name' => $name]));
    }

    /** @param  array<string, mixed>|null  $options */
    public function waitFor(?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('waitForSelector', $options ?? []));
    }

    /**
     * Send the file contents rather than its path, so it also works when the Playwright server is remote.
     */
    public function setInputFiles(string $path): void
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Could not read file [{$path}].");
        }

        $this->processVoidResponse($this->sendMessage('setInputFiles', ['payloads' => [[
            'name' => basename($path),
            'mimeType' => mime_content_type($path) ?: 'application/octet-stream',
            'buffer' => base64_encode($contents),
        ]]]));
    }

    public function first(): self
    {
        return $this->locator('nth=0');
    }

    public function last(): self
    {
        return $this->locator('nth=-1');
    }

    public function nth(int $index): self
    {
        return $this->locator("nth={$index}");
    }

    public function locator(string $selector): self
    {
        return new self($this->frameGuid, $this->selector.' >> '.$selector);
    }

    public function count(): int
    {
        $count = 0;

        foreach (Client::instance()->execute($this->frameGuid, 'queryCount', ['selector' => $this->selector]) as $message) {
            if (isset($message['result']['value'])) {
                $count = (int) $message['result']['value'];
            }
        }

        return $count;
    }

    /**
     * Evaluate a JS function against every matching element in a single round trip.
     */
    public function evaluateAll(string $expression, mixed $arg = null): mixed
    {
        return $this->processResultResponse(Client::instance()->execute($this->frameGuid, 'evalOnSelectorAll', [
            'selector' => $this->selector,
            'expression' => $expression,
            'isFunction' => true,
            'arg' => JavaScriptSerializer::serializeArgument($arg),
        ]));
    }

    /** @return self[] */
    public function all(): array
    {
        $locators = [];
        $count = $this->count();

        for ($i = 0; $i < $count; $i++) {
            $locators[] = $this->nth($i);
        }

        return $locators;
    }

    public function elementHandle(): ?Element
    {
        return $this->processElementCreationResponse($this->sendMessage('querySelector'));
    }

    /** @param  array<string, mixed>|null  $options */
    public function dragTo(self $target, ?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('dragAndDrop', array_merge([
            'source' => $this->selector,
            'target' => $target->selector,
        ], $options ?? [])));
    }

    public function scrollIntoViewIfNeeded(?array $options = null): void
    {
        $element = $this->elementHandle();
        if ($element instanceof Element) {
            $element->scrollIntoViewIfNeeded($options);
        }
    }

    public function screenshot(?array $options = null): string
    {
        $element = $this->elementHandle();
        if (! $element instanceof Element) {
            throw new RuntimeException('Element not found for screenshot');
        }

        return $element->screenshot($options);
    }

    private function sendMessage(string $method, array $params = []): Generator
    {
        $defaults = ['selector' => $this->selector];
        if (! isset($params['strict'])) {
            $defaults['strict'] = $this->strictMode;
        }

        return Client::instance()->execute($this->frameGuid, $method, array_merge($defaults, $params));
    }

    private function processResultResponse(Generator $response): mixed
    {
        $result = null;

        foreach ($response as $message) {
            if (isset($message['result']['value'])) {
                $result = JavaScriptSerializer::parseValue($message['result']['value']);
            }
        }

        return $result;
    }

    private function processStringResponse(Generator $response): string
    {
        $result = $this->processResultResponse($response);

        return is_string($result) || is_numeric($result) ? (string) $result : '';
    }

    private function processNullableStringResponse(Generator $response): ?string
    {
        $result = $this->processResultResponse($response);

        if ($result === null) {
            return null;
        }

        return is_string($result) || is_numeric($result) ? (string) $result : null;
    }

    private function processBooleanResponse(Generator $response): bool
    {
        $result = $this->processResultResponse($response);

        return is_bool($result) && $result;
    }

    private function processVoidResponse(Generator $response): void
    {
        iterator_to_array($response);
    }

    private function processElementCreationResponse(Generator $response): ?Element
    {
        $element = null;

        foreach ($response as $message) {
            if (
                isset($message['method'], $message['params']['type'], $message['params']['guid'])
                && $message['method'] === '__create__'
                && $message['params']['type'] === 'ElementHandle'
            ) {
                $element = new Element($message['params']['guid']);
            }
        }

        return $element;
    }

    private function processBinaryResponse(Generator $response): string
    {
        foreach ($response as $message) {
            if (isset($message['result']['binary'])) {
                return $message['result']['binary'];
            }
        }

        return '';
    }
}
