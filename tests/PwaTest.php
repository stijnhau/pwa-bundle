<?php

declare(strict_types=1);

namespace Stijnhau\PwaBundle\Tests;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PwaTest extends WebTestCase
{
    public function testTheManifestWithOnlyTheRequiredOptions(): void
    {
        $client = static::createClient();
        $manifest = $this->manifest($client);

        self::assertResponseHeaderSame('Content-Type', 'application/manifest+json');
        $this->assertLoads($client, $manifest['icons'][0]['src']);
        unset($manifest['icons'][0]['src']);
        self::assertSame([
            'id' => '/',
            'name' => 'Test App',
            'short_name' => 'Test App',
            'lang' => 'en',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#000000',
            'theme_color' => '#000000',
            'icons' => [['sizes' => '192x192', 'purpose' => 'any', 'type' => 'image/png']],
        ], $manifest);
    }

    public function testTheManifestIsInTheVisitorsLanguageAndTakesAnyOtherMember(): void
    {
        $client = static::createClient(['environment' => 'custom']);
        $manifest = $this->manifest($client, 'nl');

        self::assertSame('nl', $manifest['lang']);
        self::assertSame('Test "App"', $manifest['name']);
        self::assertSame('Test', $manifest['short_name']);
        self::assertSame('De beste app', $manifest['description']);
        self::assertSame('any', $manifest['orientation']);
        self::assertSame(['games'], $manifest['categories']);
        self::assertSame(['any', 'maskable'], array_column($manifest['icons'], 'purpose'));
        self::assertSame('Racen', $manifest['shortcuts'][0]['name']);
        self::assertSame('/race', $manifest['shortcuts'][0]['url']);
        $this->assertLoads($client, $manifest['shortcuts'][0]['icons'][0]['src']);
    }

    public function testTheServiceWorkerKeepsTheOfflinePageAndWhatItNeeds(): void
    {
        $client = static::createClient();
        $script = $this->serviceWorker($client);

        self::assertResponseHeaderSame('Service-Worker-Allowed', '/');
        self::assertStringStartsWith('text/javascript', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('const PWA_PREFIX = "testapp";', $script);
        self::assertStringContainsString('const PWA_ASSETS_PATH = "/assets/";', $script);
        self::assertStringContainsString('const PWA_MAX_ASSETS = 200;', $script);
        self::assertStringNotContainsString("addEventListener('push'", $script);
        $this->assertLoads($client, $this->constant($script, 'PWA_OFFLINE_URL'));
        $files = $this->constant($script, 'PWA_OFFLINE_FILES');
        self::assertCount(3, $files);
        foreach ($files as $file) {
            $this->assertLoads($client, $file);
        }
    }

    public function testThePushBundlesWorkerIsPartOfIt(): void
    {
        $script = $this->serviceWorker(static::createClient(['environment' => 'custom']));

        self::assertStringContainsString("addEventListener('push'", $script);
        self::assertStringContainsString('const DEFAULT_TITLE = "Test App";', $script);
        self::assertStringContainsString("addEventListener('fetch'", $script);
        self::assertStringContainsString('const PWA_PREFIX = "mine";', $script);
        self::assertStringContainsString('const PWA_ASSETS_PATH = null;', $script);
        self::assertCount(1, $this->constant($script, 'PWA_OFFLINE_FILES'));
    }

    public function testTheServiceWorkerOnlyChangesWhenItsPageDoes(): void
    {
        $template = __DIR__.'/App/templates/offline.html.twig';
        $original = (string) file_get_contents($template);
        $client = static::createClient(['environment' => 'custom']);
        $first = $this->serviceWorker($client);
        self::assertMatchesRegularExpression('/`\$\{PWA_PREFIX\}-offline-[0-9a-f]{16}`/', $first);
        // Otherwise every visit would install a new worker.
        self::assertSame($first, $this->serviceWorker($client));

        try {
            file_put_contents($template, $original.'<p>Changed</p>');
            self::assertNotSame($first, $this->serviceWorker($client));
        } finally {
            file_put_contents($template, $original);
        }
    }

    public function testTheOfflinePageHasNoInlineScriptAndIsTranslated(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/offline', server: ['HTTP_ACCEPT_LANGUAGE' => 'nl']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Je bent offline');
        self::assertSelectorTextContains('p', 'Test App is nu niet bereikbaar.');
        self::assertSelectorExists('main a[href=""]');
        self::assertSelectorExists('link[rel="manifest"][href="/manifest.webmanifest"]');
        self::assertCount(0, $crawler->filter('script:not([src]), style'));
        foreach ([...$crawler->filter('script')->extract(['src']), ...$crawler->filter('link[rel="stylesheet"]')->extract(['href']), ...$crawler->filter('img')->extract(['src'])] as $url) {
            $this->assertLoads($client, $url);
        }
    }

    public function testAnAppCanBringItsOwnOfflinePage(): void
    {
        static::createClient(['environment' => 'custom'])->request('GET', '/offline');

        self::assertSelectorTextSame('p', 'Our own offline page');
        self::assertSelectorExists('meta[name="theme-color"][content="#112233"]');
        self::assertSelectorExists('meta[name="apple-mobile-web-app-title"][content="Test"]');
        self::assertSelectorExists('link[rel="apple-touch-icon"]');
    }

    public function testTheClientModuleIsServed(): void
    {
        $client = static::createClient();
        $url = static::getContainer()->get('twig')->createTemplate('{{ asset("@stijnhau/pwa-bundle/pwa.js") }}')->render();

        $this->assertLoads($client, $url);
        self::assertStringContainsString('export function registerServiceWorker', (string) $client->getInternalResponse()->getContent());
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(KernelBrowser $client, string $language = 'en'): array
    {
        $client->request('GET', '/manifest.webmanifest', server: ['HTTP_ACCEPT_LANGUAGE' => $language]);
        self::assertResponseIsSuccessful();

        return json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function serviceWorker(KernelBrowser $client): string
    {
        $client->request('GET', '/sw.js');
        self::assertResponseIsSuccessful();
        $script = (string) $client->getResponse()->getContent();
        self::assertDoesNotMatchRegularExpression('/__[A-Z_]+__/', $script);

        return $script;
    }

    private function constant(string $script, string $name): mixed
    {
        self::assertSame(1, preg_match('/^const '.$name.' = (.+);$/m', $script, $matches));

        return json_decode($matches[1], true, flags: \JSON_THROW_ON_ERROR);
    }

    private function assertLoads(KernelBrowser $client, string $url): void
    {
        $client->request('GET', $url);
        self::assertResponseIsSuccessful($url);
    }
}
