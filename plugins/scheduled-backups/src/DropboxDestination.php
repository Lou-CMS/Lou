<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/**
 * Dropbox, for an app that only sees its own folder ("App folder" access) with the files.content.write permission.
 *
 * Connecting (PKCE without a redirect): the person opens authorizeUrl(), allows it, and pastes the code Dropbox shows.
 * There is no app secret, and the app key isn't one. What is stored is a refresh token.
 */
final class DropboxDestination implements Destination
{
    /** Sent in parts, so any size works with little memory. */
    private const PART = 8 * 1048576;

    private ?string $token = null;

    public function __construct(
        private readonly Http $http,
        private readonly string $appKey,
        private readonly string $refreshToken,
        private readonly string $folder,
    ) {
    }

    public static function verifier(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function authorizeUrl(string $appKey, string $verifier): string
    {
        return 'https://www.dropbox.com/oauth2/authorize?' . http_build_query(['client_id' => $appKey, 'response_type' => 'code', 'token_access_type' => 'offline',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256']);
    }

    /** The code the person pasted → a refresh token. */
    public static function connect(Http $http, string $appKey, string $verifier, string $code): string
    {
        $r = $http->request('POST', 'https://api.dropboxapi.com/oauth2/token', ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $appKey, 'code_verifier' => $verifier]));
        $token = self::json($r)['refresh_token'] ?? null;
        if ($r['status'] !== 200 || !is_string($token)) {
            throw new SendError('Dropbox did not accept the code. Codes work once and for a few minutes: open the Dropbox page again for a new one.');
        }
        return $token;
    }

    public function send(string $file, string $name): string
    {
        $path = '/' . $this->folder . '/' . $name;
        $in = fopen($file, 'rb');
        if ($in === false) {
            throw new SendError('The backup file could not be read.');
        }
        try {
            $session = $this->content('upload_session/start', ['close' => false], '')['session_id'] ?? '';
            $sent = 0;
            while (($part = (string) stream_get_contents($in, self::PART)) !== '') {
                $this->content('upload_session/append_v2', ['cursor' => ['session_id' => $session, 'offset' => $sent], 'close' => false], $part);
                $sent += strlen($part);
            }
            $done = $this->content('upload_session/finish', ['cursor' => ['session_id' => $session, 'offset' => $sent],
                'commit' => ['path' => $path, 'mode' => 'overwrite', 'mute' => true]], '');
        } finally {
            fclose($in);
        }
        return (string) ($done['id'] ?? $path);
    }

    public function delete(string $ref): void
    {
        $r = $this->http->request('POST', 'https://api.dropboxapi.com/2/files/delete_v2',
            ['Authorization' => 'Bearer ' . $this->token(), 'Content-Type' => 'application/json'], (string) json_encode(['path' => $ref]));
        if ($r['status'] !== 200 && !str_contains((string) (self::json($r)['error_summary'] ?? ''), 'not_found')) {
            throw self::refused($r);
        }
    }

    /** @param array<string, mixed> $arg @return array<string, mixed> */
    private function content(string $call, array $arg, string $body): array
    {
        $r = $this->http->request('POST', "https://content.dropboxapi.com/2/files/$call",
            ['Authorization' => 'Bearer ' . $this->token(), 'Dropbox-API-Arg' => (string) json_encode($arg), 'Content-Type' => 'application/octet-stream'], $body);
        if ($r['status'] !== 200) {
            throw self::refused($r);
        }
        return self::json($r);
    }

    private function token(): string
    {
        if ($this->token === null) {
            $r = $this->http->request('POST', 'https://api.dropboxapi.com/oauth2/token', ['Content-Type' => 'application/x-www-form-urlencoded'],
                http_build_query(['grant_type' => 'refresh_token', 'refresh_token' => $this->refreshToken, 'client_id' => $this->appKey]));
            $token = self::json($r)['access_token'] ?? null;
            if ($r['status'] !== 200 || !is_string($token)) {
                throw $r['status'] >= 500 ? self::refused($r) : new SendError('{service} no longer accepts the connection. Connect it again.', [], ['service' => 'Dropbox']);
            }
            $this->token = $token;
        }
        return $this->token;
    }

    /** @param array{status: int, body: string} $r @return array<string, mixed> */
    private static function json(array $r): array
    {
        $a = json_decode($r['body'], true);
        return is_array($a) ? $a : [];
    }

    /** @param array{status: int, body: string} $r */
    private static function refused(array $r): SendError
    {
        $why = (string) (self::json($r)['error_summary'] ?? '');
        return match (true) {
            str_contains($why, 'insufficient_space') => new SendError('The storage is full.'),
            str_contains($why, 'missing_scope') || str_contains($r['body'], 'files.content.write') => new SendError('The Dropbox app needs the files.content.write permission. Tick it under Permissions in the Dropbox App Console, then connect again.'),
            $r['status'] === 401 => new SendError('{service} no longer accepts the connection. Connect it again.', [], ['service' => 'Dropbox']),
            default => new SendError('{service} refused the request ({code}).', [], ['service' => 'Dropbox', 'code' => $why !== '' ? mb_substr($why, 0, 80) : 'HTTP ' . $r['status']]),
        };
    }
}
