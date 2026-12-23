# Changelog

All notable changes to this project are documented in this file. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [1.0.2] - 2026-12-23

### Changed
- Uses slimfony/core 2.0.3: with authentication switched on, every worker accepts a rotated key of the identity provider at once, and the log hides `password => x`.

## [1.0.1] - 2026-12-23

### Changed
- Uses slimfony/core 2.0.2: input that cannot be read is a 400 instead of a 500, the log hides secrets in more spellings, `X-HTTP-Method-Override` is ignored, and with authentication switched on `scp` may be a string (Microsoft Entra ID) and the provider's keys are renewed between requests.
- The README says what the first request with a token waits for, and to block `/metrics` at the ingress; the comment about the log in `docker/Caddyfile` says what is really logged.

## [1.0.0] - 2026-12-22

The first release: the smallest working service on [slimfony/core](https://github.com/slimfony/core) 2.0.1.

### Added
- One example route (`GET /hello/{name}`), `/healthz`, `/readyz` and a token-protected Prometheus `/metrics`, with JSON logs and problem+json errors.
- A hardened production image (PHP 8.6 on FrankenPHP 1.14.2, non-root, read-only file system, the container compiled at build time) and a `compose.yaml` that starts it with one command.
- PHPStan at level max, php-cs-fixer (PER-CS 3.0), strict PHPUnit with an HTTP smoke test and an architecture test, CI and Dependabot.
- `scripts/rename.php` to make the template your own, and a README that shows how to add a route, authentication and a database.

[Unreleased]: https://github.com/slimfony/starter-template/compare/v1.0.2...HEAD
[1.0.2]: https://github.com/slimfony/starter-template/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/slimfony/starter-template/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/slimfony/starter-template/releases/tag/v1.0.0
