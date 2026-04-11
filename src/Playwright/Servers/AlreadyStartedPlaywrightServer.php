<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Playwright\Servers;

use JsonException;
use RuntimeException;

class AlreadyStartedPlaywrightServer
{
    public function __construct(
        public readonly string $host,
        public readonly int $port,
    ) {}

    /** @throws JsonException */
    public static function fromPersisted(): self
    {
        $path = self::path();
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('Could not read Playwright server data from file.');
        }

        /** @var array{host: string, port: int} $data */
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

        return new self($data['host'], (int) $data['port']);
    }

    /** @throws JsonException */
    public static function persist(string $host, int $port): void
    {
        $path = self::path();

        if (! file_exists(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, json_encode(['host' => $host, 'port' => $port], JSON_THROW_ON_ERROR));
    }

    public static function markAsStopped(): void
    {
        @unlink(self::path());
    }

    public static function isPersisted(): bool
    {
        return file_exists(self::path());
    }

    public function url(): string
    {
        return sprintf('%s:%d', $this->host, $this->port);
    }

    private static function path(): string
    {
        return sys_get_temp_dir().'/playwright-dusk-server.json';
    }
}
