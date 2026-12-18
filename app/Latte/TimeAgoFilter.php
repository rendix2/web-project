<?php declare(strict_types=1);

namespace App\Latte;

use DateTimeImmutable;
use DateTimeInterface;
use Nette\Localization\Translator;
use Psr\Clock\ClockInterface;

/**
 * `{$time|timeAgo}`: a time in words relative to now ("před 5 dny", "za 2 hodiny") in the language of the page. The largest
 * whole unit of the calendar is said (years, months, days, hours, minutes), less than a minute is "just now". Neither Latte
 * nor Nette has such a filter (`|localDate: relative-long` knows only yesterday / today / tomorrow).
 *
 * @package App\Latte
 */
class TimeAgoFilter
{
    public function __construct(
        private readonly Translator $translator,
        private readonly ClockInterface $clock,
    )
    {
    }

    public function format(?DateTimeInterface $time, ?DateTimeInterface $now = null) : string
    {
        if ($time === null) {
            return '';
        }

        $now = $now === null ? $this->clock->now() : DateTimeImmutable::createFromInterface($now);
        // one zone for both, the calendar difference is counted in it
        $difference = $now->diff(DateTimeImmutable::createFromInterface($time)->setTimezone($now->getTimezone()));
        $direction = $difference->invert === 1 ? 'past' : 'future';
        $units = [
            'year' => $difference->y,
            'month' => $difference->m,
            'day' => $difference->d,
            'hour' => $difference->h,
            'minute' => $difference->i,
        ];

        foreach ($units as $unit => $count) {
            if ($count > 0) {
                return (string) $this->translator->translate('time-ago.' . $direction . '.' . $unit, $count);
            }
        }

        return (string) $this->translator->translate('time-ago.now');
    }
}
