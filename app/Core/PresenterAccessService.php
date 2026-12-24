<?php declare(strict_types=1);

namespace App\Core;

use App\Core\Attribute\RequiresLogin;
use App\Core\Attribute\RequiresPermission;
use App\Model\Enum\AccessVerdict;
use App\Model\Enum\FlashType;
use App\Model\Rule\PresenterAccessRule;
use Nette\Application\Application;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;

/**
 * Wired in `config/services.neon` on Application::onPresenter: hooks into Presenter::$onStartup of every presenter (it runs inside
 * the presenter, before startup(), actions and signals, so it can redirect). It tells why a session ended and reads
 * `#[RequiresLogin]` / `#[RequiresPermission]` of the presenter class.
 *
 * @package App\Core
 */
class PresenterAccessService
{
    private const string LOGIN = ':Web:User:Login:default';

    public function __construct(
        private readonly AutoLoginService $autoLoginService,
        private readonly Translator       $translator,
        private readonly PresenterAccessRule $rule,
    )
    {
    }

    public function check(Application $application, IPresenter $presenter) : void
    {
        if ($presenter instanceof Presenter) {
            $presenter->onStartup[] = $this->guard(...);
        }
    }

    private function guard(Presenter $presenter) : void
    {
        $reflection = $presenter::getReflection();
        $permissions = $reflection->getAttributes(RequiresPermission::class);
        $resources = [];

        foreach ($permissions as $permission) {
            $resources[] = $permission->newInstance()->resource->value;
        }

        $verdict = $this->rule
            ->verdict(
                $presenter->getRequest()->isMethod(Request::Forward),
                fn () : bool => $this->autoLoginService->pullPasswordChangedNotice(),
                $reflection->getAttributes(RequiresLogin::class) !== [],
                $resources,
                fn () : bool => $presenter->getUser()->isLoggedIn(),
                fn (string $resource) : bool => $presenter->getUser()->isAllowed($resource),
            );

        if ($verdict === AccessVerdict::PasswordChanged) {
            $this->flash($presenter, 'web-menu.signedOutPasswordChanged');
            $presenter->redirect(self::LOGIN);
        }

        if ($verdict === AccessVerdict::LoginRequired) {
            $this->flash($presenter, 'web-user-login.loginRequired');
            // LoginPresenter returns here by restoreRequest()
            $presenter->redirect(self::LOGIN, ['backlink' => $presenter->storeRequest()]);
        }

        if ($verdict === AccessVerdict::Forbidden) {
            $presenter->error('Forbidden', IResponse::S403_Forbidden);
        }
    }

    private function flash(Presenter $presenter, string $key) : void
    {
        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Warning;
        $flash->message = $this->translator->translate($key);

        $presenter->flashMessage($flash);
    }
}
