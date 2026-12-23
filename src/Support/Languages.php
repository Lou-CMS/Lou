<?php

declare(strict_types=1);

namespace Lou\Support;

/** What a language calls itself, for language tabs: "hu" → "Magyar". Codes not listed show as "XX". */
final class Languages
{
    private const NATIVE = [
        'bg' => 'Български', 'ca' => 'Català', 'cs' => 'Čeština', 'da' => 'Dansk', 'de' => 'Deutsch', 'el' => 'Ελληνικά',
        'en' => 'English', 'es' => 'Español', 'et' => 'Eesti', 'fi' => 'Suomi', 'fr' => 'Français', 'ga' => 'Gaeilge',
        'hr' => 'Hrvatski', 'hu' => 'Magyar', 'is' => 'Íslenska', 'it' => 'Italiano', 'ja' => '日本語', 'ko' => '한국어',
        'lt' => 'Lietuvių', 'lv' => 'Latviešu', 'nl' => 'Nederlands', 'no' => 'Norsk', 'pl' => 'Polski', 'pt' => 'Português',
        'ro' => 'Română', 'ru' => 'Русский', 'sk' => 'Slovenčina', 'sl' => 'Slovenščina', 'sr' => 'Српски', 'sv' => 'Svenska',
        'tr' => 'Türkçe', 'uk' => 'Українська', 'zh' => '中文',
    ];

    public static function native(string $code): string
    {
        return self::NATIVE[$code] ?? strtoupper($code);
    }
}
