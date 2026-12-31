<?php

declare(strict_types=1);

namespace Lou\Plugin\Lightbox;

use Lou\LouException;
use Lou\Plugin\Context;
use Lou\Support\Arr;
use Lou\Support\Html;
use Lou\View;

/**
 * $v->lightbox in templates:
 *
 *   <?= $v->lightbox->image("photos.$i", sizes: '33vw') ?>   $v->image(), linked to the full picture
 *   <?= $v->lightbox->img($e['fields']['cover']) ?>          $v->img(), the same way
 *   <div<?= $v->lightbox->gallery() ?>> … </div>             every picture inside opens, such as those of an HTML field
 *
 * In the editor they print the plain pictures, so a click edits the picture instead of opening it. Without JavaScript
 * the links simply open the picture.
 */
final class LightboxHelpers
{
    /** The viewer's words, used when the site's strings don't have lightbox.<key>. Other languages get the English ones. */
    public const STRINGS = [
        'en' => ['label' => 'Picture viewer', 'close' => 'Close', 'prev' => 'Previous picture', 'next' => 'Next picture', 'open' => 'Open the picture full screen'],
        'hu' => ['label' => 'Képnézegető', 'close' => 'Bezárás', 'prev' => 'Előző kép', 'next' => 'Következő kép', 'open' => 'Kép megnyitása teljes képernyőn'],
        'de' => ['label' => 'Bildansicht', 'close' => 'Schließen', 'prev' => 'Vorheriges Bild', 'next' => 'Nächstes Bild', 'open' => 'Bild im Vollbild öffnen'],
    ];

    /** The viewer's settings and words go on the page once, on the first marked element. */
    private bool $configured = false;

    public function __construct(private readonly View $v, private readonly Context $ctx)
    {
    }

    /**
     * $v->image() (same arguments), linked to the full picture. The pictures of a page are one series to swipe through;
     * $group splits them ('kitchen', 'garden').
     */
    public function image(string $path, string $class = '', bool $lazy = true, string $ratio = '', string $sizes = '', string $group = ''): string
    {
        return $this->link(Arr::get($this->page()->fields, $path), $this->v->image($path, $class, $lazy, $ratio, $sizes), $group);
    }

    /** $v->img() (same arguments), linked to the full picture. */
    public function img(mixed $img, string $class = '', bool $lazy = true, string $sizes = '', string $group = ''): string
    {
        if (!method_exists($this->v, 'img')) {
            throw new LouException('$v->lightbox->img() needs a Lou newer than 0.14.0: update Lou, or use $v->lightbox->image() or ->gallery()');
        }
        return $this->link($img, $this->v->img($img, $class, $lazy, $sizes), $group);
    }

    /** Attributes for an element whose pictures should open: all inside it, except those that are already links or buttons. */
    public function gallery(string $group = ''): string
    {
        if ($this->v->mode === View::MODE_EDIT) {
            return '';
        }
        return ' data-lightbox-gallery="' . Html::escape($group) . '"' . $this->config();
    }

    private function link(mixed $img, string $html, string $group): string
    {
        $src = is_array($img) && is_string($img['src'] ?? null) ? $img['src'] : '';
        // a picture's address is content: only a file of the site or a web address may become a link
        if ($html === '' || $this->v->mode === View::MODE_EDIT || !preg_match('#^(/assets/|https?://)#', $src)) {
            return $html;
        }
        $href = str_starts_with($src, '/assets/') ? $this->v->asset(substr($src, 8)) : Html::escape($src);
        $name = trim((string) ($img['alt'] ?? '')) === '' ? ' aria-label="' . Html::escape($this->string('open')) . '"' : '';
        return '<a class="lightbox-link" href="' . $href . '" data-lightbox="' . Html::escape($group) . '"' . $name . $this->config() . '>' . $html . '</a>';
    }

    private function config(): string
    {
        if ($this->configured) {
            return '';
        }
        $this->configured = true;
        // browsers keep scripts for long, so a new version of the plugin gets a new address
        $this->v->needScript($this->ctx->app->endpoint('lightbox.js') . '?v=' . $this->ctx->plugin->version);
        $data = Options::of($this->ctx, $this->site()->app)->toArray();
        foreach (array_keys(self::STRINGS['en']) as $key) {
            $data['text'][$key] = $this->string($key);
        }
        return ' data-lightbox-options="' . Html::escape((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) . '"';
    }

    private function string(string $key): string
    {
        $lang = $this->page()->lang;
        return $this->site()->string($lang, "lightbox.$key") ?? (self::STRINGS[$lang] ?? self::STRINGS['en'])[$key];
    }

    /** The site and page being rendered. Lou 0.17 keeps them behind the plugin's context; before, $v had them. */
    private function site(): \Lou\Content\Site
    {
        if (method_exists($this->ctx, 'site')) {
            return $this->ctx->site($this->v);
        }
        /** @var \Lou\Content\Site $old Lou before 0.17: $v->site was Lou's own object */
        $old = $this->v->site;
        return $old;
    }

    private function page(): \Lou\Content\Page
    {
        if (method_exists($this->ctx, 'page')) {
            return $this->ctx->page($this->v);
        }
        /** @var \Lou\Content\Page $old Lou before 0.17: $v->page was Lou's own object */
        $old = $this->v->page;
        return $old;
    }
}
