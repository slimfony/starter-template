# slimfony/starter-template

The smallest working skeleton of a new service on [slimfony/core](https://github.com/slimfony/core): PHP 8.6, FrankenPHP in worker mode, Symfony 8.2 components underneath. `docker compose up` and it answers.

It has what every service needs and nothing else: one example route, liveness and readiness checks, a protected Prometheus `/metrics`, structured JSON logs, a hardened production image, the core's quality checks and CI. It has no business logic, no database, no authentication switched on, no ORM, no templates and no queue consumer; the sections below show how to add the database and the authentication when you need them. A complete service with all of that is [slimfony/demo](https://github.com/slimfony/demo).

**Contents**

- [Requirements](#requirements)
- [Use it](#use-it)
- [Run it](#run-it)
- [Where things are](#where-things-are)
- [Add a route](#add-a-route)
- [Add authentication](#add-authentication)
- [Add a database](#add-a-database)
- [Configuration](#configuration)
- [Production notes](#production-notes)
- [Checks](#checks)

## Requirements

- Docker with Compose, for running it and building the image.
- For working without Docker: PHP 8.6 with the `apcu` and `mbstring` extensions, and composer.

## Use it

Click **Use this template** on [GitHub](https://github.com/slimfony/starter-template) to create your repository, clone it, and give it your namespace and package name:

```
php scripts/rename.php "Acme\Orders" acme/orders --delete-self
```

It renames the `App` namespace (code, tests, configuration, `composer.json`), the package name, the compose project and the image, then runs composer to update the lock file's hash and regenerate the autoloader (any PHP 8.1 or newer with composer will do). It refuses names that are not valid; running it again with the same names changes nothing; `--delete-self` removes the script when it is done.

## Run it

```
cp .env.example .env    # then put a token of at least 16 characters into METRICS_TOKEN (openssl rand -hex 32)
docker compose up -d --build --wait
```

Without a `.env`, compose uses a fake token that is only fit for your own machine. Then:

```
$ curl -s localhost:8080/hello/world
{"message":"hello world"}

$ curl -s localhost:8080/healthz
ok

$ curl -s localhost:8080/readyz
{"status":"ok"}

$ curl -si localhost:8080/nope
HTTP/1.1 404 Not Found
Cache-Control: no-store, private
Content-Security-Policy: default-src 'none'; frame-ancestors 'none'
Content-Type: application/problem+json
Cross-Origin-Opener-Policy: same-origin
Cross-Origin-Resource-Policy: same-origin
Referrer-Policy: no-referrer
X-Content-Type-Options: nosniff
X-Request-Id: 4558a7148f751c5575a6b6d1eb5a5795

{"type":"about:blank","title":"Not Found","status":404,"request_id":"4558a7148f751c5575a6b6d1eb5a5795"}

$ curl -s -o /dev/null -w '%{http_code}\n' localhost:8080/metrics
401

$ TOKEN=dev-only-metrics-token-change-me   # or the METRICS_TOKEN of your .env
$ curl -s -H "Authorization: Bearer $TOKEN" localhost:8080/metrics | grep http_requests_total
# HELP http_requests_total Total HTTP requests.
# TYPE http_requests_total counter
http_requests_total{method="GET",route="healthz",status="200"} 1
http_requests_total{method="GET",route="hello",status="200"} 1
http_requests_total{method="GET",route="metrics",status="401"} 1
http_requests_total{method="GET",route="readyz",status="200"} 3
http_requests_total{method="GET",route="unmatched",status="404"} 1
```

Every response carries an `X-Request-Id` and the security headers. The application logs one JSON object per line on stdout, the web server only its warnings (`docker compose logs app`). The `readyz` count includes compose's health check. `docker compose down` stops it.

## Where things are

| Path | What it is |
|---|---|
| `public/index.php` | The worker script: environment, logger, metrics registry, the Kernel and the worker loop. |
| `config/services.php` | The services and the middleware chain (outermost first). |
| `config/routes.php` | The routes: path, controller service, methods. |
| `src/Controller/` | The controllers: invokable services that take a `Request` and return a `Response`. |
| `Dockerfile` | The production image: FrankenPHP, APCu, non-root, the container compiled at build time. |
| `docker/` | `Caddyfile` (worker mode, headers, compression, limits) and `php/prod.ini`. |
| `compose.yaml` | One service, `app`, read-only, without capabilities, on `127.0.0.1`. |
| `tests/` | An HTTP test of the real configuration, the code rules (`ArchitectureTest`), the README check. |
| `scripts/rename.php` | Renames namespace, package and image (see [Use it](#use-it)). |

The example route is three pieces of code: the controller, the route and the service.

`src/Controller/Hello.php`:

```php
<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class Hello
{
    public function __invoke(Request $request): Response
    {
        return new JsonResponse(['message' => 'hello ' . $request->attributes->getString('name')]);
    }
}
```

`config/routes.php`:

```php
    $r->add('hello', new Route('/hello/{name}', ['_controller' => Hello::class], methods: ['GET']));
```

`config/services.php`:

```php
    $c->register(Hello::class);
```

## Add a route

A route is three things: a controller, its line in `config/routes.php` and its line in `config/services.php`. For `GET /time`, create `src/Controller/Time.php`:

```php
<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class Time
{
    public function __invoke(Request $request): Response
    {
        return new JsonResponse(['now' => new \DateTimeImmutable()->format(\DATE_ATOM)]);
    }
}
```

Then add `use App\Controller\Time;` and the route to `config/routes.php`:

```php
$r->add('time', new Route('/time', ['_controller' => Time::class], methods: ['GET']));
```

and `use App\Controller\Time;` and the service to `config/services.php`:

```php
$c->register(Time::class);
```

A controller that needs other services gets them through its constructor: register it with `->setAutowired(true)`. Route parameters (`{name}`) are in `$request->attributes`. Add a test method for the new route to `tests/HttpTest.php`, rebuild (`docker compose up -d --build --wait`) and `curl -s localhost:8080/time`.

## Add authentication

`config/services.php` holds the lines that switch on bearer JWT verification against your identity provider, commented out:

1. `composer require firebase/php-jwt`
2. Uncomment the four `$c->register(...)` lines under "Authentication is off" and `AuthMiddleware::class` in the chain.
3. Set `JWT_ISSUER` (the `iss` your provider puts into tokens), `JWT_AUDIENCE` (this service's audience) and `JWT_JWKS_URI` (the provider's https JWKS endpoint) in `compose.yaml`.

From then on every route is denied without a valid token (401), also paths that do not exist. A route opts out with `Attributes::PUBLIC => true` in its defaults (the health and metrics routes already do) and demands scopes with `Attributes::SCOPES => ['orders:read']` (403 when one is missing). A controller reads the caller with `Principal::from($request)`. The first request with a token waits for the keys of the provider (a few seconds at most); after that they are renewed between requests. Details: the core's [authentication guide](https://github.com/slimfony/core/blob/main/guide/authentication.md).

## Add a database

PostgreSQL through Doctrine DBAL, with the core's worker-safe pieces. Add a service to `compose.yaml` (the password comes from your `.env`, never from the repository):

```yaml
  postgres:
    image: postgres:17-alpine
    environment:
      POSTGRES_DB: app
      POSTGRES_USER: app
      POSTGRES_PASSWORD: ${DB_PASSWORD:?set DB_PASSWORD in .env}
    volumes:
      - pgdata:/var/lib/postgresql/data
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U app -d app"]
      interval: 5s
      retries: 20
```

and to the `app` service `DATABASE_URL: pdo-pgsql://app:${DB_PASSWORD}@postgres:5432/app`, `depends_on: {postgres: {condition: service_healthy}}`, plus `volumes: {pgdata: {}}` at the top level. In the `Dockerfile`, add `pdo_pgsql` to `install-php-extensions`.

In `public/index.php`, create the connection before the Kernel and hand it over with the synthetic services:

```php
use Doctrine\DBAL\Connection;
use Slimfony\Core\Database\ConnectionFactory;
use Slimfony\Core\Database\ConnectionLifecycle;

$connection = ConnectionFactory::create($env->string('DATABASE_URL')); // never persistent, 3 s connect timeout; DATABASE_URL_FILE works too
$lifecycle = new ConnectionLifecycle($connection, $logger); // rolls back a transaction a request left open, recycles idle connections

// synthetic: [..., Connection::class => $connection, ConnectionLifecycle::class => $lifecycle],
```

In `config/services.php`, declare them, add the middleware after `RequestIdMiddleware::class` in the chain, and let `/readyz` check the database:

```php
use Doctrine\DBAL\Connection;
use Slimfony\Core\Database\ConnectionLifecycle;
use Slimfony\Core\Database\ConnectionLifecycleMiddleware;
use Slimfony\Core\Database\Retry;
use Slimfony\Core\Health\DatabaseReadinessCheck;

$c->register(Connection::class)->setSynthetic(true)->setPublic(true);
$c->register(ConnectionLifecycle::class)->setSynthetic(true)->setPublic(true); // reset after every request
$c->register(ConnectionLifecycleMiddleware::class)->setAutowired(true);
$c->register(Retry::class)->setAutowired(true);
$c->register(DatabaseReadinessCheck::class)->setAutowired(true);
$c->register(ReadinessController::class)->setArguments([[new Reference(DatabaseReadinessCheck::class)], new Reference(LoggerInterface::class)]);
```

A controller takes `Retry` in its constructor and runs its SQL through it, so deadlocks and failovers are retried a bounded number of times:

```php
$retry->transactional(static function (Connection $db): void {
    $db->executeStatement('UPDATE counters SET n = n + 1 WHERE id = ?', [1]);
});
```

Pooling, TLS (`sslmode=require`), retries and what a database outage looks like: the core's [database guide](https://github.com/slimfony/core/blob/main/guide/database.md).

## Configuration

Environment variables of the `app` container. `compose.yaml` passes `LOG_LEVEL` and `METRICS_TOKEN`; add the others to its `environment` when you need them. Any `NAME` read through the core's `Env` can also come from a file named by `NAME_FILE` (Docker and Kubernetes secrets).

| Variable | Default | Meaning |
|---|---|---|
| `APP_PORT` | `8080` | The port on `127.0.0.1` that compose publishes (compose only). |
| `METRICS_TOKEN` | none (compose: a fake dev token) | Bearer token for `/metrics`, at least 16 characters; a shorter one is refused. |
| `LOG_LEVEL` | `info` | Minimum level of the JSON log. |
| `APP_DEBUG` | off | `1` shows the exception class and message in 500 responses. Never in production. |
| `MAX_REQUESTS` | `10000` | A worker restarts after this many requests (`0`: never). |
| `PHP_WORKERS`, `PHP_THREADS` | `4`, `8` | Worker scripts and PHP threads per container (`docker/Caddyfile`). |
| `TRUSTED_PROXIES` | none | IPs or CIDRs of your ingress; until set, `X-Forwarded-*` is ignored. |
| `TRUSTED_HOSTS` | none | Exact host names; any other `Host` gets a 400. Until set, any `Host` is accepted. |
| `JWT_ISSUER`, `JWT_AUDIENCE`, `JWT_JWKS_URI` | none | Only with [authentication](#add-authentication). |

## Production notes

- The image runs as an unprivileged user on a read-only root file system; the compiled container in `var/cache` is written at build time and cannot be changed at run time. Only `/tmp`, `/data` and `/config` (Caddy) need to be writable: `compose.yaml` mounts them as tmpfs, a Kubernetes pod uses `emptyDir` volumes.
- `/healthz` is the liveness probe: it never touches a dependency. `/readyz` is the readiness probe: it runs the `ReadinessCheck`s. Prometheus scrapes `/metrics` with the token; block that path at the ingress.
- TLS ends in front of the container (ingress, load balancer); set `TRUSTED_PROXIES` to it and `TRUSTED_HOSTS` to your host names.
- The core's [guide](https://github.com/slimfony/core/tree/main/guide): [production](https://github.com/slimfony/core/blob/main/guide/production.md), [failure behaviour and restarts](https://github.com/slimfony/core/blob/main/guide/failure-behaviour.md), [sizing](https://github.com/slimfony/core/blob/main/guide/sizing.md), [worker mode pitfalls](https://github.com/slimfony/core/blob/main/guide/worker-mode-pitfalls.md).

## Checks

```
composer install
composer ci       # composer validate --strict, phpunit, phpstan (max, strict, bleeding edge), php-cs-fixer
```

The README samples that show the template's own code are compared with the files by `tests/ReadmeTest.php`. CI (`.github/workflows/ci.yml`) runs `composer ci` and starts the production image with compose and calls its endpoints.

On a machine with an older PHP, run the checks in the image's `dev` stage (the same PHP 8.6 with composer):

```
docker build --target dev -t starter-dev .
docker run --rm -v "$PWD":/app -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer starter-dev sh -c "composer install && composer ci"
```

## Links

- [slimfony/core](https://github.com/slimfony/core): the core, its guide and its rules.
- [slimfony/demo](https://github.com/slimfony/demo): a complete service on the core (PostgreSQL, NATS, an outbox, Prometheus, Grafana, load tests).

## License

MIT
