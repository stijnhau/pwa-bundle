<?php

declare(strict_types=1);

namespace Stijnhau\PwaBundle\Controller;

use Stijnhau\PwaBundle\Manifest;
use Stijnhau\PwaBundle\ServiceWorker;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * The manifest, the service worker, and the page that worker shows when
 * there's no connection. All three are public: browsers fetch them for
 * visitors too, and without cookies.
 */
final readonly class PwaController
{
    public const string MANIFEST_ROUTE = 'stijnhau_pwa_manifest';
    public const string SERVICE_WORKER_ROUTE = 'stijnhau_pwa_service_worker';
    public const string OFFLINE_ROUTE = 'stijnhau_pwa_offline';

    public function __construct(
        private Manifest $manifest,
        private ServiceWorker $serviceWorker,
        private Environment $twig,
        private string $offlineTemplate,
    ) {
    }

    public function manifest(): JsonResponse
    {
        $response = new JsonResponse(headers: ['Content-Type' => 'application/manifest+json']);
        $response->setEncodingOptions(\JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        return $response->setData($this->manifest->toArray());
    }

    public function serviceWorker(): Response
    {
        $response = new Response($this->serviceWorker->script(), Response::HTTP_OK, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => '/',
        ]);
        // Browsers check for a new version themselves (bypassing the HTTP cache); keep proxies out of it.
        $response->setPublic();
        $response->setMaxAge(0);

        return $response;
    }

    /** The worker keeps one copy for whoever uses the browser, so it must not depend on who is looking. */
    public function offline(): Response
    {
        return new Response($this->twig->render($this->offlineTemplate));
    }
}
