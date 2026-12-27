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

    /** Lou after 0.15.1 keeps these settings with the site, in the draft; older ones only on the server. */
    private function inDraft(): bool
    {
        return method_exists($this->a, 'saveSiteOptions');
    }

    public function rGetLightbox(): Response
    {
        $draft = $this->inDraft() ? $this->a->siteOptions() : null;
        return $this->a->page($this->a->tr('Lightbox'), 'lightbox', [
            'options' => Options::from($draft['values'] ?? $this->a->plugin->settings()),
            'draft'   => $draft,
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
        if ($this->inDraft()) {
            $changed = $this->a->saveSiteOptions($options);
            $this->a->db->audit('admin', 'lightbox-settings', $changed ? (string) json_encode($options) : 'unchanged', $this->a->user());
            return $this->a->done('lightbox', $changed ? $this->a->tr('Saved to your draft. Check it in the preview, then publish it on the Review page.')
                : $this->a->tr('Nothing changed.'));
        }
        $this->a->plugin->saveSettings($options, $this->a->rebuildLive(...));   // the settings are in the pages
        $this->a->db->audit('admin', 'lightbox-settings', (string) json_encode($options), $this->a->user());
        return $this->a->done('lightbox', $this->a->tr('Saved. The live site was rebuilt.'));
    }
}
