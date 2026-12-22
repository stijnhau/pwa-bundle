# StijnhauPwaBundle

Makes a Symfony app installable on phones and computers, with a page of its own for when there's no connection. Shared by [CityWars](https://github.com/stijnhau/CityWars), [Crime-Life](https://github.com/stijnhau/Crime-life) and [F1Manager](https://github.com/stijnhau/F1Manager).

| Piece | What it does |
|---|---|
| `/manifest.webmanifest` | Name, icons, colours and shortcuts, in the visitor's language |
| `/sw.js` | The service worker: shows the offline page when a page can't be loaded, and keeps fingerprinted files under `/assets/`. With [stijnhau/push-bundle](https://github.com/stijnhau/push-bundle) installed it handles notifications too |
| `/offline` | The offline page, in English, Dutch and French, or your own |
| `pwa_head()` | Twig function: the tags for `<head>` |
| `@stijnhau/pwa-bundle/pwa.js` | Registers the worker, and lets the app offer the install from its own button |

It doesn't run the app offline: pages always come from the server, and none are kept.

## Install

```bash
composer require stijnhau/pwa-bundle
```

Without Flex, register `Stijnhau\PwaBundle\StijnhauPwaBundle` in `config/bundles.php`.

```yaml
# config/packages/stijnhau_pwa.yaml
stijnhau_pwa:
    name: My App
    description: 'What it is'          # translated, in translation_domain (default: messages)
    theme_color: '#10141b'
    background_color: '#10141b'        # of the splash screen
    icons:                             # asset paths; browsers want these three
        - { src: images/pwa/icon-192.png, sizes: 192x192 }
        - { src: images/pwa/icon-512.png, sizes: 512x512 }
        - { src: images/pwa/icon-maskable-512.png, sizes: 512x512, purpose: maskable }
    apple_touch_icon: images/pwa/apple-touch-icon.png   # 180x180
    manifest:                          # anything else a manifest can have
        categories: [games]
        shortcuts:                     # name, short_name and description are translated
            - { name: 'nav.garage', url: /garage }
```

```yaml
# config/routes/stijnhau_pwa.yaml
stijnhau_pwa:
    resource: '@StijnhauPwaBundle/config/routes.php'
```

No prefix: a service worker only controls pages under its own path. A site has one service worker, so drop the import of push-bundle's `routes_service_worker.php`; its script is part of this one.

If `access_control` closes the whole site, open the three to everyone. Browsers fetch them without cookies, and an offline page that redirects to a login can't be kept:

```yaml
# config/packages/security.yaml
- { path: ^/(manifest\.webmanifest|sw\.js|offline)$, roles: PUBLIC_ACCESS }
```

In the layout's `<head>`:

```twig
{{ pwa_head() }}
```

And in a script that runs on every page (with an importmap, add `'@stijnhau/pwa-bundle/pwa.js' => ['path' => '@stijnhau/pwa-bundle/pwa.js']`):

```js
import { installApp, onInstallStateChange, registerServiceWorker } from '@stijnhau/pwa-bundle/pwa.js';

registerServiceWorker();

const button = document.querySelector('[data-install]');
onInstallStateChange((state) => { button.hidden = 'available' !== state; });
button.addEventListener('click', installApp);
```

The module keeps the browser from offering the install itself, so do give people a button. The state is `available`, `installed`, `ios` (only by hand: Share, then Add to Home Screen) or `unavailable`. Service workers need HTTPS, or `localhost`.

## Your own offline page

```yaml
stijnhau_pwa:
    offline:
        template: pwa/offline.html.twig
        files: [styles/app.css, images/logo.png]   # asset paths the page needs
```

It is fetched once, without cookies, and kept for everyone who uses that browser: nothing on it may depend on who is looking. It's shown at the address that failed, so a link with an empty `href` tries again. To have it reload by itself once the connection is back, add `@stijnhau/pwa-bundle/offline.js` to `files` and to the page:

```twig
<script src="{{ asset('@stijnhau/pwa-bundle/offline.js') }}" defer></script>
```

A new worker, with a fresh copy of the page, is installed when the template or one of the files changes. A change in a template it extends or includes doesn't count.

## The service worker

```yaml
stijnhau_pwa:
    service_worker:
        cache_prefix: ~          # of the browser's caches; default: the name, letters and digits only
        assets_path: /assets/    # must hold only files with their hash in the name; null: keep none
        max_assets: 200          # the oldest go first
```

Older caches starting with `<cache_prefix>-` are removed.

## Tests

```bash
composer install
vendor/bin/phpunit
```
