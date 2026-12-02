<?php declare(strict_types=1);

namespace App\Core\Attribute;

use Attribute;

/**
 * A presenter with this attribute is open only to a signed in user that has the role (PresenterAccessService): 401 for a visitor
 * that is not signed in, 403 for a user without the role. Composition instead of a base presenter class.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class RequiresRole
{
    public function __construct(
        public readonly string $role,
    )
    {
    }
}
