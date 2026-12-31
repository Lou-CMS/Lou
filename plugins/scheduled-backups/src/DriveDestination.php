<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/**
 * Google Drive with the drive.file permission: Lou can only see and delete files it made itself.
 *
 * Connecting (the "TVs and limited input devices" flow, so no redirect address has to be registered for every site):
 * start() gives a short code, the person types it at google.com/device, and connect() then gets a refresh token.
 */
final class DriveDestination implements Destination
{
    /** Sent in parts (a multiple of 256 KB, as Google asks), so any size works with little memory. */
    private const PART = 8 * 1048576;

    private ?string $token = null;

    /**
     * @param string $folderId the folder made for the copies, '' before the first one
     * @param callable(string): void $keepFolder remembers a new folder's id
     */
    public function __construct(
        private readonly Http $http,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken,
        private string $folderId,
        private readonly string $folderName,
        private readonly mixed $keepFolder,
    ) {
    }

    /** @return array{device_code: string, user_code: string, url: string, until: int} */
    public static function start(Http $http, string $clientId): array
    {
        $r = $http->request('POST', 'https://oauth2.googleapis.com/device/code', ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query(['client_id' => $clientId, 'scope' => 'https://www.googleapis.com/auth/drive.file']));
        $a = self::json($r);
        if ($r['status'] !== 200 || !is_string($a['device_code'] ?? null) || !is_string($a['user_code'] ?? null)) {
            throw new SendError('Google does not know this client ID. It must be of the type “TVs and Limited Input devices”.');
        }
        $url = (string) ($a['verification_url'] ?? '');
        return ['device_code' => $a['device_code'], 'user_code' => $a['user_code'],
            'url' => str_starts_with($url, 'https://') ? $url : 'https://www.google.com/device', 'until' => time() + (int) ($a['expires_in'] ?? 1800)];
    }

    /** After the person allowed it: a refresh token, or null while Google is still waiting for them. */
    public static function connect(Http $http, string $clientId, string $clientSecret, string $deviceCode): ?string
    {
        $r = $http->request('POST', 'https://oauth2.googleapis.com/token', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query(['client_id' => $clientId,
            'client_secret' => $clientSecret, 'device_code' => $deviceCode, 'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code']));
        $a = self::json($r);
        if (is_string($a['refresh_token'] ?? null)) {
            return $a['refresh_token'];
        }
        return match ($a['error'] ?? '') {
            'authorization_pending', 'slow_down' => null,
            'access_denied'  => throw new SendError('Access was refused on the Google page.'),
            'expired_token'  => throw new SendError('The code ran out. Start again for a new one.'),
            'invalid_client' => throw new SendError('Google does not accept the client secret.'),
            default          => throw self::refused($r),
        };
    }

    public function send(string $file, string $name): string
    {
        $size = (int) filesize($file);
        $start = $this->begin($name, $size);
        if ($start['status'] === 404) {   // someone deleted the folder in Drive
            $this->folderId = '';
            $start = $this->begin($name, $size);
        }
        $to = $start['headers']['location'] ?? '';
        if ($start['status'] !== 200 || !str_starts_with($to, 'https://www.googleapis.com/')) {
            throw self::refused($start);
        }
        $in = fopen($file, 'rb');
        if ($in === false) {
            throw new SendError('The backup file could not be read.');
        }
        try {
            $sent = 0;
            do {
                $part = (string) stream_get_contents($in, self::PART);
                $last = $sent + strlen($part) >= $size;
                $r = $this->http->request('PUT', $to, ['Content-Range' => "bytes $sent-" . ($sent + strlen($part) - 1) . "/$size"], $part);
                $sent += strlen($part);
                if ($r['status'] !== ($last ? 200 : 308) && !($last && $r['status'] === 201)) {
                    throw self::refused($r);
                }
            } while (!$last && $part !== '');
        } finally {
            fclose($in);
        }
        $id = self::json($r)['id'] ?? null;
        return is_string($id) ? $id : throw self::refused($r);
    }

    public function delete(string $ref): void
    {
        $r = $this->http->request('DELETE', 'https://www.googleapis.com/drive/v3/files/' . rawurlencode($ref), $this->auth());
        if (!in_array($r['status'], [200, 204, 404], true)) {
            throw self::refused($r);
        }
    }

    /** @return array{status: int, headers: array<string, string>, body: string} */
    private function begin(string $name, int $size): array
    {
        return $this->http->request('POST', 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id', $this->auth() + [
            'Content-Type' => 'application/json; charset=UTF-8', 'X-Upload-Content-Type' => 'application/zip', 'X-Upload-Content-Length' => (string) $size,
        ], (string) json_encode(['name' => $name, 'parents' => [$this->folder()]]));
    }

    private function folder(): string
    {
        if ($this->folderId === '') {
            $r = $this->http->request('POST', 'https://www.googleapis.com/drive/v3/files?fields=id', $this->auth() + ['Content-Type' => 'application/json; charset=UTF-8'],
                (string) json_encode(['name' => $this->folderName, 'mimeType' => 'application/vnd.google-apps.folder'], JSON_UNESCAPED_UNICODE));
            $id = self::json($r)['id'] ?? null;
            if ($r['status'] !== 200 || !is_string($id)) {
                throw self::refused($r);
            }
            $this->folderId = $id;
            ($this->keepFolder)($id);
        }
        return $this->folderId;
    }

    /** @return array<string, string> */
    private function auth(): array
    {
        if ($this->token === null) {
            $r = $this->http->request('POST', 'https://oauth2.googleapis.com/token', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query([
                'client_id' => $this->clientId, 'client_secret' => $this->clientSecret, 'refresh_token' => $this->refreshToken, 'grant_type' => 'refresh_token']));
            $token = self::json($r)['access_token'] ?? null;
            if ($r['status'] !== 200 || !is_string($token)) {
                throw $r['status'] >= 500 ? self::refused($r) : new SendError('{service} no longer accepts the connection. Connect it again.', [], ['service' => 'Google Drive']);
            }
            $this->token = $token;
        }
        return ['Authorization' => 'Bearer ' . $this->token];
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
        $error = self::json($r)['error'] ?? '';
        $reason = is_array($error) ? (string) ($error['errors'][0]['reason'] ?? $error['status'] ?? '') : (string) $error;
        return match (true) {
            $reason === 'storageQuotaExceeded' => new SendError('The storage is full.'),
            $reason === 'accessNotConfigured'  => new SendError('The Google Drive API is not switched on in the Google Cloud project of this client ID.'),
            $r['status'] === 401               => new SendError('{service} no longer accepts the connection. Connect it again.', [], ['service' => 'Google Drive']),
            default => new SendError('{service} refused the request ({code}).', [], ['service' => 'Google Drive', 'code' => $reason !== '' ? mb_substr($reason, 0, 80) : 'HTTP ' . $r['status']]),
        };
    }
}
