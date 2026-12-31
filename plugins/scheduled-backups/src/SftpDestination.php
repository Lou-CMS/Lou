<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SFTP;

/**
 * SFTP (files over SSH), with the bundled phpseclib. Signs in with a password or a private key (the password is then
 * the key's passphrase, if it has one).
 *
 * The first connection asks the person about the server's host key fingerprint (SHA256:…, like ssh shows) before the
 * password goes out (UnknownServer). A server that shows another one later is asked about again.
 */
final class SftpDestination implements Destination
{
    private ?SFTP $s = null;
    private static bool $loader = false;

    /** @param string $serverKey the fingerprint the person accepted, '' before the first connection */
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $user,
        private readonly string $password,
        private readonly string $privateKey,
        private readonly string $folder,
        private readonly string $serverKey,
        private readonly int $timeout = 30,
    ) {
    }

    /** Whether a pasted private key can be read. */
    public static function readable(string $privateKey, string $passphrase): bool
    {
        self::library();
        try {
            PublicKeyLoader::loadPrivateKey($privateKey, $passphrase !== '' ? $passphrase : false);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function send(string $file, string $name): string
    {
        $s = $this->open();
        $path = match ($this->folder) {
            ''      => $name,
            '/'     => "/$name",
            default => "$this->folder/$name",
        };
        try {
            // under another name until it is complete, so a half-sent file never looks like a backup
            if ($s->put("$path.part", $file, SFTP::SOURCE_LOCAL_FILE)) {
                if ($s->rename("$path.part", $path)) {
                    return $path;
                }
                // SFTP doesn't rename over a file: one is there when an earlier try arrived but its answer got lost
                $s->delete($path, false);
                if ($s->rename("$path.part", $path)) {
                    return $path;
                }
            }
            $why = (string) $s->getLastSFTPError();
            $s->delete("$path.part", false);
        } catch (\Throwable) {
            $why = 'the connection was lost';
        }
        throw new SendError('Sending the file failed: {why}', [], ['why' => $why]);
    }

    public function delete(string $ref): void
    {
        $s = $this->open();
        if (!$s->delete($ref, false) && $s->file_exists($ref)) {
            throw new SendError('Deleting an old copy failed: {why}', [], ['why' => (string) $s->getLastSFTPError()]);
        }
    }

    private function open(): SFTP
    {
        if ($this->s !== null) {
            return $this->s;
        }
        self::library();
        $s = new SFTP($this->host, $this->port, $this->timeout);
        try {
            $key = $s->getServerPublicHostKey();
        } catch (\Throwable) {
            $key = false;
        }
        if (!is_string($key) || $key === '') {
            throw FtpDestination::unreachable($this->host, $this->port);
        }
        $seen = self::fingerprint($key);
        if (!hash_equals($this->serverKey, $seen)) {
            $s->disconnect();
            throw new UnknownServer($seen, $this->host);
        }
        try {
            $ok = $this->privateKey !== ''
                ? $s->login($this->user, PublicKeyLoader::loadPrivateKey($this->privateKey, $this->password !== '' ? $this->password : false))
                : $s->login($this->user, $this->password);
        } catch (\phpseclib3\Exception\NoKeyLoadedException) {
            throw new SendError('The private key could not be read, or its passphrase is wrong.');
        } catch (\Throwable) {
            throw FtpDestination::unreachable($this->host, $this->port);
        }
        if (!$ok) {
            throw new SendError('The server refused the user name, password or key.');
        }
        if (!in_array($this->folder, ['', '/'], true) && !$s->is_dir($this->folder) && !$s->mkdir($this->folder, -1, true)) {
            throw new SendError('The folder {folder} does not exist there and could not be made.', [], ['folder' => $this->folder]);
        }
        return $this->s = $s;
    }

    /** "SHA256:<base64 without padding>" of the host key, as OpenSSH shows it. */
    private static function fingerprint(string $hostKey): string
    {
        $parts = explode(' ', trim($hostKey));
        $blob = base64_decode($parts[1] ?? $parts[0], true);
        return 'SHA256:' . rtrim(base64_encode(hash('sha256', $blob === false ? $hostKey : $blob, true)), '=');
    }

    /** The bundled libraries (vendor/README.md), loaded only when SFTP is used. */
    private static function library(): void
    {
        if (self::$loader) {
            return;
        }
        self::$loader = true;
        spl_autoload_register(static function (string $class): void {
            foreach (['phpseclib3\\' => '/vendor/phpseclib/phpseclib/', 'ParagonIE\\ConstantTime\\' => '/vendor/constant_time_encoding/src/'] as $prefix => $dir) {
                if (str_starts_with($class, $prefix)) {
                    $file = dirname(__DIR__) . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                    if (is_file($file)) {
                        require $file;
                    }
                    return;
                }
            }
        });
    }
}
