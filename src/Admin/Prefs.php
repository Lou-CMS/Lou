<?php

declare(strict_types=1);

namespace Lou\Admin;

use Lou\Support\Html;

/**
 * One admin user's preferences, stored with the user in var/users.json under "prefs".
 * An empty value means "the default": the site's admin language, the browser's time zone,
 * the language's usual date format, the site's default content language, the device's light or dark setting, the Blue colour theme,
 * the admin bar shown on the live site (when the site has it on; 'off' hides it for this user).
 */
final class Prefs
{
    /** Date and time formats: [date pattern, time pattern]. admin.js understands the same tokens (Y m d H i g A). */
    public const DATE_FORMATS = [
        'iso' => ['Y-m-d', 'H:i'],
        'hu'  => ['Y. m. d.', 'H:i'],
        'eu'  => ['d.m.Y', 'H:i'],
        'uk'  => ['d/m/Y', 'H:i'],
        'us'  => ['m/d/Y', 'g:i A'],
    ];

    /** The usual format per admin language when the user picks none. */
    private const LANGUAGE_FORMATS = ['en' => 'iso', 'hu' => 'hu'];

    public const START_PAGES = ['dashboard', 'pages', 'review'];

    /** Admin colour themes. Empty follows the device (prefers-color-scheme in admin.css). */
    public const THEMES = ['light', 'dark'];

    /** Admin colour themes besides the default Blue (data-accent blocks in admin.css). Each works in light and dark. */
    public const ACCENTS = ['teal', 'purple', 'graphite'];

    public function __construct(
        public readonly string $lang = '',
        public readonly string $timezone = '',
        public readonly string $dateFormat = '',
        public readonly string $editLang = '',
        public readonly string $startPage = '',
        public readonly string $theme = '',
        public readonly string $accent = '',
        public readonly string $adminBar = '',
    ) {
    }

    /** From stored values; anything unknown falls back to the default, so a bad file never breaks the admin. */
    public static function fromArray(array $a): self
    {
        $s = static fn (string $k): string => is_string($a[$k] ?? null) ? $a[$k] : '';
        return new self(
            isset(I18n::LANGUAGES[$s('lang')]) ? $s('lang') : '',
            self::validTimezone($s('timezone')) ? $s('timezone') : '',
            isset(self::DATE_FORMATS[$s('date_format')]) ? $s('date_format') : '',
            preg_match('/^[a-z]{2,3}(-[a-z0-9]+)?$/', $s('edit_lang')) ? $s('edit_lang') : '',
            in_array($s('start_page'), self::START_PAGES, true) ? $s('start_page') : '',
            in_array($s('theme'), self::THEMES, true) ? $s('theme') : '',
            in_array($s('accent'), self::ACCENTS, true) ? $s('accent') : '',
            $s('admin_bar') === 'off' ? 'off' : '',
        );
    }

    /** @return array<string, string> only the values that differ from the default */
    public function toArray(): array
    {
        return array_filter([
            'lang' => $this->lang, 'timezone' => $this->timezone, 'date_format' => $this->dateFormat,
            'edit_lang' => $this->editLang, 'start_page' => $this->startPage, 'theme' => $this->theme,
            'accent' => $this->accent, 'admin_bar' => $this->adminBar,
        ], static fn (string $v): bool => $v !== '');
    }

    public static function validTimezone(string $tz): bool
    {
        return $tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true);
    }

    /** @return array{0: string, 1: string} the [date, time] patterns for this user in the given admin language */
    public function patterns(string $uiLang): array
    {
        return self::DATE_FORMATS[$this->dateFormat !== '' ? $this->dateFormat : (self::LANGUAGE_FORMATS[$uiLang] ?? 'iso')];
    }

    /** Month names for dates in words. JS has its own (Intl); PHP's intl extension may be missing. */
    private const MONTHS = [
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        'hu' => ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'],
    ];

    /**
     * A time in words: "today at 17:05", "yesterday at 9:10", "18 December at 12:00", and "18 December 2025" in another year.
     * Lower case, because it often stands inside a sentence; admin.css capitalises it at the start of a table cell.
     * admin.js words() says the same for people without a time zone in their profile.
     */
    private function words(\DateTimeImmutable $d, \DateTimeImmutable $now, bool $dateOnly, I18n $t): string
    {
        $time = $d->format($this->patterns($t->lang)[1]);
        $days = (int) $now->setTime(0, 0)->diff($d->setTime(0, 0))->format('%r%a');
        if (abs($days) <= 1) {
            return $dateOnly ? $t->plain([-1 => 'yesterday', 0 => 'today', 1 => 'tomorrow'][$days])
                : $t->plain([-1 => 'yesterday at {time}', 0 => 'today at {time}', 1 => 'tomorrow at {time}'][$days], ['time' => $time]);
        }
        $vars = ['day' => $d->format('j'), 'month' => (self::MONTHS[$t->lang] ?? self::MONTHS['en'])[(int) $d->format('n') - 1], 'year' => $d->format('Y'), 'time' => $time];
        return match (true) {
            $d->format('Y') !== $now->format('Y') => $t->plain('{day} {month} {year}', $vars),
            $dateOnly                             => $t->plain('{day} {month}', $vars),
            default                               => $t->plain('{day} {month} at {time}', $vars),
        };
    }

    /**
     * A timestamp as <time>. With a time zone set, it is rendered in that zone and admin.js leaves it alone
     * (data-fixed). Without one, it is rendered in UTC and admin.js shows it in the browser's own time zone.
     * The full date and the UTC time are always in
     * the tooltip. Without a date format picked under Profile, the text is in words (words()). Takes an ISO date, a SQLite "Y-m-d H:i:s" (UTC) or a Unix time.
     */
    public function stamp(string|int|null $at, bool $dateOnly, I18n $t, ?int $now = null): string
    {
        if ($at === null || $at === '') {
            return '';
        }
        try {
            $d = is_int($at) ? new \DateTimeImmutable("@$at") : new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return Html::escape((string) $at);
        }
        $utc = $d->setTimezone(new \DateTimeZone('UTC'));
        [$date, $time] = $this->patterns($t->lang);
        $pattern = $dateOnly ? $date : "$date $time";
        $attrs = ' datetime="' . $utc->format('Y-m-d\\TH:i:s\\Z') . '"' . ($dateOnly ? ' data-date' : '');
        if ($this->timezone !== '') {
            $local = $utc->setTimezone(new \DateTimeZone($this->timezone));
            $full = $local->format("$date $time");
            $text = $this->dateFormat !== '' ? $local->format($pattern)
                : $this->words($local, (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone($local->getTimezone()), $dateOnly, $t);
            return '<time' . $attrs . ' data-fixed title="' . Html::escape($full . ' (' . $utc->format('Y-m-d H:i') . ' UTC)') . '">' . Html::escape($text) . '</time>';
        }
        return '<time' . $attrs . '>' . Html::escape($utc->format($pattern)) . ($dateOnly ? '' : ' UTC') . '</time>';
    }

    /**
     * A date (or date and time) that somebody typed into a field, such as a news item's date. It means the same day
     * everywhere, so no time zone is applied, and it never reads "today": "18 December", "18 December 2025".
     */
    public function fieldDate(string $value, I18n $t, ?int $now = null): string
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2}))?/', $value, $m) || !($d = date_create_immutable($m[1] . ' ' . ($m[2] ?? '00:00') . ' UTC'))) {
            return Html::escape($value);
        }
        [$date, $time] = $this->patterns($t->lang);
        $full = $d->format(isset($m[2]) ? "$date $time" : $date);
        $vars = ['day' => $d->format('j'), 'month' => (self::MONTHS[$t->lang] ?? self::MONTHS['en'])[(int) $d->format('n') - 1], 'year' => $d->format('Y'), 'time' => $d->format($time)];
        $text = match (true) {
            $this->dateFormat !== ''                             => $full,
            $d->format('Y') !== gmdate('Y', $now ?? time())      => $t->plain('{day} {month} {year}', $vars),
            isset($m[2])                                         => $t->plain('{day} {month} at {time}', $vars),
            default                                              => $t->plain('{day} {month}', $vars),
        };
        return '<time datetime="' . $m[1] . (isset($m[2]) ? 'T' . $m[2] : '') . '" data-fixed title="' . Html::escape($full) . '">' . Html::escape($text) . '</time>';
    }
}
