<?php

declare(strict_types=1);

namespace Lou\Admin;

use Lou\App;
use Lou\Build\ErrorPages;
use Lou\Db\Database;
use Lou\Http\Request;
use Lou\Http\Response;
use Lou\Problems\DiskFull;

/** Entry point used by public/<endpoint_dir>/admin.php (and by oauth.php for an assistant's sign-in). */
final class Endpoint
{
    /** Title and text of diskFull(), by admin language (I18n::LANGUAGES). */
    private const DISK_FULL = [
        'en' => ['The server’s disk is full', 'The admin can’t open until there is some free space. Free up space on the server, or ask your hosting company for more, then reload this page. Visitors can still see the site.'],
        'hu' => ['Megtelt a szerver tárhelye', 'Az admin addig nem nyílik meg, amíg nincs egy kis szabad hely. Szabadíts fel helyet a szerveren, vagy kérj többet a tárhelyszolgáltatódtól, majd töltsd újra ezt az oldalt. A látogatók továbbra is látják az oldalt.'],
    ];

    /** @param bool $oauthFlow true when oauth.php shows the sign-in and consent screens (see AdminApp) */
    public static function run(string $root, bool $oauthFlow = false): void
    {
        $app = null;
        \Lou\Problems\ErrorHandler::install($root, 'admin');
        try {
            $app = new App($root);
            if ($app->isDesktop() && !Desktop::hostAllowed(PHP_SAPI, (string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
                // a desktop admin has no login: only Lou Desktop's own local server may run it (see Desktop)
                ErrorPages::response($app, 404)->send();
                return;
            }
            // also true when the site address is https:// but TLS ends at a proxy or CDN in front of PHP, so the
            // cookie is Secure (and __Host-) there as well. (X-Forwarded-Proto is not trusted: a visitor can send it.)
            $https = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
                || ($app->baseUrlConfigured() && str_starts_with(strtolower((string) $app->config['base_url']), 'https://'));
            $session = new NativeSession($app->varDir . '/sessions', $https);
            $admin = new AdminApp($app, new Database($app->databaseFile()), $session, null, $oauthFlow);
            $admin->handle(Request::fromGlobals())->send();
            self::after($app, $root);
        } catch (\Throwable $e) {
            (new \Lou\Problems\ProblemLog($root))->exception('admin', $e);
            if ($app !== null && !$oauthFlow && DiskFull::is($e, $root) && ($page = self::diskFull($app, Request::fromGlobals())) !== null) {
                $page->send();
                return;
            }
            // the site's 500 page (details go to the problem log, Dashboard → Site health)
            ($app !== null ? ErrorPages::response($app, 500)
                : Response::html(500, '<!doctype html><title>Error</title><p>Something went wrong. Please try again in a few minutes.</p>'))->send();
        }
    }

    /**
     * What the admin shows while the server's disk is full, or null when the request isn't at the admin's own address
     * (a secret one, or one on its own host), so other visitors only get the site's 500 page.
     */
    public static function diskFull(App $app, Request $req): ?Response
    {
        if ($req->path !== $app->adminPath() || !(new AdminAccess($app))->onAdminHost($req)) {
            return null;
        }
        $langs = array_keys(self::DISK_FULL);
        $want = (string) ($app->config['admin_language'] ?? '') ?: (I18n::negotiate($req->header('accept-language')) ?? 'en');
        $lang = $langs[(int) array_search($want, $langs, true)];   // English for one that isn't there
        [$title, $text] = self::DISK_FULL[$lang];
        return $req->wantsJson() ? Response::json(500, ['ok' => false, 'message' => $title])
            : Response::html(500, ErrorPages::plain($lang, 500, ['title' => $title, 'text' => $text, 'home' => ErrorPages::DEFAULTS[$lang]['home']],
                '/', (string) $app->config['name'], ErrorPages::css($app)));
    }

    /**
     * What plugins do after an admin page (Registry::afterResponse()), where the page can be sent first.
     * @param callable(): bool $finish ends the response; asked only when a plugin has something to run
     */
    public static function plugins(string $root, callable $finish): void
    {
        try {
            $plugins = \Lou\Plugin\Plugins::of(new App($root));   // read again: the request may have changed settings
            $work = $plugins->registry()->afterResponses();
            if ($work === [] || !$finish()) {
                return;
            }
        } catch (\Throwable $e) {
            (new \Lou\Problems\ProblemLog($root))->exception('plugins', $e);
            return;
        }
        foreach ($work as $id => $fn) {
            try {
                $fn($plugins->context($id));
            } catch (\Throwable $e) {
                (new \Lou\Problems\ProblemLog($root))->exception("plugin:$id", $e);
            }
        }
    }

    /**
     * After the response: previews a publish or a submit marked out of date (Previews::afterResponse), then a due
     * problem report email and the email about a new Lou version. Errors only go to the problem log.
     * A request that installed an update or a plugin leaves all of it to the next one (CodeSwap).
     */
    public static function after(App $app, string $root): void
    {
        if (\Lou\Setup\CodeSwap::happened($root)) {
            return;
        }
        try {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();   // or the person's next click waits for these builds on the session lock
            }
            Previews::afterResponse(new App($root));   // read again: the request may have changed settings (endpoint_dir)
        } catch (\Throwable $e) {
            (new \Lou\Problems\ProblemLog($root))->exception('preview', $e, 'preview-failed');
        }
        // a report email that is due (Dashboard → Site health → Reporting), after the person's page is out
        \Lou\Problems\Reporter::sendDue($root);
        // the email about a new Lou version (Dashboard → Updates → Update emails)
        \Lou\Setup\UpdateNotice::afterResponse($root);
        self::plugins($root, Response::finish(...));
    }
}
