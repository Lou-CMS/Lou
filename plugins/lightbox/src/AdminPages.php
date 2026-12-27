<?php

declare(strict_types=1);

namespace Lou\Plugin\Lightbox;

use Lou\Http\Response;
use Lou\Plugin\AdminContext;

/** The Lightbox page (admins): how the picture viewer looks, and which templates use it. */
final class AdminPages
{
    public function __construct(private readonly AdminContext $a)
    {
    }

    public function rGetLightbox(): Response
    {
        return $this->a->page($this->a->tr('Lightbox'), 'lightbox', [
            'options' => Options::from($this->a->plugin->settings()),
            'usage'   => Usage::templates($this->a->app()->siteDir . '/templates'),
        ]);
    }

    public function rPostLightbox(): Response
    {
        $on = fn (string $k): bool => $this->a->req->input($k) === '1';
        $options = Options::from([
            'background' => $this->a->req->input('background'),
            'counter'    => $on('counter'),
            'captions'   => $on('captions'),
            'loop'       => $on('loop'),
            'slide'      => $on('slide'),
        ])->toArray();
        $this->a->plugin->saveSettings($options, $this->a->rebuildLive(...));   // the settings are in the pages
        $this->a->db->audit('admin', 'lightbox-settings', (string) json_encode($options), $this->a->user());
        return $this->a->done('lightbox', $this->a->tr('Saved. The live site was rebuilt.'));
    }
}
