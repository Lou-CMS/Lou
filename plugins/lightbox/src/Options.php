<?php

declare(strict_types=1);

namespace Lou\Plugin\Lightbox;

/** How the viewer looks and behaves: plugins.lightbox.settings in var/settings.json, with defaults for what isn't set. */
final class Options
{
    /** "auto" follows the visitor's device (prefers-color-scheme). */
    public const BACKGROUNDS = ['dark', 'light', 'auto'];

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
