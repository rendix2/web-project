<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\UserProfileFormMapper;
use App\Model\Entity\LanguageEntity;
use App\Service\UserLookupService;
use App\UI\Web\User\Edit\EditUserProfileValues;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Clock\ClockInterface;
use UnexpectedValueException;

/**
 * A signed in user changes the name, the surname and the language of his own account. The e-mail and the password are other actions.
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

                    // the select of the form offers only existing languages, one deleted a moment ago is a request that cannot be served
                    $language = $this->em->find(LanguageEntity::class, $values->language) ?? throw new UnexpectedValueException('Language not found.');
                    $this->mapper->apply($values, $userEntity, $language);
                    $userEntity->updatedAt = $this->clock->now();

                    $this->em->persist($userEntity);
                }
            );
    }
}
