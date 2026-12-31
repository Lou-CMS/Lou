<?php

declare(strict_types=1);

namespace Lou\Setup;

use Lou\Admin\I18n;
use Lou\App;
use Lou\Env;
use Lou\Http\CurlHttpClient;
use Lou\Integrations;
use Lou\Mail\Message;
use Lou\Plugin\Manager;
use Lou\Plugin\Plugins;
use Lou\Problems\ProblemLog;
use Lou\Support\Fs;

/**
 * The email about a new Lou release (Dashboard → Updates → Update emails): one per version, to one address, off until
 * an administrator enters it (`update_email` in var/settings.json).
 *
 * With an address set, the daily check (Updater::autoCheck()) also runs without an admin around: after form posts and
 * assistants' requests, where PHP can send the response first, and from cron (`php lou update --notify`).
 *
 * Installs that follow main get no emails (there would be one for every change), nor do those updated with Git.
 */
final class UpdateNotice
{
    /** After an email that could not be sent, try again this many seconds later. */
    public const RETRY = 3600;
    /** The longest part of the release text an email holds, in bytes. */
    private const MAX_NOTES = 12000;

    /** The address new versions are emailed to, '' = off. */
    public static function address(App $app): string
    {
        $email = trim(is_string($app->config['update_email'] ?? null) ? $app->config['update_email'] : '');
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /**
     * After an admin page or an assistant's request: check if that's due and the response can be sent first, then send
     * what is due. After a visitor's request ($visitor) nothing runs that they would have to wait for. Never throws.
     */
    public static function afterResponse(string $root, bool $visitor = false): void
    {
        try {
            $app = new App($root);
            if (self::address($app) === '' || $app->isDesktop()) {
                return;
            }
            $finish = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request'
                : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : null);
            if ($finish !== null) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
                if (function_exists('ignore_user_abort')) {   // some hosts block it
                    ignore_user_abort(true);
                }
                $finish();   // false when it was called before in this request: the response is out then too
            } elseif ($visitor) {
                return;
            }
            $updater = new Updater($app, new CurlHttpClient(15, true));
            if ($finish !== null && $updater->autoCheck(time()) !== null) {
                self::fetchPluginList($app);
            }
            self::sendDue($app, $updater);
        } catch (\Throwable $e) {
            (new ProblemLog($root))->exception('updates', $e);
        }
    }

    /** The plugin list goes with the daily check, as when the admin asks for it (UpdateRoutes): one check a day does both. */
    private static function fetchPluginList(App $app): void
    {
        try {
            if (Plugins::of($app)->installed()) {
                (new Manager($app, new CurlHttpClient(15, true)))->index()->fetch();
            }
        } catch (\Throwable) {
            // offline or GitHub is down: the last list stays
        }
    }

    /** Sends the email if the last check found a version it was not sent for yet. @return bool whether one was sent */
    public static function sendDue(App $app, Updater $updater, ?Integrations $integrations = null, ?int $now = null): bool
    {
        $to = self::address($app);
        $now ??= time();
        if ($to === '' || $app->isDesktop() || $updater->channel() === 'main' || !$updater->available()) {
            return false;
        }
        $check = (array) $updater->lastCheck();
        $version = (string) ($check['version'] ?? '');
        if (!self::due($app, $to, $version, $now)) {
            return false;
        }
        // one request at a time, or two at the same moment would both send it
        Fs::ensureDir($app->varDir);
        $lock = fopen($app->varDir . '/update-email.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return false;
        }
        try {
            if (!self::due($app, $to, $version, $now)) {
                return false;
            }
            // noted before sending: if that can't be written, no email goes out rather than one per request
            Fs::writeJson(self::file($app), ['tried' => $now] + self::state($app));
            [$subject, $text] = self::email($app, $check);
            try {
                ($integrations ?? new Integrations($app, Env::load($app)))->mailer()->send(new Message([$to], $subject, $text));
            } catch (\Throwable $e) {
                (new ProblemLog($app->root, $now))->record('update-email-failed', 'updates', $e->getMessage());
                return false;
            }
            Fs::writeJson(self::file($app), ['version' => $version, 'to' => $to, 'sent' => $now]);
            return true;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** When the last email was sent, 0 when none was. */
    public static function lastSent(App $app): int
    {
        return (int) (self::state($app)['sent'] ?? 0);
    }

    /** Whether a release's text says it fixes security problems: a "Security" heading or a "- Security: …" line. */
    public static function fixesSecurity(string $notes): bool
    {
        return preg_match('/^(?:#{2,4}[ \t]*Security[ \t]*\r?$|[-*][ \t]+\**Security\**:)/mi', $notes) === 1;
    }

    /**
     * The email, in the site's admin language. It never holds the admin's address, like Reporter's emails.
     * @param array<string, mixed> $check Updater::lastCheck()
     * @return array{0: string, 1: string} subject and text
     */
    public static function email(App $app, array $check): array
    {
        $lang = (string) ($app->config['admin_language'] ?? '');
        $t = I18n::load(isset(I18n::LANGUAGES[$lang]) ? $lang : 'en');
        $site = (string) $app->config['name'];
        $version = (string) $check['version'];
        $notes = trim((string) preg_replace('/[^\P{C}\n\t]/u', '', (string) ($check['notes'] ?? '')));
        $security = self::fixesSecurity($notes);
        $subject = "[$site] " . ($security ? $t->plain('Lou {version} is available, with security fixes', ['version' => $version])
            : $t->plain('Lou {version} is available', ['version' => $version]));
        $lines = [
            $t->plain('Lou {version} is out. {site} ({url}) runs {current}.', ['version' => $version, 'site' => $site, 'url' => $app->siteUrl(), 'current' => App::VERSION]),
            ...($security ? [$t->plain('It fixes security problems, so update soon.')] : []),
            '',
            $t->plain('To update, sign in to the admin and open Dashboard → Updates.'),
            '',
        ];
        if ($notes !== '') {
            array_push($lines, $t->plain('What’s new'), '', $notes, '');
        }
        array_push($lines, (string) ($check['page'] ?? ''), '',
            $t->plain('You get this email because an administrator entered your address under Dashboard → Updates → Update emails. Lou sends one email per new version.'));
        return [$subject, implode("\n", $lines)];
    }

    /** The release text as Updater::check() keeps it: not longer than an email should be, cut at a line. */
    public static function notes(mixed $body): string
    {
        $text = is_string($body) ? trim(str_replace("\r", '', mb_scrub($body, 'UTF-8'))) : '';
        if (strlen($text) <= self::MAX_NOTES) {
            return $text;
        }
        $cut = mb_strcut($text, 0, self::MAX_NOTES, 'UTF-8');
        $line = strrpos($cut, "\n");
        return rtrim($line === false ? $cut : substr($cut, 0, $line)) . "\n…";
    }

    private static function due(App $app, string $to, string $version, int $now): bool
    {
        $state = self::state($app);
        if ($version === '' || $now - (int) ($state['tried'] ?? 0) < self::RETRY) {
            return false;
        }
        // just installed: the request that swapped the code in still runs the old one
        $updated = $app->varDir . '/updated.json';
        if (is_file($updated) && (Fs::readJson($updated)['to'] ?? '') === $version) {
            return false;
        }
        return ($state['version'] ?? '') !== $version || ($state['to'] ?? '') !== $to;
    }

    /** @return array<string, mixed> version, to and sent of the last email; tried: when sending one last started and didn't finish */
    private static function state(App $app): array
    {
        return is_file(self::file($app)) ? Fs::readJson(self::file($app)) : [];
    }

    private static function file(App $app): string
    {
        return $app->varDir . '/update-email.json';
    }
}
