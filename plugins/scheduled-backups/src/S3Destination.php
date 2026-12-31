<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/**
 * S3 and everything that speaks its language: Amazon S3, Cloudflare R2, Backblaze B2, Hetzner, Wasabi, MinIO… One PUT
 * per backup, signed with AWS Signature Version 4; the bucket is in the path, which all of them accept.
 */
final class S3Destination implements Destination
{
    /** One PUT holds at most this (S3's own limit). */
    private const MAX = 5 * 1024 ** 3;

    public function __construct(
        private readonly Http $http,
        private readonly string $endpoint,
        private readonly string $region,
        private readonly string $bucket,
        private readonly string $folder,
        private readonly string $keyId,
        private readonly string $secret,
        private readonly ?int $now = null,
    ) {
    }

    public function send(string $file, string $name): string
    {
        if (filesize($file) > self::MAX) {
            throw new SendError('The backup is larger than 5 GB, the most this storage takes in one file.');
        }
        $in = fopen($file, 'rb');
        if ($in === false) {
            throw new SendError('The backup file could not be read.');
        }
        $key = ltrim($this->folder . '/' . $name, '/');
        $r = $this->call('PUT', $key, (string) hash_file('sha256', $file), $in);
        fclose($in);
        if ($r['status'] !== 200) {
            throw self::refused($r);
        }
        return $key;
    }

    public function delete(string $ref): void
    {
        $r = $this->call('DELETE', $ref, hash('sha256', ''));
        if (!in_array($r['status'], [200, 204, 404], true)) {
            throw self::refused($r);
        }
    }

    /** @param resource|null $body @return array{status: int, headers: array<string, string>, body: string} */
    private function call(string $method, string $key, string $sha256, mixed $body = null): array
    {
        $path = '/' . rawurlencode($this->bucket) . '/' . RemoteFolder::encoded($key);
        $p = parse_url($this->endpoint);
        $host = strtolower((string) ($p['host'] ?? '')) . (isset($p['port']) ? ':' . $p['port'] : '');
        $headers = $this->sign($method, $host, $path, $sha256, $this->now ?? time());
        return $this->http->request($method, rtrim($this->endpoint, '/') . $path, $headers, $body);
    }

    /** AWS Signature Version 4 for a request without a query string. @return array<string, string> the headers to send */
    public function sign(string $method, string $host, string $path, string $sha256, int $time): array
    {
        $at = gmdate('Ymd\THis\Z', $time);
        $scope = gmdate('Ymd', $time) . "/$this->region/s3/aws4_request";
        $canonical = "$method\n$path\n\nhost:$host\nx-amz-content-sha256:$sha256\nx-amz-date:$at\n\nhost;x-amz-content-sha256;x-amz-date\n$sha256";
        $k = 'AWS4' . $this->secret;
        foreach (explode('/', $scope) as $part) {
            $k = hash_hmac('sha256', $part, $k, true);
        }
        $signature = hash_hmac('sha256', "AWS4-HMAC-SHA256\n$at\n$scope\n" . hash('sha256', $canonical), $k);
        return ['x-amz-content-sha256' => $sha256, 'x-amz-date' => $at,
            'Authorization' => "AWS4-HMAC-SHA256 Credential=$this->keyId/$scope, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=$signature"];
    }

    /** @param array{status: int, body: string} $r */
    private static function refused(array $r): SendError
    {
        $code = preg_match('#<Code>([A-Za-z0-9.]{1,60})</Code>#', $r['body'], $m) ? $m[1] : 'HTTP ' . $r['status'];
        return match ($code) {
            'NoSuchBucket' => new SendError('There is no bucket with this name at this address.'),
            'InvalidAccessKeyId', 'SignatureDoesNotMatch' => new SendError('The storage does not know this access key, or the secret key is wrong.'),
            'AccessDenied' => new SendError('The access key may not do this in the bucket. It needs to write and delete files.'),
            default => new SendError('The storage refused the request ({code}). Check the address, region and bucket.', [], ['code' => $code]),
        };
    }
}
