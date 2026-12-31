<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/**
 * The server can't be recognised by itself: a first SFTP connection, or an FTPS certificate that doesn't prove the
 * server's name. Nothing was sent, not even the password. The place's page shows $key and asks; a yes keeps it in the
 * place's 'server_key', and only that server is accepted from then on.
 */
final class UnknownServer extends SendError
{
    /** @param list<string> $names the names an FTPS certificate is for */
    public function __construct(public readonly string $key, string $host, public readonly array $names = [])
    {
        parent::__construct('{host} has to be confirmed before anything is sent to it. Open the place and check it.', [], ['host' => $host]);
    }
}
