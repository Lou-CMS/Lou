<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/** WebDAV: Nextcloud, ownCloud, a Synology, Hetzner's Storage Box… Files go into the folder the address names. */
final class WebdavDestination implements Destination
{
    /** @param string $url the folder's address, with the characters it needs already escaped */
    public function __construct(
        private readonly Http $http,
        private readonly string $url,
        private readonly string $user,
        private readonly string $password,
    ) {
    }

    public function send(string $file, string $name): string
    {
        $r = $this->put($file, $name);
        if (in_array($r['status'], [403, 404, 409], true) && $this->makeFolder()) {   // the folder isn't there yet
            $r = $this->put($file, $name);
        }
        if (!in_array($r['status'], [200, 201, 204], true)) {
            throw self::refused($r['status']);
        }
        return $name;
    }

    public function delete(string $ref): void
    {
        $r = $this->call('DELETE', '/' . rawurlencode($ref));
        if (!in_array($r['status'], [200, 204, 404], true)) {
            throw self::refused($r['status']);
        }
    }

    /** @return array{status: int, headers: array<string, string>, body: string} */
    private function put(string $file, string $name): array
    {
        $in = fopen($file, 'rb');
        if ($in === false) {
            throw new SendError('The backup file could not be read.');
        }
        try {
            return $this->call('PUT', '/' . rawurlencode($name), ['Content-Type' => 'application/zip'], $in);
        } finally {
            fclose($in);
        }
    }

    /** Only the last folder of the address, so a typo doesn't grow a tree. */
    private function makeFolder(): bool
    {
        return $this->call('MKCOL', '/')['status'] === 201;
    }

    /** @param array<string, string> $headers @param resource|null $body @return array{status: int, headers: array<string, string>, body: string} */
    private function call(string $method, string $path, array $headers = [], mixed $body = null): array
    {
        return $this->http->request($method, rtrim($this->url, '/') . $path, $headers, $body, $this->user, $this->password);
    }

    private static function refused(int $status): SendError
    {
        return match (true) {
            $status === 401 => new SendError('The server refused the user name or password.'),
            $status === 403 => new SendError('This user may not write to the folder.'),
            in_array($status, [404, 405, 409], true) => new SendError('There is no WebDAV folder at this address.'),
            $status === 507 => new SendError('The storage is full.'),
            $status >= 300 && $status < 400 => new SendError('The address redirects somewhere else. Use the final address.'),
            default => new SendError('The server refused the request ({code}).', [], ['code' => 'HTTP ' . $status]),
        };
    }
}
