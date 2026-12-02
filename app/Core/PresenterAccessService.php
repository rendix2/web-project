<?php declare(strict_types=1);

namespace App\Core;

use App\Core\Attribute\RequiresRole;
use Nette\Application\Application;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenter;
use Nette\Http\IResponse;
use Nette\Security\User;
use ReflectionClass;

/**
 * Wired in `config/services.neon` on Application::onPresenter (after AutoLoginService::tryLogin() on onRequest, so the "stay
 * logged in" cookie has already had its chance): reads `#[RequiresRole]` of the presenter class.
 *
 * @package App\Core
 */
class PresenterAccessService
{
    public function __construct(
        private readonly User $user,
    )
    {
    }

    /**
     * @throws BadRequestException 401 not signed in, 403 without the role
     */
    public function check(Application $application, IPresenter $presenter) : void
    {
        $attributes = (new ReflectionClass($presenter))->getAttributes(RequiresRole::class);

        foreach ($attributes as $attribute) {
            $requirement = $attribute->newInstance();

            if (!$this->user->isLoggedIn()) {
                throw new BadRequestException('Not logged in', IResponse::S401_Unauthorized);
            }

            if (!$this->user->isInRole($requirement->role)) {
                throw new BadRequestException('Forbidden', IResponse::S403_Forbidden);
            }
        }
    }
}
