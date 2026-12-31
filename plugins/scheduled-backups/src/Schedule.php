<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

/** When backups are due: every day, week or month at a time of day, in the site's own time zone (so also across DST changes). */
final class Schedule
{
    public const EVERY = ['day', 'week', 'month'];

    /**
     * @param int $weekday 1 (Monday) to 7, for 'week'
     * @param int $day 1 to 28, for 'month' (every month has them)
     */
    public function __construct(
        public readonly string $every = 'day',
        public readonly string $time = '03:00',
        public readonly int $weekday = 1,
        public readonly int $day = 1,
        public readonly string $zone = 'UTC',
    ) {
    }

    /** From stored or posted values; anything unknown gets the default. @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $zone = (string) ($a['zone'] ?? '');
        return new self(
            in_array($a['every'] ?? '', self::EVERY, true) ? $a['every'] : 'day',
            preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($a['time'] ?? '')) ? (string) $a['time'] : '03:00',
            max(1, min(7, (int) ($a['weekday'] ?? 1))),
            max(1, min(28, (int) ($a['day'] ?? 1))),
            in_array($zone, \DateTimeZone::listIdentifiers(), true) ? $zone : 'UTC',
        );
    }

    /** @return array<string, string|int> */
    public function toArray(): array
    {
        return ['every' => $this->every, 'time' => $this->time, 'weekday' => $this->weekday, 'day' => $this->day, 'zone' => $this->zone];
    }

    /** The latest planned time that is not after $now. */
    public function last(int $now): int
    {
        $d = $this->at($now);
        while ($d->getTimestamp() > $now) {
            $d = $this->move($d, -1);
        }
        return $d->getTimestamp();
    }

    /** The first planned time after $now. */
    public function next(int $now): int
    {
        $d = $this->at($now);
        while ($d->getTimestamp() <= $now) {
            $d = $this->move($d, 1);
        }
        return $d->getTimestamp();
    }

    /** The planned time in the day, week or month $now is in. */
    private function at(int $now): \DateTimeImmutable
    {
        $d = (new \DateTimeImmutable("@$now"))->setTimezone(new \DateTimeZone($this->zone));
        $d = match ($this->every) {
            'week'  => $d->modify(($this->weekday - (int) $d->format('N')) . ' days'),
            'month' => $d->setDate((int) $d->format('Y'), (int) $d->format('n'), $this->day),
            default => $d,
        };
        return $this->clock($d);
    }

    private function move(\DateTimeImmutable $d, int $by): \DateTimeImmutable
    {
        return $this->clock($d->modify(sprintf('%+d %s', $by, $this->every)));
    }

    /** The time of day again after every step: a night without 02:30 must not move the following ones. */
    private function clock(\DateTimeImmutable $d): \DateTimeImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $this->time));
        return $d->setTime($h, $m);
    }
}
