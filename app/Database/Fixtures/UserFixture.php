<?php declare(strict_types=1);

namespace App\Database\Fixtures;

use App\Model\Entity\LanguageEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\BuiltInRole;
use DateTimeImmutable;
use Doctrine\Common\DataFixtures\FixtureInterface;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\Persistence\ObjectManager;
use Nette\DI\Container;
use Nette\Security\Passwords;
use Nettrine\Fixtures\Fixture\ContainerAwareInterface;

class UserFixture implements FixtureInterface, OrderedFixtureInterface, ContainerAwareInterface
{
    private Passwords $passwords;

    public function load(ObjectManager $manager) : void
    {
        $password = $this->passwords->hash('secret');

        $userEntity = new UserEntity(new DateTimeImmutable());
        $userEntity->isActive = true;
        $userEntity->language = $manager->getRepository(LanguageEntity::class)->findOneBy(['locale' => 'cs']) ?? throw new EntityNotFoundException();
        $userEntity->name = 'TestName';
        $userEntity->surname = 'TestSurname';
        $userEntity->username = 'TestUsername';
        $userEntity->email = 'test@test.test';
        $userEntity->password = $password;

        $userPasswordEntity = new UserPasswordEntity(new DateTimeImmutable());
        $userPasswordEntity->password = $password;
        $userPasswordEntity->user = $userEntity;

        $userEmailEntity = new UserEmailEntity(new DateTimeImmutable());
        $userEmailEntity->email = 'test@test.test';
        $userEmailEntity->user = $userEntity;

        $adminRoleEntity = $manager->getRepository(RoleEntity::class)
            ->findOneBy(
                [
                    'name' => BuiltInRole::Admin->value,
                ]
            );

        if ($adminRoleEntity === null) {
            throw new EntityNotFoundException();
        }

        $userEntity->addRoleEntity($adminRoleEntity);
        $userEntity->addUserPasswordEntity($userPasswordEntity);
        $userEntity->addUserEmailEntity($userEmailEntity);

        $manager->persist($userEntity);
        $manager->flush();
    }

    public function getOrder() : int
    {
        return 10;
    }

    public function setContainer(Container $container) : void
    {
        $this->passwords = $container->getByType(Passwords::class);
    }
}
