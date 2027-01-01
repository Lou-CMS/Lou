<?php

declare(strict_types=1);

namespace Lou\Plugin\Central;

use Lou\Plugin\Registry;

/**
 * Lets one Lou Central ask this site how it is doing and, when an admin allows it, back it up and update it. An admin
 * connects it with a code that works once.
 */
final class Plugin implements \Lou\Plugin\Plugin
{
    public function register(Registry $r): void
    {
        $r->endpoint('central', CentralEndpoint::class);
        $r->adminRoute('GET', 'central', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'central-code', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'central-allow', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'central-disconnect', AdminPages::class, 'admin');
        if (defined(Registry::class . '::OPEN_SECTIONS') && in_array('settings', Registry::OPEN_SECTIONS, true)) {
            $r->submenuItem('settings', 'central', 'Lou Central', 'admin', ['central-code', 'central-allow']);
        } else {   // Lou up to 0.17.0
            $r->menuItem('central', 'Lou Central', 'gear', 'admin', ['central-code', 'central-allow']);
        }
    }
}
