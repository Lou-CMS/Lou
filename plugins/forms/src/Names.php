<?php

declare(strict_types=1);

namespace Lou\Plugin\Forms;

/** What the admin calls things that only have an id or a status code. */
final class Names
{
    /** A form's or field's id as words: "quote-request" → "Quote request". */
    public static function words(string $id): string
    {
        $s = trim((string) preg_replace('/[-_\s]+/', ' ', $id));
        return $s === '' ? $id : mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    /**
     * What went wrong after a submission was stored, from its results (JSON), in English for $t().
     * The message itself is always kept, so this only says which step didn't work.
     */
    public static function problem(string $results): string
    {
        $failed = [];
        foreach ((array) json_decode($results, true) as $r) {
            if (is_array($r) && !($r['ok'] ?? true)) {
                $failed[(string) ($r['action'] ?? '')] = true;
            }
        }
        return match (array_keys($failed)) {
            ['email']     => 'Email not sent',
            ['subscribe'] => 'Not added to the newsletter',
            default       => 'Not everything was sent',
        };
    }

    /** One line of a submission, shown under the sender: the message if the form has one, else the first other field. */
    public static function preview(array $data): string
    {
        $text = is_scalar($data['message'] ?? null) ? (string) $data['message'] : '';
        if ($text === '') {
            foreach ($data as $k => $v) {
                if (!in_array($k, ['name', 'email'], true) && is_scalar($v) && trim((string) $v) !== '') {
                    $text = (string) $v;
                    break;
                }
            }
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($text) > 140 ? rtrim(mb_substr($text, 0, 139)) . '…' : $text;
    }
}
