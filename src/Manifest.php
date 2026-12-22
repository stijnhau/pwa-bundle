<?php

declare(strict_types=1);

namespace Stijnhau\PwaBundle;

use Symfony\Component\Asset\Packages;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The web app manifest, in the visitor's language: what a browser installs the app by. */
final readonly class Manifest
{
    /**
     * @param array<string, mixed> $config stijnhau_pwa
     */
    public function __construct(
        private array $config,
        private Packages $assets,
        private TranslatorInterface&LocaleAwareInterface $translator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $manifest = [
            // Fixed, so the installed app survives start_url ever changing.
            'id' => '/',
            'name' => $this->config['name'],
            'short_name' => $this->config['short_name'] ?? $this->config['name'],
            'description' => $this->config['description'],
            'lang' => $this->translator->getLocale(),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => $this->config['background_color'],
            'theme_color' => $this->config['theme_color'],
            'icons' => $this->config['icons'],
            ...$this->config['manifest'],
        ];
        $manifest = $this->translate($manifest, ['description']);
        $manifest['icons'] = $this->icons($manifest['icons']);
        foreach ($manifest['shortcuts'] ?? [] as $i => $shortcut) {
            $shortcut = $this->translate($shortcut, ['name', 'short_name', 'description']);
            if (isset($shortcut['icons'])) {
                $shortcut['icons'] = $this->icons($shortcut['icons']);
            }
            $manifest['shortcuts'][$i] = $shortcut;
        }

        return array_filter($manifest, static fn (mixed $value): bool => null !== $value);
    }

    /**
     * @param array<string, mixed> $texts
     * @param list<string>         $keys
     *
     * @return array<string, mixed>
     */
    private function translate(array $texts, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($texts[$key])) {
                $texts[$key] = $this->translator->trans($texts[$key], [], $this->config['translation_domain']);
            }
        }

        return $texts;
    }

    /**
     * @param list<array<string, string>> $icons
     *
     * @return list<array<string, string>>
     */
    private function icons(array $icons): array
    {
        return array_map(function (array $icon): array {
            $type = match (strtolower(pathinfo($icon['src'], \PATHINFO_EXTENSION))) {
                'png' => 'image/png',
                'svg' => 'image/svg+xml',
                'webp' => 'image/webp',
                default => null,
            };

            return [
                ...$icon,
                'src' => $this->assets->getUrl($icon['src']),
                ...(null === $type || isset($icon['type']) ? [] : ['type' => $type]),
            ];
        }, array_values($icons));
    }
}
