<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk\Playwright\Servers;

use Jackbayliss\LaravelPlaywrightDusk\Exceptions\PlaywrightNotInstalledException;
use Jackbayliss\LaravelPlaywrightDusk\Exceptions\PlaywrightOutdatedException;
use RuntimeException;
use Symfony\Component\Process\Process;

class PlaywrightNpmServer
{
    private const string MINIMUM_VERSION = '1.49.0';

    private ?Process $process = null;

    private function __construct(
        private readonly string $baseDirectory,
        private readonly string $host,
        private readonly int $port,
    ) {}

    public static function create(string $baseDirectory, string $host, int $port): self
    {
        return new self($baseDirectory, $host, $port);
    }

    public function start(): void
    {
        if ($this->isRunning()) {
            return;
        }

        $this->process = new Process(
            [
                $this->playwrightBinary(),
                'run-server',
                '--host', $this->host,
                '--port', (string) $this->port,
                '--mode', 'launchServer',
            ],
            $this->baseDirectory,
        );
        $this->process->setTimeout(0);
        $this->process->start();

        $this->process->waitUntil(
            fn (string $type, string $output): bool => str_contains($output, 'Listening on')
        );

        if (! $this->isRunning()) {
            $this->ensurePlaywrightIsInstalled();
            throw new PlaywrightNotInstalledException();
        }

        AlreadyStartedPlaywrightServer::persist($this->host, $this->port);
    }

    public function stop(): void
    {
        if ($this->process instanceof Process && $this->isRunning()) {
            $this->process->stop(
                timeout: 0.1,
                signal: PHP_OS_FAMILY === 'Windows' ? null : SIGTERM,
            );
        }

        $this->process = null;

        AlreadyStartedPlaywrightServer::markAsStopped();
    }

    public function url(): string
    {
        if (! $this->isRunning()) {
            throw new RuntimeException(
                "The Playwright server on {$this->host}:{$this->port} is not running."
            );
        }

        return sprintf('%s:%d', $this->host, $this->port);
    }

    public function isRunning(): bool
    {
        return $this->process instanceof Process && $this->process->isRunning();
    }

    private function playwrightBinary(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return $this->baseDirectory.DIRECTORY_SEPARATOR.'node_modules'.DIRECTORY_SEPARATOR.'.bin'.DIRECTORY_SEPARATOR.'playwright.cmd';
        }

        return './node_modules/.bin/playwright';
    }

    private function ensurePlaywrightIsInstalled(): void
    {
        $check = new Process(
            [$this->playwrightBinary(), 'run-server', '--version'],
            $this->baseDirectory,
        );

        $check->run();

        if (! $check->isSuccessful()) {
            throw new PlaywrightNotInstalledException();
        }

        if (preg_match('/Version\s+(\d+\.\d+\.\d+)/', $check->getOutput(), $matches)) {
            if (version_compare($matches[1], self::MINIMUM_VERSION, '<')) {
                throw new PlaywrightOutdatedException();
            }
        }
    }
}
