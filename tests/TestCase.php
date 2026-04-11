<?php

declare(strict_types=1);

namespace Tests;

use Jackbayliss\LaravelPlaywrightDusk\TestCase as PlaywrightTestCase;

abstract class TestCase extends PlaywrightTestCase
{
    /**
     * Boot the workbench Laravel application for the tests.
     */
    public function createApplication()
    {
        return require __DIR__.'/../workbench/bootstrap/app.php';
    }
}
