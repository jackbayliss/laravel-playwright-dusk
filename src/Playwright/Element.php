<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright;

use JackBayliss\LaravelPlaywrightDusk\Playwright\Concerns\InteractsWithPlaywright;

class Element
{
    use InteractsWithPlaywright;

    public function __construct(private readonly string $guid) {}

    public function textContent(): ?string
    {
        return $this->processNullableStringResponse($this->sendMessage('textContent'));
    }

    public function innerText(): string
    {
        return $this->processStringResponse($this->sendMessage('innerText'));
    }

    /** @return array{x: float, y: float, width: float, height: float}|null */
    public function boundingBox(): ?array
    {
        $result = $this->processResultResponse($this->sendMessage('boundingBox'));

        if (! is_array($result) || ! isset($result['x'], $result['y'], $result['width'], $result['height'])) {
            return null;
        }

        return [
            'x' => (float) $result['x'],
            'y' => (float) $result['y'],
            'width' => (float) $result['width'],
            'height' => (float) $result['height'],
        ];
    }

    public function screenshot(?array $options = null): string
    {
        return $this->processBinaryResponse($this->sendMessage('screenshot', $options ?? []));
    }

    public function scrollIntoViewIfNeeded(?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('scrollIntoViewIfNeeded', $options ?? []));
    }

    public function waitForElementState(string $state, ?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('waitForElementState', array_merge(['state' => $state], $options ?? [])));
    }

    public function selectText(?array $options = null): void
    {
        $this->processVoidResponse($this->sendMessage('selectText', $options ?? []));
    }

    public function contentFrame(): ?object
    {
        $frameGuid = $this->processFrameCreationResponse($this->sendMessage('contentFrame'));

        return $frameGuid !== null ? (object) ['guid' => $frameGuid] : null;
    }

    public function ownerFrame(): ?object
    {
        $frameGuid = $this->processFrameCreationResponse($this->sendMessage('ownerFrame'));

        return $frameGuid !== null ? (object) ['guid' => $frameGuid] : null;
    }
}
