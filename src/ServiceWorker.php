<?php

declare(strict_types=1);

namespace Stijnhau\PwaBundle;

use Stijnhau\PushBundle\Controller\ServiceWorkerController as PushServiceWorkerController;
use Stijnhau\PwaBundle\Controller\PwaController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/** The script of /sw.js: resources/sw.js, after stijnhau/push-bundle's if the app has that. */
final readonly class ServiceWorker
{
    /**
     * @param list<string> $files asset paths the offline page needs
     */
    public function __construct(
        private ?PushServiceWorkerController $push,
        private Packages $assets,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
        private string $offlineTemplate,
        private array $files,
        private string $cachePrefix,
        private ?string $assetsPath,
        private int $maxAssets,
    ) {
    }

    public function script(): string
    {
        $script = strtr((string) file_get_contents(__DIR__.'/../resources/sw.js'), array_map(
            static fn (mixed $value): string => json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            [
                '__CACHE_PREFIX__' => $this->cachePrefix,
                '__OFFLINE_URL__' => $this->urls->generate(PwaController::OFFLINE_ROUTE),
                '__OFFLINE_FILES__' => array_map($this->assets->getUrl(...), $this->files),
                '__ASSETS_PATH__' => $this->assetsPath,
                '__MAX_ASSETS__' => $this->maxAssets,
            ],
        ));
        if (null !== $this->push) {
            $script = $this->push->__invoke()->getContent()."\n".$script;
        }

        // A new worker, and with it a fresh copy of the offline page, whenever the worker, that
        // page or a file it needs changes: the files' URLs carry their content's hash.
        $version = substr(hash('xxh128', $script.$this->twig->getLoader()->getSourceContext($this->offlineTemplate)->getCode()), 0, 16);

        return str_replace('__VERSION__', $version, $script);
    }
}
