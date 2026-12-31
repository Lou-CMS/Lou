<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

use Lou\Support\Str;

/** The kinds of places copies can go to: what each needs, and how to reach one. */
final class Places
{
    public const NAMES = ['sftp' => 'SFTP', 'ftp' => 'FTP / FTPS', 's3' => 'S3', 'webdav' => 'WebDAV', 'dropbox' => 'Dropbox', 'drive' => 'Google Drive'];

    /** Settings (var/settings.json) and secrets (secrets.json, never shown again) each kind has, besides name and keep. */
    public const FIELDS = [
        'sftp'    => ['host', 'port', 'user', 'folder'],
        'ftp'     => ['host', 'port', 'user', 'folder', 'plain'],
        's3'      => ['endpoint', 'region', 'bucket', 'folder', 'key_id'],
        'webdav'  => ['url', 'user'],
        'dropbox' => ['app_key'],
        'drive'   => ['client_id'],
    ];
    public const SECRETS = ['sftp' => ['password', 'private_key'], 'ftp' => ['password'], 's3' => ['secret_key'], 'webdav' => ['password'], 'dropbox' => [], 'drive' => ['client_secret']];

    /** Kinds that are connected by signing in to the service, after the form is saved. */
    public const SIGN_IN = ['dropbox', 'drive'];

    /** Changing one of these makes it another server or app: the accepted server key and the sign-in are asked for again. */
    private const IDENTITY = ['host', 'port', 'endpoint', 'url', 'app_key', 'client_id'];

    /** Whether copies can be sent: a sign-in kind is connected. (An unknown server fails with its own message.) */
    public static function ready(array $place, Config $config): bool
    {
        return !in_array($place['type'], self::SIGN_IN, true) || self::text($config->secrets((string) $place['id']), 'refresh_token') !== '';
    }

    public static function open(array $place, Config $config, ?Http $http = null): Destination
    {
        $http ??= new CurlHttp();
        $id = (string) $place['id'];
        $secrets = $config->secrets($id);
        $p = static fn (string $k): string => self::text($place, $k);
        $s = static fn (string $k): string => self::text($secrets, $k);
        if (!self::ready($place, $config)) {
            throw new SendError('This place is not connected yet.');
        }
        return match ($place['type']) {
            'sftp'    => new SftpDestination($p('host'), (int) $p('port'), $p('user'), $s('password'), $s('private_key'), $p('folder'), $p('server_key')),
            'ftp'     => new FtpDestination($p('host'), (int) $p('port'), $p('user'), $s('password'), $p('folder'), $p('plain') !== '1', $p('server_key')),
            's3'      => new S3Destination($http, $p('endpoint'), $p('region'), $p('bucket'), $p('folder'), $p('key_id'), $s('secret_key')),
            'webdav'  => new WebdavDestination($http, $p('url'), $p('user'), $s('password')),
            'dropbox' => new DropboxDestination($http, $p('app_key'), $s('refresh_token'), Str::slug($p('site'), 'site')),
            'drive'   => new DriveDestination($http, $p('client_id'), $s('client_secret'), $s('refresh_token'), $s('folder_id'), 'Lou backups: ' . $p('site'),
                static fn (string $folder) => $config->saveSecrets($id, ['folder_id' => $folder] + $config->secrets($id))),
        };
    }

    /** Sends a tiny file to a place and deletes it again. Throws when either fails. */
    public static function test(Destination $d, string $scratchDir): void
    {
        \Lou\Support\Fs::ensureDir($scratchDir);
        $name = 'lou-test-' . bin2hex(random_bytes(4)) . '.txt';
        $file = "$scratchDir/$name";
        \Lou\Support\Fs::write($file, "Lou sent this file to check that backups can be kept here. It can be deleted.\n");
        try {
            $d->delete($d->send($file, $name));
        } finally {
            @unlink($file);
        }
    }

    /**
     * A place from the posted form, on top of what is saved. Empty secret fields keep the saved secret.
     * @param array<string, mixed> $old the saved place ([] for a new one)
     * @param callable(string): string $in a posted field
     * @param array<string, mixed> $saved its saved secrets
     * @return array{place: array<string, mixed>, secrets: array<string, mixed>, errors: list<string>} errors: field names, '' for "no secret"
     */
    public static function fromInput(string $type, array $old, array $saved, callable $in, string $site): array
    {
        $get = static fn (string $k): string => trim($in($k));
        $place = ['id' => (string) ($old['id'] ?? bin2hex(random_bytes(4))), 'type' => $type, 'site' => (string) ($old['site'] ?? $site),
            'name' => mb_substr((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $get('name')), 0, 80) ?: self::NAMES[$type],
            'keep' => max(0, min(1000, (int) $get('keep')))];
        $errors = [];
        foreach (self::FIELDS[$type] as $f) {
            $v = $get($f);
            $place[$f] = $v = match ($f) {
                'port'     => $v === '' ? ($type === 'sftp' ? 22 : 21) : (int) $v,
                'folder'   => $type === 's3' ? trim(RemoteFolder::clean($v), '/') : RemoteFolder::clean($v),
                'plain'    => $v === '1' ? '1' : '',
                'region'   => $v === '' ? 'auto' : strtolower($v),
                'endpoint' => rtrim(preg_match('#^[a-z0-9.-]+(:\d+)?$#i', $v) ? "https://$v" : $v, '/'),
                'url'      => rtrim($v, '/'),
                default    => $v,
            };
            $ok = match ($f) {
                'host'     => (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9._-]*[a-z0-9])?|\[?[a-f0-9:]+\]?)$/i', $v),
                'port'     => $v > 0 && $v < 65536,
                'folder'   => RemoteFolder::valid($v),
                'plain'    => true,
                'endpoint' => CurlHttp::allowed($v) && in_array(parse_url($v, PHP_URL_PATH), [null, ''], true) && !str_contains($v, '?') && !str_contains($v, '#'),
                'url'      => CurlHttp::allowed($v) && !str_contains($v, '?') && !str_contains($v, '#') && !preg_match('/\s/', $v),
                'bucket'   => (bool) preg_match('/^[a-z0-9][a-z0-9._-]{1,62}$/i', $v),
                'region'   => (bool) preg_match('/^[a-z0-9-]{1,40}$/', $v),
                default    => $v !== '' && !preg_match('/[\x00-\x20\x7f]/', $f === 'user' ? str_replace(' ', '', $v) : $v),
            };
            if (!$ok) {
                $errors[] = $f;
            }
        }
        $same = $old !== [];
        foreach (self::IDENTITY as $f) {
            // of a WebDAV address only the server counts: another folder on it takes the same password
            $id = static fn (mixed $v): mixed => $f === 'url' && is_string($v) ? [parse_url($v, PHP_URL_SCHEME), parse_url($v, PHP_URL_HOST), parse_url($v, PHP_URL_PORT)] : $v;
            $same = $same && $id($old[$f] ?? null) === $id($place[$f] ?? null);
        }
        if ($same && isset($old['server_key'])) {
            $place['server_key'] = $old['server_key'];
        }
        $secrets = $same ? $saved : [];   // another server never gets the old one's password
        foreach (self::SECRETS[$type] as $f) {
            $v = $f === 'private_key' ? trim(str_replace("\r\n", "\n", $in($f))) : $in($f);
            if ($v !== '') {
                $secrets[$f] = $v;
            }
        }
        if ($type === 'sftp' && $get('sign_in') === 'password') {
            unset($secrets['private_key']);
        }
        $needs = self::SECRETS[$type];
        if ($needs !== [] && !array_filter($needs, static fn (string $f): bool => self::text($secrets, $f) !== '')) {
            $errors[] = '';
        }
        if (self::text($secrets, 'private_key') !== '' && !SftpDestination::readable($secrets['private_key'], self::text($secrets, 'password'))) {
            $errors[] = 'private_key';
        }
        return ['place' => $place, 'secrets' => $secrets, 'errors' => $errors];
    }

    /** Where a place is, in a few words: "backup@example.com/backups". */
    public static function where(array $p): string
    {
        $x = static fn (string $k): string => self::text($p, $k);
        return match ($p['type']) {
            'sftp', 'ftp' => $x('user') . '@' . $x('host') . ($x('folder') === '' || str_starts_with($x('folder'), '/') ? '' : '/') . $x('folder'),
            's3'          => $x('bucket') . ($x('folder') !== '' ? '/' . $x('folder') : '') . ' (' . parse_url($x('endpoint'), PHP_URL_HOST) . ')',
            'webdav'      => (string) preg_replace('#^https?://#', '', $x('url')),
            'dropbox'     => 'Apps/…/' . Str::slug($x('site'), 'site'),
            default       => 'Lou backups: ' . $x('site'),
        };
    }

    private static function text(array $a, string $k): string
    {
        return is_scalar($a[$k] ?? null) ? (string) $a[$k] : '';
    }
}
