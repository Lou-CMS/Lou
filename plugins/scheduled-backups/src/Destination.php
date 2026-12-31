<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/** A place outside this server that keeps copies of backups. Methods throw SendError with a message for people. */
interface Destination
{
    /**
     * Send a file, to be kept there as $name (a plain file name).
     * @return string where it is, for delete()
     */
    public function send(string $file, string $name): string;

    /** Delete a copy that send() put there. One that is already gone is fine. */
    public function delete(string $ref): void;
}
