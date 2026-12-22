<?php

declare(strict_types=1);

use App\Controller\Hello;
use Slimfony\Core\Health\LivenessController;
use Slimfony\Core\Health\ReadinessController;
use Slimfony\Core\Http\Attributes;
use Slimfony\Core\Observability\MetricsController;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

return static function (RouteCollection $r): void {
    // public: they stay reachable when authentication is switched on (/metrics has its own token)
    $r->add('healthz', new Route('/healthz', ['_controller' => LivenessController::class, Attributes::PUBLIC => true], methods: ['GET']));
    $r->add('readyz', new Route('/readyz', ['_controller' => ReadinessController::class, Attributes::PUBLIC => true], methods: ['GET']));
    $r->add('metrics', new Route('/metrics', ['_controller' => MetricsController::class, Attributes::PUBLIC => true], methods: ['GET']));

    $r->add('hello', new Route('/hello/{name}', ['_controller' => Hello::class], methods: ['GET']));
};
