<?php

declare(strict_types=1);

namespace Lou\Plugin\Lightbox;

use Lou\Plugin\Context;
use Lou\Plugin\Registry;

/**
 * Lightbox: pictures that open full screen, side by side like a phone's gallery. Templates choose the pictures
 * ($v->lightbox->image(), ->img() and ->gallery()); how the viewer looks is a server setting (the Lightbox page).
 * Pages without such pictures load nothing.
 */
final class Plugin implements \Lou\Plugin\Plugin
{
    public function register(Registry $r): void
    {
        $r->asset('lightbox.js');
        $r->asset('lightbox.css');
        $r->viewHelpers(LightboxHelpers::class);
        $r->adminRoute('GET', 'lightbox', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'lightbox', AdminPages::class, 'admin');
        $r->menuItem('lightbox', 'Lightbox', 'image', 'admin');
        $r->guide(__DIR__ . '/guide.md');
        $r->usage(static fn (Context $c): array => Usage::templates($c->app->siteDir . '/templates'));
    }
}
