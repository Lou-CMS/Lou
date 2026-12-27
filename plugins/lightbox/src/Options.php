<?php

declare(strict_types=1);

namespace Lou\Plugin\Lightbox;

use Lou\App;
use Lou\Plugin\Context;

/** How the viewer looks and behaves: the plugin's site options (site/plugin-options.json), with defaults for what isn't set. */
final class Options
{
    /** "auto" follows the visitor's device (prefers-color-scheme). */
    public const BACKGROUNDS = ['dark', 'light', 'auto'];

    /** For Registry::siteOptions(). The labels are those of the Lightbox page. */
    public const DEFINITIONS = [
        'background' => ['label' => 'Background', 'default' => 'dark', 'choices' => ['dark' => 'Dark', 'light' => 'Light', 'auto' => 'Like the visitor’s device']],
        'counter'    => ['label' => 'Show which picture this is, such as 3 / 12', 'default' => true],
        'captions'   => ['label' => 'Show the picture’s description under it', 'default' => false],
        'loop'       => ['label' => 'After the last picture, start again from the first', 'default' => true],
        'slide'      => ['label' => 'Slide to the next picture with the arrows too', 'default' => true],
    ];

    /** The options of the site being built (a draft in previews). Lou up to 0.15.1 only has server settings. */
    public static function of(Context $c, App $site): self
    {
        return self::from(method_exists($c, 'siteOptions') ? $c->siteOptions($site) : $c->settings());
    }

    public function __construct(
        public readonly string $background = 'dark',
        public readonly bool $counter = true,
        public readonly bool $captions = false,
        public readonly bool $loop = true,
        /** false: the arrow buttons and arrow keys change the picture at once; a swipe always slides */
        public readonly bool $slide = true,
    ) {
    }

    /** @param array<string, mixed> $s */
    public static function from(array $s): self
    {
        return new self(
            in_array($s['background'] ?? null, self::BACKGROUNDS, true) ? $s['background'] : 'dark',
            (bool) ($s['counter'] ?? true),
            (bool) ($s['captions'] ?? false),
            (bool) ($s['loop'] ?? true),
            (bool) ($s['slide'] ?? true),
        );
    }

    /** @return array{background: string, counter: bool, captions: bool, loop: bool, slide: bool} */
    public function toArray(): array
    {
        return ['background' => $this->background, 'counter' => $this->counter, 'captions' => $this->captions, 'loop' => $this->loop, 'slide' => $this->slide];
    }
}
