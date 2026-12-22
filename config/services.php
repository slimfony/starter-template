<?php

declare(strict_types=1);

use App\Controller\Hello;
use Psr\Log\LoggerInterface;
use Slimfony\Core\Health\LivenessController;
use Slimfony\Core\Health\ReadinessController;
use Slimfony\Core\Http\BodySizeLimitMiddleware;
use Slimfony\Core\Http\RequestIdMiddleware;
use Slimfony\Core\Http\SecurityHeadersMiddleware;
use Slimfony\Core\Log\RequestContext;
use Slimfony\Core\Observability\MetricsController;
use Slimfony\Core\Observability\MetricsMiddleware;
use Slimfony\Core\Observability\MetricsRegistry;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

return static function (ContainerBuilder $c): void {
    // created in public/index.php (the logger is needed before the container exists) and handed over as synthetic services
    $c->register(RequestContext::class)->setSynthetic(true)->setPublic(true); // reset after every request: it implements ResetInterface
    $c->register(LoggerInterface::class)->setSynthetic(true)->setPublic(true);
    $c->register(MetricsRegistry::class)->setSynthetic(true)->setPublic(true);

    // the middleware chain, outermost first: metrics measure the whole request
    $c->register(MetricsMiddleware::class)->setAutowired(true);
    $c->register(RequestIdMiddleware::class)->setAutowired(true);
    $c->register(SecurityHeadersMiddleware::class);
    $c->register(BodySizeLimitMiddleware::class)->setArguments([1_048_576]); // 413 above 1 MiB
    $c->setParameter('slimfony.middleware', [
        MetricsMiddleware::class,
        RequestIdMiddleware::class,
        SecurityHeadersMiddleware::class,
        // AuthMiddleware::class, (see below)
        BodySizeLimitMiddleware::class,
    ]);

    // Authentication is off. To verify bearer JWTs from your identity provider: `composer require firebase/php-jwt`, set
    // JWT_ISSUER, JWT_AUDIENCE and JWT_JWKS_URI, uncomment these lines and AuthMiddleware::class in the chain above.
    // Every route then needs a valid token unless its defaults say `_public => true`; `_scopes => [...]` also demands scopes.
    // $c->register(\Slimfony\Core\Auth\Jwt\JwtConfiguration::class)->setArguments(['%env(JWT_ISSUER)%', '%env(JWT_AUDIENCE)%']);
    // $c->register(\Slimfony\Core\Auth\Jwt\KeyProvider::class, \Slimfony\Core\Auth\Jwt\JwksKeyProvider::class)->setArguments(['%env(JWT_JWKS_URI)%', new Reference(LoggerInterface::class)]);
    // $c->register(\Slimfony\Core\Auth\Authenticator::class, \Slimfony\Core\Auth\Jwt\JwtAuthenticator::class)->setAutowired(true);
    // $c->register(\Slimfony\Core\Auth\AuthMiddleware::class)->setAutowired(true);

    // health and metrics
    $c->register(LivenessController::class);
    $c->register(ReadinessController::class)->setArguments([[], new Reference(LoggerInterface::class)]); // add your ReadinessChecks here
    $c->register(MetricsController::class)->setArguments([new Reference(MetricsRegistry::class), '%env(METRICS_TOKEN)%']);

    // controllers
    $c->register(Hello::class);
};
