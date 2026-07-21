# Attlaz Adapter Base

[![Latest Stable Version](https://img.shields.io/packagist/v/attlaz/adapter-base.svg)](https://packagist.org/packages/attlaz/adapter-base)

The base building block and tool collection for PHP **adapters** on [Attlaz](https://attlaz.com), a cloud-based iPaaS (Integration Platform as a Service). Attlaz adapters (Magento, DBFact and others) extend the abstractions in this package to connect to external systems.

## Requirements

- PHP 8.4+

## Installation

```sh
composer require attlaz/adapter-base
```

## What's included

Building blocks for connecting an adapter to an external system, under the `Attlaz\Adapter\Base` namespace:

- **Remote services** — abstractions for talking to external systems: SQL (`SqlRemoteService`), SSH (`SSH2RemoteService`), SOAP (`SoapRemoteService`), Redis (`RedisRemoteService`) and Elasticsearch (`ElasticsearchRemoteService`), all built on a common `BaseRemoteService`.
- **Connection factories** — `SqlFactory`, `SshFactory` and `SftpFactory`, including SSH tunnelling for reaching systems behind a bastion host.
- **Repository pattern** — `BaseRepository` as the base for an adapter's data access.
- **Helpers** — SQL change detection, snapshots, and port/connection utilities.

## Usage

Adapters build on these classes rather than using the package standalone — an adapter typically extends a `RemoteService` to reach its external system and a `BaseRepository` for data access. The first-party Attlaz adapters (e.g. Magento 2, DBFact) are built this way.

## Documentation

Full documentation at [docs.attlaz.com](https://docs.attlaz.com).

## Development

Run static analysis and tests via the bundled Attlaz PHP image:

```sh
docker run -it -v .:/app -w /app --rm attlaz/php:8.4 composer phpstan
docker run -it -v .:/app -w /app --rm attlaz/php:8.4 php vendor/bin/phpunit tests/
```

## Getting help

- [Issue Tracker](https://github.com/Attlaz-Platform/Adapter-Base-PHP/issues) — questions, bug reports and feature requests
- Developer support: developers@attlaz.com

## License

[MIT](LICENSE)
