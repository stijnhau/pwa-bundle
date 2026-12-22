<?php

declare(strict_types=1);

namespace Stijnhau\PwaBundle;

use Stijnhau\PushBundle\Controller\ServiceWorkerController as PushServiceWorkerController;
use Stijnhau\PwaBundle\Controller\PwaController;
use Stijnhau\PwaBundle\Twig\PwaExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * stijnhau_pwa:
 *     name: My App
 *     short_name: ~                    # under the icon; default: name
 *     description: ~                   # translated
 *     translation_domain: messages     # of the description and the shortcuts
 *     theme_color: '#000000'
 *     background_color: '#000000'      # of the splash screen
 *     icons:                           # asset paths; browsers want 192x192 and 512x512, and a maskable one
 *         - { src: images/icon-192.png, sizes: 192x192 }
 *         - { src: images/icon-maskable-512.png, sizes: 512x512, purpose: maskable }
 *     apple_touch_icon: ~              # asset path, 180x180
 *     manifest: {}                     # any other manifest member, or another value for one of these
 *     offline:
 *         template: '@StijnhauPwa/offline.html.twig'
 *         files: []                    # asset paths your own template needs
 *     service_worker:
 *         cache_prefix: ~              # default: the name, letters and digits only
 *         assets_path: /assets/        # fingerprinted files, kept once loaded; null: keep none
 *         max_assets: 200
 */
final class StijnhauPwaBundle extends AbstractBundle
{
    public const string OFFLINE_TEMPLATE = '@StijnhauPwa/offline.html.twig';

    protected string $extensionAlias = 'stijnhau_pwa';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('name')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('short_name')->defaultNull()->end()
                ->scalarNode('description')->defaultNull()->end()
                ->scalarNode('translation_domain')->defaultValue('messages')->end()
                ->scalarNode('theme_color')->defaultValue('#000000')->end()
                ->scalarNode('background_color')->defaultValue('#000000')->end()
                ->arrayNode('icons')
                    ->isRequired()->requiresAtLeastOneElement()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('src')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('sizes')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('purpose')->defaultValue('any')->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('apple_touch_icon')->defaultNull()->end()
                ->arrayNode('manifest')->normalizeKeys(false)->variablePrototype()->end()->end()
                ->arrayNode('offline')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('template')->defaultValue(self::OFFLINE_TEMPLATE)->cannotBeEmpty()->end()
                        ->arrayNode('files')->scalarPrototype()->end()->end()
                    ->end()
                ->end()
                ->arrayNode('service_worker')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('cache_prefix')->defaultNull()->end()
                        ->scalarNode('assets_path')->defaultValue('/assets/')->end()
                        ->integerNode('max_assets')->defaultValue(200)->min(1)->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('framework', ['asset_mapper' => ['paths' => [__DIR__.'/../assets' => '@stijnhau/pwa-bundle']]]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $files = $config['offline']['files'];
        if (self::OFFLINE_TEMPLATE === $config['offline']['template']) {
            array_unshift($files, '@stijnhau/pwa-bundle/offline.css', '@stijnhau/pwa-bundle/offline.js', $config['icons'][0]['src']);
        }

        $services = $container->services()->defaults()->private();

        $services->set(Manifest::class)
            ->args([$config, service('assets.packages'), service('translator')]);

        $services->set(ServiceWorker::class)
            ->args([
                // Its script is part of this one: a site has a single service worker.
                service(PushServiceWorkerController::class)->nullOnInvalid(),
                service('assets.packages'),
                service('router'),
                service('twig'),
                $config['offline']['template'],
                array_values(array_unique($files)),
                $config['service_worker']['cache_prefix'] ?? (preg_replace('/[^a-z0-9]+/', '', strtolower($config['name'])) ?: 'pwa'),
                $config['service_worker']['assets_path'],
                $config['service_worker']['max_assets'],
            ]);

        // Not autoconfigured: that would put it on an app's routing.controllers import.
        $services->set(PwaController::class)
            ->args([service(Manifest::class), service(ServiceWorker::class), service('twig'), $config['offline']['template']])
            ->tag('controller.service_arguments')
            ->public();

        $services->set(PwaExtension::class)
            ->args([$config['name'], $config['short_name'] ?? $config['name'], $config['theme_color'], $config['background_color'], $config['icons'][0]['src'], $config['apple_touch_icon']])
            ->tag('twig.extension');
    }
}
