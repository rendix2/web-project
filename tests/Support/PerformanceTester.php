<?php declare(strict_types=1);

namespace Tests\Support;

use Codeception\Actor;
use Tests\Support\Helper\AppSteps;

/**
 * Inherited Methods
 *
 * @method void wantTo($text)
 * @method void wantToTest($text)
 * @method void execute($callable)
 * @method void expectTo($prediction)
 * @method void expect($prediction)
 * @method void amGoingTo($argumentation)
 * @method void am($role)
 * @method void lookForwardTo($achieveValue)
 * @method void comment($description)
 * @method void pause($vars = [])
 * @SuppressWarnings(PHPMD)
 */
class PerformanceTester extends Actor
{
    use _generated\PerformanceTesterActions;

    /** the password of the users made by createUser() (the steps themselves are in Helper\AppSteps, shared with the other actors of the container suites) */
    public const string PASSWORD = AppSteps::PASSWORD;
}
