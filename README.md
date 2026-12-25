# Sentinel PHP SDK

Send exceptions from PHP, Laravel, and Symfony applications to Sentinel. The SDK captures stack frames, chained exceptions, and the breadcrumbs you add before an error occurs.

Requires PHP 8.3 or later in the 8.x series, with the cURL and mbstring extensions.

## Installation

```sh
composer require esanweb/sentinel-php
```

## Configuration

Create a **server API key** for your project in Sentinel. Set these environment variables in the application you want to monitor.

```dotenv
SENTINEL_URL=https://sentinel.example.org
SENTINEL_API_KEY=snt_live_REPLACE_ME
```

Use the base URL of your Sentinel instance. The SDK appends the event endpoint. Keep the key out of source control and browser code. Reporting stays off if either setting is missing.

| Optional variable | Use |
| --- | --- |
| `SENTINEL_ENVIRONMENT` | Distinguish environments such as `staging` and `production`. Defaults to the framework environment. |
| `SENTINEL_RELEASE` | Identify the application build that produced the error, such as a version or Git commit. |

Refresh cached configuration and restart long-running workers after changing these values.

## Send a test alert

Run the command for your application from its project root. Available since SDK 1.1.0.

| Application | Command |
| --- | --- |
| Laravel | `php artisan sentinel:test` |
| Symfony | `php bin/console sentinel:test` |
| Plain PHP | `vendor/bin/sentinel-test` |

For plain PHP, export the environment variables in the shell first. The standalone command does not read a framework's dotenv files. On Windows use `vendor\\bin\\sentinel-test.bat`.

Each run creates a **real issue** with a unique fingerprint, so even channels configured for new issues only can receive a notification. Use a test environment and controlled destinations when appropriate.

A successful command exits with code 0 and prints a search reference such as `Sentinel test 52d728c2a15b` and an event UUID. Find the reference in Sentinel and check your email or Slack channel separately. The receipt confirms ingestion. Notifications run asynchronously and follow the project's channel settings.

A failed test exits with code 1. For HTTP 401, check the key and tenant status. For HTTP 403, confirm you have a server key. For connection failures, check that the application can reach the Sentinel base URL. A timeout may occur after the server received the event, so check the issue list before retrying.

## Laravel 12 and 13

Laravel discovers the service provider automatically. The SDK listens to Laravel’s reporting pipeline and respects exceptions the framework ignores. If you have disabled package discovery, add `Esanweb\Sentinel\Laravel\SentinelServiceProvider::class` to `bootstrap/providers.php`.

To check the framework’s exception handling path as well, run this in `php artisan tinker`.

```php
report(new RuntimeException('Sentinel integration test'));
```

Open the project in Sentinel and check the issue list. Avoid calling `captureException()` separately for exceptions Laravel already reports.

## Symfony 7.4 and 8.x

Symfony Flex enables the bundle automatically. Without Flex, add this entry to the array in `config/bundles.php`.

```php
Esanweb\Sentinel\SentinelBundle::class => ['all' => true],
```

The subscriber handles HTTP exceptions through `kernel.exception` and console errors through `console.error`. Verify registration with:

```sh
php bin/console debug:event-dispatcher kernel.exception
```

Look for `Esanweb\Sentinel\Symfony\ExceptionSubscriber`. If you previously registered the client and subscriber manually, remove those service definitions when enabling the bundle.

## Plain PHP

Pass the URL and key to the client directly. You can also inject `Esanweb\Sentinel\Client` in Laravel or Symfony to capture handled exceptions.

```php
use Esanweb\Sentinel\Client;

require __DIR__.'/vendor/autoload.php';

$sentinel = new Client(
    endpoint: (string) getenv('SENTINEL_URL'),
    apiKey: (string) getenv('SENTINEL_API_KEY'),
    environment: 'staging',
    release: '1.2.3',
);

$sentinel->breadcrumb('Cart confirmed', 'checkout');

try {
    throw new RuntimeException('Payment provider timed out');
} catch (Throwable $error) {
    $sentinel->captureException($error, [
        'tags' => ['module' => 'checkout'],
        'user_id' => 'user-42',
        'context' => ['currency' => 'EUR'],
        'url' => '/checkout',
        'method' => 'POST',
    ]);
    // Continue with your application's error handling.
}
```

If you reuse a client across jobs, call `clearBreadcrumbs()` between jobs to keep their context separate.

## Privacy and delivery

The SDK omits function arguments, request bodies, cookies, headers, and environment variables by default. It filters common credentials, but free-form messages and custom context can still contain sensitive data. Use pseudonymous user IDs and check what you send.

Delivery is synchronous. The default transport allows 500 ms to connect and 1,500 ms total. If delivery fails, `captureException()` returns `false`. The client does not queue failed events for retry.

## Updates

```sh
composer update esanweb/sentinel-php
```

Review the [changelog](CHANGELOG.md) and commit your updated `composer.lock`. Deploy with `composer install`.
