<?php declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\UserEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FormAttemptType;
use Nette\Http\IRequest;

/**
 * The current password of a signed in user, asked before a sensitive change (password, e-mail, deleting the account). The wrong
 * ones are limited per account, all those forms together: without it a stolen session guesses the password without end.
 *
 * @package App\Service
 */
class CurrentPasswordCheckService
{
    public function __construct(
        private readonly UserPasswordService $passwords,
        private readonly FormAttemptService  $attempts,
        private readonly IRequest            $request,
    )
    {
    }

    public function check(UserEntity $user, string $plain) : CurrentPasswordResult
    {
        $type = FormAttemptType::CurrentPassword;

        if ($this->attempts->isEmailBlocked($type, $user->email)) {
            return CurrentPasswordResult::Blocked;
        }

        if ($this->passwords->isCurrent($user, $plain)) {
            $this->attempts->clear($type, $user->email);

            return CurrentPasswordResult::Correct;
        }

        $this->attempts->log($type, $user->email, $this->request->getRemoteAddress() ?? '0.0.0.0');

        return CurrentPasswordResult::Wrong;
    }
}
