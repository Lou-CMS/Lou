<?php

declare(strict_types=1);

namespace Lou\Admin;

use Lou\App;

/**
 * The admin in Lou Desktop (App::isDesktop(), `'profile' => 'desktop'` in .env.php).
 *
 * The desktop app runs the admin on the user's own computer, for one person, behind its own gate (a local address
 * that only the app's window can open). So there is no login screen: every request is the one desktop account, an
 * administrator whose password nobody knows. Screens that only make sense on a server with visitors and other people
 * (users, two-step login, the admin's address, maintenance, MCP over HTTP, Lou updates, shared preview links, email,
 * spam protection) don't exist: their routes answer 404 and the menu leaves them out.
 *
 * Endpoint::run() only serves a desktop admin from PHP's built-in server on a loopback address (the app's own), so a
 * server install that is switched to the desktop profile by mistake doesn't open its admin to everyone.
 */
final class Desktop
{
    /** The one account of a desktop site. */
    public const USER = 'desktop';

    /** Admin routes (the r value) that don't exist on desktop. */
    public const SERVER_ONLY = [
        // signing in and accounts
        'login', 'forgot', 'welcome', 'login-code', 'logout', 'password',
        'totp-start', 'totp-enable', 'totp-disable', 'totp-recovery',
        'users', 'user', 'user-invite', 'user-update', 'user-link', 'user-signout', 'user-remove', 'user-2fa-reset',
        // Security: the admin's address, Cloudflare Access, login protection, two-step login, the site's headers
        'security', 'security-2fa', 'security-permissions', 'admin-url', 'admin-access', 'security-login', 'security-unblock',
        // assistants over HTTP (the desktop app has its own local MCP)
        'assistants', 'token-add', 'token-revoke', 'authorize', 'oauth-revoke', 'oauth-client-add',
        'oauth-client-redirect', 'oauth-client-delete', 'mcp', 'mcp-switch', 'mcp-settings',
        // the live site is static files on someone else's host: nothing to take down, no PHP for the admin bar
        'maintenance', 'admin-bar', 'endpoint-dir',
        // Lou itself is updated with the app
        'updates', 'update-check', 'update-auto', 'update', 'update-back', 'update-upload', 'update-unsigned', 'update-email',
        // secret preview links need a server to open them
        'share', 'share-links', 'revoke',
        // email and the built-in spam check run in PHP on a server
        'email', 'mail-settings', 'mail-test', 'health-reporting', 'spam-protection', 'spam-keys',
    ];

    public static function hides(App $app, string $route): bool
    {
        return $app->isDesktop() && in_array($route, self::SERVER_ONLY, true);
    }

    /**
     * Whether this PHP process may serve a desktop admin: PHP's built-in server (the app starts it) answering a
     * request from this computer.
     */
    public static function hostAllowed(string $sapi, string $remoteAddr): bool
    {
        return $sapi === 'cli-server' && in_array($remoteAddr, ['127.0.0.1', '::1'], true);
    }

    /**
     * Signs the session in as the desktop account (creating the account the first time, with a random password that
     * is thrown away). The window stays open for days, so there is no idle or absolute timeout.
     */
    public static function signIn(SessionStore $session, Users $users, int $now): void
    {
        if ($users->get(self::USER) === null) {
            $users->add(self::USER, bin2hex(random_bytes(32)), 'admin');
        }
        $sv = $users->sessionVersion(self::USER);
        if ($session->get('user') !== self::USER || (int) $session->get('sv', -1) !== $sv) {
            $session->regenerate();
            $session->set('user', self::USER);
            $session->set('role', 'admin');
            $session->set('sv', $sv);
            $session->set('csrf', bin2hex(random_bytes(32)));
        }
        $session->set('started', $now);
        $session->set('seen', $now);
    }
}
