<?php

declare(strict_types=1);

namespace Lou\Content;

use Lou\App;

/** A set of changed files that ChangeList and ChangeGroups can describe: a draft, what waits for review (Workspace), or a past publish (HistoryEntry). */
interface ChangeSource
{
    /** The site the files belong to, for its languages. */
    public function app(): App;

    /** @return array{added: list<string>, modified: list<string>, deleted: list<string>} */
    public function changes(): array;

    /** @return list<string> */
    public function changedFiles(): array;

    /** @return array{0: ?string, 1: ?string} a file's contents before and after (null: no such file on that side) */
    public function versions(string $path): array;
}
