<?php declare(strict_types=1);

namespace App\UI\Web\User\View;

use App\Core\SignedInUser;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Facade\SignedInDevicesFacade;
use App\Model\Rule\OwnAccountRule;
use Nette\Application\UI\Presenter;

/**
 * class ViewPresenter
 *
 * @package App\UI\Web\User\View
 */
class ViewPresenter extends Presenter
{
    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly EntityManagerDecorator $em,
        private readonly SignedInDevicesFacade  $devices,
        private readonly OwnAccountRule $ownAccountRule,
    )
    {
        parent::__construct();
    }

    public function renderDefault(string $uuid) : void
    {
        $userRepository = $this->em->getRepository(UserEntity::class);

        /**
         * @var ?UserEntity $userEntity
         */
        $userEntity = $userRepository->findOneByUuid($uuid);

        if ($userEntity === null) {
            $this->error('User not found');
        }

        $this->getTemplate()->userEntity = $userEntity;

        // the profile is public: what only the owner may see is not even given to the template for anybody else
        $isOwner = $this->ownAccountRule->isOwnAccount($userEntity->id, $this->signedInUser->id());
        $this->getTemplate()->isOwner = $isOwner;

        if ($isOwner) {
            /** @var ?UserPasswordEntity $password */
            $password = $this->em
                ->getRepository(UserPasswordEntity::class)
                ->createQueryBuilder('_password')
                ->where('_password.user = :user')
                ->setParameter('user', $userEntity)
                ->orderBy('_password.createdAt', 'DESC')
                ->addOrderBy('_password.id', 'DESC')
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();

            // an account without a history has the password it was created with
            $this->getTemplate()->passwordChangedAt = $password === null ? $userEntity->createdAt : $password->createdAt;
            $this->getTemplate()->deviceCount = count($this->devices->devicesOf($userEntity));
            $this->getTemplate()->lastLogin = $this->em
                ->getRepository(UserLoginEntity::class)
                ->createQueryBuilder('_login')
                ->where('_login.user = :user')
                ->setParameter('user', $userEntity)
                ->orderBy('_login.createdAt', 'DESC')
                ->addOrderBy('_login.id', 'DESC')
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();
        }
    }
}
