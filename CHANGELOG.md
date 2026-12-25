# Changelog

## 1.1.0

- Add `sentinel:test` for Laravel and Symfony and `vendor/bin/sentinel-test` for plain PHP.
- Create a fresh issue per test and report the event receipt or a safe diagnostic without printing credentials.

## 1.0.2

- Document installation directly from Packagist with a single Composer command.
- Provide the public guide, configuration examples, and release notes in English.

## 1.0.1

- Document direct installation from GitHub and migration to Packagist.
- Test bundle registration in the Symfony dependency injection container.

## 1.0.0

- Release the first stable Composer package for PHP 8.3+.
- Register the Laravel provider and Symfony Flex bundle automatically.
- Capture exceptions, breadcrumbs, and execution context with credential filtering.
- Replace the manual Symfony service definitions from 0.1 with the bundle.
