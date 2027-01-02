<?php

declare(strict_types=1);

namespace Lou\Bridge;

use Lou\Content\Site;
use Lou\Content\Workspace;
use Lou\LouException;

/** Writes content files to an assistant's draft only when the site still loads with them, for the entry and page tools. */
final class DraftCheck
{
    public function __construct(private readonly Workspace $s)
    {
    }

    /**
     * Writes the files, then checks that the site still loads. Problems that were not there before undo the write,
     * so a bad call leaves the draft as it was.
     * @param array<string, array<array-key, mixed>|\stdClass> $files path => data
     * @param list<string> $before problems before the write
     */
    public function writeChecked(array $files, array $before): void
    {
        $root = $this->s->app()->siteDir;
        $old = [];
        foreach ($files as $path => $data) {
            $old[$path] = is_file("$root/$path") ? (string) file_get_contents("$root/$path") : null;
            $this->s->write($path, self::json($data));
        }
        $new = array_values(array_diff($this->problems(), $before));
        if ($new !== []) {
            foreach ($old as $path => $contents) {
                $contents === null ? $this->s->delete($path) : $this->s->write($path, $contents);
            }
            throw new LouException('Not saved, because the site would not build:', $new);
        }
    }

    /** The site's problems as single lines (empty when it loads). @return list<string> */
    public function problems(): array
    {
        try {
            Site::load($this->s->app());
            return [];
        } catch (LouException $e) {
            return $e->errors !== [] ? $e->errors : [$e->getMessage()];
        }
    }

    public function site(): ?Site
    {
        try {
            return Site::load($this->s->app());
        } catch (LouException) {
            return null;
        }
    }

    /** @param array<array-key, mixed>|\stdClass $data */
    public static function json(array|\stdClass $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}
