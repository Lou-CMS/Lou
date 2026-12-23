<?php

declare(strict_types=1);

namespace Lou\Content;

use Lou\App;

/** One publish in the history as a set of changes, so it reads like Review did. Files it didn't change are as they are now. */
final class HistoryEntry implements ChangeSource
{
    /** @param array{id: string, files: array<string, string>} $entry History::get() */
    public function __construct(private readonly App $app, private readonly History $history, private readonly array $entry)
    {
    }

    public function app(): App
    {
        return $this->app;
    }

    public function changes(): array
    {
        $out = ['added' => [], 'modified' => [], 'deleted' => []];
        foreach ($this->entry['files'] as $path => $kind) {
            $out[$kind][] = (string) $path;
        }
        return $out;
    }

    public function changedFiles(): array
    {
        return array_map('strval', array_keys($this->entry['files']));
    }

    public function versions(string $path): array
    {
        if (isset($this->entry['files'][$path])) {
            return [$this->history->version($this->entry['id'], 'before', $path), $this->history->version($this->entry['id'], 'after', $path)];
        }
        $file = $this->app->siteDir . "/$path";
        $now = is_file($file) ? (string) file_get_contents($file) : null;
        return [$now, $now];
    }
}
