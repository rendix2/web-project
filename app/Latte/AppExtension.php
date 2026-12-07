<?php declare(strict_types=1);

namespace App\Latte;

use DateTimeInterface;
use Latte\Extension;

/**
 * The ONE Latte extension of the application (`latte: extensions:`): its filters and functions. A filter with logic is a small
 * service of its own, tested alone.
 *
 * @package App\Latte
 */
class AppExtension extends Extension
{
    public function __construct(
        private readonly TimeAgoFilter $timeAgo,
    )
    {
    }

    /**
     * @return array<string, callable(?DateTimeInterface): string>
     */
    public function getFilters() : array
    {
        return [
            'timeAgo' => $this->timeAgo->format(...),
        ];
    }
}
