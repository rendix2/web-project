<?php declare(strict_types=1);

namespace App\Core\Attribute;

use App\Model\Enum\AccessResource;
use Attribute;

/**
 * A presenter with this attribute is open only to a user whose role may use the resource (Core/AccessAuthorizator): a visitor is
 * sent to the login, a signed in user without the permission gets 403 (PresenterAccessService).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RequiresPermission
{
    public function __construct(
        public AccessResource $resource,
    )
    {
    }
}
