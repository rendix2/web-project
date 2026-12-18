<?php declare(strict_types=1);

namespace Tests\Support;

use Codeception\Actor;
use Tests\Support\Helper\AppSteps;

/**
 * @SuppressWarnings(PHPMD)
 */
class E2ETester extends Actor
{
    use _generated\E2ETesterActions;

    public const string PASSWORD = AppSteps::PASSWORD;
}
