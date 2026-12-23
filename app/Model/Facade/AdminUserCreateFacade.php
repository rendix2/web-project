<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\UserFormMapper;
use App\Model\Entity\UserEntity;
use App\Service\DefaultLanguageService;
use App\UI\Admin\User\Create\CreateUserValues;
use Doctrine\DBAL\Exception;
use Nette\Security\Passwords;
use Psr\Clock\ClockInterface;

/**
 * An administrator makes an account: the fields, the hash of the password and the first line of the history of the password and of the
 * e-mail, in one transaction.
 *
 * @package App\Model\Facade
 */
class AdminUserCreateFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly UserFormMapper $userFormMapper,
        private readonly Passwords $passwords,
        private readonly DefaultLanguageService $defaultLanguage,
    )
    {
    }

    /**
     * @throws Exception the account could not be saved (a taken user name or e-mail)
     */
    public function create(CreateUserValues $values) : UserEntity
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($values) : UserEntity {
                    $userEntity = $this->userFormMapper->apply($values);
                    $userEntity->language = $this->defaultLanguage->get();

                    // both remember themselves in the history
                    $userEntity->changePassword($this->passwords->hash($values->password), $this->clock->now());
                    $userEntity->changeEmail($values->email, $this->clock->now());

                    $this->em->persist($userEntity);

                    return $userEntity;
                }
            );
    }
}
