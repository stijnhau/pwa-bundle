<?php

declare(strict_types=1);

use Stijnhau\PwaBundle\Controller\PwaController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * /manifest.webmanifest, /sw.js and /offline. Import them without a prefix (a
 * service worker only controls pages under its own path) and instead of
 * stijnhau/push-bundle's routes_service_worker.php:
 *
 * stijnhau_pwa:
 *     resource: '@StijnhauPwaBundle/config/routes.php'
 *
 * All three must be reachable without being signed in.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(PwaController::MANIFEST_ROUTE, '/manifest.webmanifest')
        ->controller([PwaController::class, 'manifest'])
        ->methods(['GET']);
    $routes->add(PwaController::SERVICE_WORKER_ROUTE, '/sw.js')
        ->controller([PwaController::class, 'serviceWorker'])
        ->methods(['GET']);
    $routes->add(PwaController::OFFLINE_ROUTE, '/offline')
        ->controller([PwaController::class, 'offline'])
        ->methods(['GET']);
};
