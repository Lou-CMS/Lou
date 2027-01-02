<?php

declare(strict_types=1);

namespace Lou\Plugin\Lightbox;

use Lou\Plugin\Context;
use Lou\Plugin\Registry;

/**
 * Lightbox: pictures that open full screen, side by side like a phone's gallery. Templates choose the pictures
 * ($v->lightbox->image(), ->img() and ->gallery()); how the viewer looks is chosen on the Lightbox page, or by an
 * assistant, and published on Review.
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
        if (defined(Registry::class . '::OPEN_SECTIONS') && in_array('theme', Registry::OPEN_SECTIONS, true)) {
            $r->submenuItem('theme', 'lightbox', 'Lightbox', 'admin');   // a page of settings for how the site looks: under Theme
        } else {   // Lou up to 0.19
            $r->menuItem('lightbox', 'Lightbox', 'image', 'admin');
        }
        if (method_exists($r, 'siteOptions')) {   // Lou after 0.15.1; before, they are server settings only admins change
            $r->siteOptions(Options::DEFINITIONS);
        }
        $r->guide(__DIR__ . '/guide.md');
        $r->usage(static fn (Context $c): array => Usage::templates($c->app->siteDir . '/templates'));
    }
}
