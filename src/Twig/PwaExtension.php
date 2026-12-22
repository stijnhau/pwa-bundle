<?php

declare(strict_types=1);

namespace Stijnhau\PwaBundle\Twig;

use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class PwaExtension extends AbstractExtension
{
    public function __construct(
        private readonly string $name,
        private readonly string $shortName,
        private readonly string $themeColor,
        private readonly string $backgroundColor,
        private readonly string $icon,
        private readonly ?string $appleTouchIcon,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('pwa_head', $this->head(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            // For the bundle's offline page.
            new TwigFunction('pwa_app', $this->app(...)),
        ];
    }

    /** The tags every page needs in its <head>. */
    public function head(Environment $twig): string
    {
        return $twig->render('@StijnhauPwa/head.html.twig', $this->app());
    }

    /**
     * @return array{name: string, short_name: string, theme_color: string, background_color: string, icon: string, apple_touch_icon: ?string}
     */
    public function app(): array
    {
        return [
            'name' => $this->name,
            'short_name' => $this->shortName,
            'theme_color' => $this->themeColor,
            'background_color' => $this->backgroundColor,
            'icon' => $this->icon,
            'apple_touch_icon' => $this->appleTouchIcon,
        ];
    }
}
