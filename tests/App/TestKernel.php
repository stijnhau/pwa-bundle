<?php

declare(strict_types=1);

namespace Stijnhau\PwaBundle\Tests\App;

use Stijnhau\PushBundle\Controller\ServiceWorkerController as PushServiceWorkerController;
use Stijnhau\PwaBundle\StijnhauPwaBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Environment "test": as little configuration as possible. "custom": every option, the app's own
 * offline page, and stijnhau/push-bundle's service worker.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new StijnhauPwaBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_pwa_bundle_tests/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_pwa_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'nl'],
            'set_locale_from_accept_language' => true,
            'translator' => ['default_path' => __DIR__.'/translations', 'fallbacks' => ['en']],
            'asset_mapper' => ['paths' => [__DIR__.'/assets' => '']],
        ]);
        $container->extension('twig', ['default_path' => __DIR__.'/templates', 'strict_variables' => true]);

        if ('custom' !== $this->environment) {
            $container->extension('stijnhau_pwa', [
                'name' => 'Test App',
                'icons' => [['src' => 'icon.png', 'sizes' => '192x192']],
            ]);

            return;
        }

        $container->extension('stijnhau_pwa', [
            'name' => 'Test "App"',
            'short_name' => 'Test',
            'description' => 'app.description',
            'theme_color' => '#112233',
            'background_color' => '#445566',
            'icons' => [
                ['src' => 'icon.png', 'sizes' => '192x192'],
                ['src' => 'icon.png', 'sizes' => '512x512', 'purpose' => 'maskable'],
            ],
            'apple_touch_icon' => 'icon.png',
            'manifest' => [
                'orientation' => 'any',
                'categories' => ['games'],
                'shortcuts' => [['name' => 'app.shortcut', 'url' => '/race', 'icons' => [['src' => 'icon.png', 'sizes' => '192x192']]]],
            ],
            'offline' => ['template' => 'offline.html.twig', 'files' => ['app.css']],
            'service_worker' => ['cache_prefix' => 'mine', 'assets_path' => null, 'max_assets' => 5],
        ]);
        $container->services()->set(PushServiceWorkerController::class)->args(['Test App']);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 2).'/config/routes.php');
    }
}
