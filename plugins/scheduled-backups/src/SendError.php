<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

use Lou\LouException;

/** A copy could not be sent (or a place not reached), in words for people. Never holds a password, key or token. */
class SendError extends LouException
{
}
