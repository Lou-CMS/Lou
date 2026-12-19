<?php

declare(strict_types=1);

namespace Lou\Http;

use Lou\App;
use Lou\Build\Maintenance;

/**
 * Entry point used by public/<endpoint_dir>/maintenance.php. Visitors never reach it: the maintenance page itself
 * is static (see Build\Maintenance). Only people signed in to the admin open it, through the site link in the
 * admin's top bar: for a valid signed link (?pass=…) it sets the cookie that the web server's rule lets through,
 * then goes to the home page. People without an account open it through a bypass link (?link=…), which works the
 * same way until an admin revokes it.
 */
final class MaintenanceEndpoint
{
    public function __construct(private readonly App $app, private readonly ?int $now = null)
    {
    }

    public static function run(string $root): void
    {
        \Lou\Problems\ErrorHandler::install($root, 'maintenance');
        try {
            $app = new App($root);
            $https = in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true) || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
            (new self($app))->handle($_GET, $https)->send();
        } catch (\Throwable $e) {
            (new \Lou\Problems\ProblemLog($root))->exception('maintenance', $e);
            Response::redirect('/')->send();
        }
    }

    /** @param array<string, mixed> $query */
    public function handle(array $query, bool $https): Response
    {
        $m = new Maintenance($this->app, $this->now);
        $m->heal();
        $state = $m->state();
        // a bypass link (Admin → Maintenance mode) for people without an account: it doesn't expire, so it may be
        // opened while the site is up too; then it just goes home
        $link = $m->linkId(is_string($query['link'] ?? null) ? $query['link'] : '');
        if ($link !== null) {
            $m->markUsed($link);
            if (!$state['on']) {
                return Response::redirect('/');
            }
            $now = $this->now ?? time();
            return self::cookie($m->linkCookie($link), $state['until'] ?? $now + Maintenance::LINK_COOKIE_TTL, $https);
        }
        $exp = $m->passExpiry(is_string($query['pass'] ?? null) ? $query['pass'] : '');
        if ($exp === null || !$state['on']) {
            return Response::redirect('/');
        }
        return self::cookie($state['key'], $exp, $https);
    }

    private static function cookie(string $value, int $expires, bool $https): Response
    {
        return new Response(303, '', ['Location' => '/', 'Set-Cookie' => Maintenance::COOKIE . '=' . $value
            . '; Expires=' . gmdate('D, d M Y H:i:s', $expires) . ' GMT; Path=/; HttpOnly; SameSite=Lax' . ($https ? '; Secure' : '')]);
    }
}
