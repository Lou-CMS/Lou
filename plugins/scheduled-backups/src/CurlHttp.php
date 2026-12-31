<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/** Http with curl: certificates are checked, redirects are not followed (they could carry the keys elsewhere). */
final class CurlHttp implements Http
{
    /** @param int $stall give up when nothing moves for this many seconds (a big file may take as long as it needs) */
    public function __construct(private readonly int $stall = 60)
    {
    }

    public function request(string $method, string $url, array $headers = [], mixed $body = null, ?string $user = null, ?string $password = null): array
    {
        if (!self::allowed($url)) {
            throw new SendError('The address must start with https://.');
        }
        $lines = ['Expect:'];   // some servers never answer curl's "may I send?" question
        foreach ($headers as $k => $v) {
            $lines[] = "$k: " . str_replace(["\r", "\n"], '', $v);
        }
        $got = [];
        $c = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_HTTPHEADER      => $lines,
            CURLOPT_CONNECTTIMEOUT  => 15,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME  => $this->stall,
            CURLOPT_FOLLOWLOCATION  => false,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_USERAGENT       => 'Lou-CMS',
            CURLOPT_HEADERFUNCTION  => static function (\CurlHandle $_, string $line) use (&$got): int {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $got[strtolower(trim($k))] = trim($v);
                }
                return strlen($line);
            },
        ];
        if (is_resource($body)) {
            $options += [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $body, CURLOPT_INFILESIZE => (int) (fstat($body)['size'] ?? 0)];
        } elseif (is_string($body)) {
            $options += [CURLOPT_POSTFIELDS => $body];
        }
        if ($user !== null) {
            $options += [CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_USERNAME => $user, CURLOPT_PASSWORD => (string) $password];
        }
        curl_setopt_array($c, $options);
        curl_setopt($c, CURLOPT_CUSTOMREQUEST, $method);   // after CURLOPT_UPLOAD, which would make it a PUT
        $answer = curl_exec($c);
        if ($answer === false) {
            throw new SendError('Could not reach {host}: {why}', [], ['host' => (string) parse_url($url, PHP_URL_HOST), 'why' => curl_error($c)]);
        }
        return ['status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'headers' => $got, 'body' => (string) $answer];
    }

    /** https, or plain http to this very server (a storage program running next to the site). */
    public static function allowed(string $url): bool
    {
        $p = parse_url($url);
        $host = trim((string) ($p['host'] ?? ''), '[]');
        return $host !== '' && !isset($p['user']) && (strtolower($p['scheme'] ?? '') === 'https'
            || (strtolower($p['scheme'] ?? '') === 'http' && in_array($host, ['localhost', '127.0.0.1', '::1'], true)));
    }
}
