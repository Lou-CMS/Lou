<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/** The HTTP the storage services need: Lou's own HttpClient has no answer headers and can't send a file from disk. */
interface Http
{
    /**
     * @param array<string, string> $headers
     * @param string|resource|null $body text, or an open file that is sent whole without reading it into memory
     * @return array{status: int, headers: array<string, string>, body: string} header names in lower case
     */
    public function request(string $method, string $url, array $headers = [], mixed $body = null, ?string $user = null, ?string $password = null): array;
}
