<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\UserProfileFormMapper;
use App\Service\UserLookupService;
use App\UI\Web\User\Edit\EditUserProfileValues;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Clock\ClockInterface;

/**
 * A signed in user changes the name and the surname of his own account. The e-mail and the password are other actions.
 */
class UserProfileUpdateFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserLookupService $users,
        private readonly UserProfileFormMapper $mapper,
        private readonly ClockInterface $clock,
    )
    {
    }

    /**
     * @throws DbalException
     */
    public function update(int|string $userId, EditUserProfileValues $values) : void
    {
        $this->em
            ->wrapInTransaction(
                function () use ($userId, $values) : void {
                    $userEntity = $this->users->byId($userId);

                    $this->mapper->apply($values, $userEntity);
                    $userEntity->updatedAt = $this->clock->now();

                    $this->em->persist($userEntity);
                }
            );
    }
}
