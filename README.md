# Laravel Playwright Dusk

A [Playwright](https://playwright.dev/) driver for [Laravel Dusk](https://laravel.com/docs/dusk). Same API, powered by Playwright.

Write your Dusk tests exactly as you always have. This package swaps the browser driver under the hood, replacing ChromeDriver with Playwright's Chromium.

## Requirements

- PHP 8.2+
- Node.js 18+
- Laravel 11+ / Dusk 8+

## Installation

Install via Composer:

```bash
composer require jackbayliss/laravel-playwright-dusk
```

Then install the Node dependencies and Playwright's Chromium browser:

```bash
composer run setup
```

This runs `npm install` and `npx playwright install chromium`.

## Usage

Extend `Jackbayliss\LaravelPlaywrightDusk\TestCase` instead of `Laravel\Dusk\TestCase` in your test suite's base class:

```php
use Jackbayliss\LaravelPlaywrightDusk\TestCase as PlaywrightTestCase;

abstract class TestCase extends PlaywrightTestCase
{
    public function createApplication()
    {
        return require __DIR__.'/../bootstrap/app.php';
    }
}
```

Your individual tests are unchanged. `browse()`, `visit()`, `assertSee()`, `type()`, `click()`, and all other Dusk assertions work exactly as before:

```php
class ExampleTest extends TestCase
{
    public function test_it_can_visit_a_page(): void
    {
        $this->browse(function ($browser) {
            $browser->visit('/')
                    ->assertSee('Welcome');
        });
    }
}
```

## Running the Tests

Before running the tests, make sure your application's dev server is running on the URL configured in `APP_URL` (default: `http://localhost:8000`):

```bash
php artisan serve
```

Then run PHPUnit:

```bash
composer test
# or
vendor/bin/phpunit
```

### Headed mode

To watch the browser while tests run, set the `DUSK_HEADLESS_DISABLED` environment variable:

```bash
DUSK_HEADLESS_DISABLED=1 vendor/bin/phpunit
```

## How it works

The package starts a Playwright server (`playwright run-server`) over a local WebSocket before the test class begins, connects a PHP WebSocket client to it, and maps every Dusk driver call (`click`, `type`, `executeScript`, etc.) to the equivalent Playwright protocol message. A fresh browser context and page are created for each `browse()` callback, giving the same isolation semantics as Dusk.

## Contributing

Pull requests are welcome. Make sure the test suite passes before opening a PR:

```bash
# Install dependencies
composer install
composer run setup

# Start the workbench dev server
php -S 127.0.0.1:8000 -t workbench/public workbench/public/index.php &

# Run tests
composer test
```

## License

MIT
