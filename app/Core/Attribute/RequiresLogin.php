<?php declare(strict_types=1);

namespace App\Core\Attribute;

use Attribute;

/**
 * A presenter with this attribute is open only to a signed in user (PresenterAccessService): a visitor is sent to the login page
 * and comes back after signing in.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class RequiresLogin
{
}
