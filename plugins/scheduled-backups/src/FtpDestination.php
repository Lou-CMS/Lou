<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/**
 * FTP, or FTPS (FTP over TLS, "explicit": the usual one on shared hosting), with curl: PHP's own ftp extension can't
 * check the server's certificate.
 *
 * FTPS: the certificate must be valid for the server's name. Shared hosts often answer with a certificate for another
 * name; then the person is asked (UnknownServer), and only a server with that same key is accepted.
 */
final class FtpDestination implements Destination
{
    private ?\CurlHandle $c = null;
    /** The certificate isn't valid for this name, and the person accepted its key. */
    private bool $pinned = false;
    /** The folder as a path from the server's top. */
    private string $root = '';

    /** @param string $serverKey the accepted key of a server whose certificate isn't valid ("sha256//…", as curl writes it) */
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $user,
        private readonly string $password,
        private readonly string $folder,
        private readonly bool $secure,
        private readonly string $serverKey = '',
        private readonly int $timeout = 30,
    ) {
    }

    public function send(string $file, string $name): string
    {
        $this->open();
        $in = fopen($file, 'rb');
        if ($in === false) {
            throw new SendError('The backup file could not be read.');
        }
        // under another name until it is complete, so a half-sent file never looks like a backup
        $path = $this->root . '/' . $name;
        $error = $this->request("$path.part", [
            CURLOPT_UPLOAD => true, CURLOPT_INFILE => $in, CURLOPT_INFILESIZE => (int) filesize($file),
            CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR_RETRY,
        ]);
        fclose($in);
        if ($error !== CURLE_OK || !$this->commands(["RNFR $path.part", "RNTO $path"])) {
            $why = $this->why();
            $this->commands(["*DELE $path.part"]);
            throw new SendError('Sending the file failed: {why}', [], ['why' => $why]);
        }
        return $path;
    }

    public function delete(string $ref): void
    {
        $this->open();
        if (!$this->commands(["*DELE $ref"])) {   // "*": it may be gone already
            throw new SendError('Deleting an old copy failed: {why}', [], ['why' => $this->why()]);
        }
    }

    private function open(): void
    {
        if ($this->c !== null) {
            return;
        }
        $this->pinned = false;
        $this->c = curl_init();
        $error = $this->request('/', [CURLOPT_NOBODY => true]);
        if ($error === CURLE_SSL_PEER_CERTIFICATE || $error === CURLE_SSL_CACERT) {
            $this->unproven();   // throws, unless it is the server the person accepted
            $this->pinned = true;
            $error = $this->request('/', [CURLOPT_NOBODY => true]);
        }
        if ($error !== CURLE_OK) {
            $why = $this->why();
            $this->c = null;
            throw match ($error) {
                CURLE_FTP_USER_PASSWORD_INCORRECT, 67 /* CURLE_LOGIN_DENIED */ => new SendError('The server refused the user name or password.'),
                CURLE_FTP_SSL_FAILED => new SendError('The server does not offer encrypted FTP. Use SFTP if it has it.'),
                CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST, CURLE_OPERATION_TIMEOUTED => self::unreachable($this->host, $this->port),
                default => new SendError('Could not reach {host}: {why}', [], ['host' => $this->host, 'why' => $why]),
            };
        }
        // full paths from here on: a kept connection stays in the folder of its last file
        $root = $this->folder === '/' ? '' : $this->folder;
        if (!str_starts_with($this->folder, '/')) {
            $home = rtrim((string) curl_getinfo($this->c, CURLINFO_FTP_ENTRY_PATH), '/');
            $root = $root === '' ? $home : "$home/$root";
        }
        $this->root = $root;
    }

    public static function unreachable(string $host, int $port): SendError
    {
        return new SendError('Cannot reach {host} on port {port}.', [], ['host' => $host, 'port' => $port]);
    }

    /** FTP commands one after the other, up to the first that fails. @param list<string> $commands */
    private function commands(array $commands): bool
    {
        foreach ($commands as $command) {
            if (preg_match('/[\x00-\x1f\x7f]/', $command)) {
                return false;
            }
        }
        return $this->request('/', [CURLOPT_NOBODY => true, CURLOPT_POSTQUOTE => $commands]) === CURLE_OK;
    }

    /** One request on the kept connection. @param string $path from the server's top @param array<int, mixed> $options @return int curl's error number */
    private function request(string $path, array $options): int
    {
        $c = $this->c ?? curl_init();
        curl_reset($c);   // the options only; the connection stays
        $host = str_contains($this->host, ':') ? '[' . trim($this->host, '[]') . ']' : $this->host;
        // "/%2F…": a path from the server's top, not from the folder the login starts in ("/" alone is that folder)
        $url = "ftp://$host:{$this->port}/" . ($path === '/' ? '' : '%2F' . RemoteFolder::encoded($path));
        $options += [
            CURLOPT_URL => $url,
            CURLOPT_PROTOCOLS => CURLPROTO_FTP,
            CURLOPT_USERNAME => $this->user,
            CURLOPT_PASSWORD => $this->password,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => 2 * $this->timeout,
            // servers behind NAT often announce a private address for passive mode: use the one we connected to
            CURLOPT_FTP_SKIP_PASV_IP => true,
            CURLOPT_USE_SSL => $this->secure ? CURLUSESSL_ALL : CURLUSESSL_NONE,
            CURLOPT_SSL_VERIFYPEER => !$this->pinned,
            CURLOPT_SSL_VERIFYHOST => $this->pinned ? 0 : 2,
        ] + ($this->pinned ? [CURLOPT_PINNEDPUBLICKEY => $this->serverKey] : []);
        curl_setopt_array($c, $options);
        curl_exec($c);
        return curl_errno($c);
    }

    private function why(): string
    {
        return $this->c === null ? '' : curl_error($this->c);
    }

    /** The certificate isn't valid for this server's name: fine when it has the key the person accepted, else ask. */
    private function unproven(): void
    {
        [$key, $names] = $this->certificate();
        if ($this->serverKey !== '' && hash_equals($this->serverKey, $key)) {
            return;
        }
        $this->c = null;
        throw new UnknownServer($key, $this->host, $names);
    }

    /**
     * The certificate the server shows, read on a connection of its own that sends no user name or password.
     * @return array{0: string, 1: list<string>} its public key's hash and the names it is for
     */
    private function certificate(): array
    {
        $host = str_contains($this->host, ':') ? '[' . trim($this->host, '[]') . ']' : $this->host;
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'capture_peer_cert' => true, 'peer_name' => trim($this->host, '[]')]]);
        $s = @stream_socket_client("tcp://$host:{$this->port}", $no, $error, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        $cert = null;
        if ($s !== false) {
            stream_set_timeout($s, $this->timeout);
            $answer = static function () use ($s): string {
                do {
                    $line = fgets($s, 4096);
                } while (is_string($line) && !preg_match('/^\d{3} /', $line));
                return (string) $line;
            };
            $answer();
            fwrite($s, "AUTH TLS\r\n");
            if (str_starts_with($answer(), '234') && @stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                $cert = stream_context_get_options($context)['ssl']['peer_certificate'] ?? null;
            }
            fclose($s);
        }
        $public = $cert !== null ? openssl_pkey_get_public($cert) : false;
        $pem = $public !== false ? (string) (openssl_pkey_get_details($public)['key'] ?? '') : '';
        $der = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $pem), true);
        if ($cert === null || $der === false || $der === '') {
            throw new SendError('The certificate of {host} cannot be checked. Nothing was sent.', [], ['host' => $this->host]);
        }
        $info = openssl_x509_parse($cert) ?: [];
        preg_match_all('/DNS:([^,\s]+)/', (string) ($info['extensions']['subjectAltName'] ?? ''), $m);
        $names = $m[1] !== [] ? $m[1] : array_values(array_filter([$info['subject']['CN'] ?? null], is_string(...)));
        return ['sha256//' . base64_encode(hash('sha256', $der, true)), array_slice($names, 0, 5)];
    }
}
