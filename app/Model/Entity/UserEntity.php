<?php declare(strict_types=1);

namespace App\Model\Entity;

use App\Model\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToMany;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\Table;
use Nette\Utils\Random;
use Ramsey\Uuid\Doctrine\UuidType;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * class UserEntity
 *
 * @package App\Model\Entity
 */
#[Entity(repositoryClass: UserRepository::class)]
#[Table(name: 'users', options: ['comment' => 'Users'])]
#[Index(name: 'K__Users__Language_id', columns: ['language_id'])]
class UserEntity
{
    #[Id()]
    #[GeneratedValue()]
    #[Column(type: Types::BIGINT, unique: true, options: ['comment' => 'ID'])]
    public int $id;

    #[Column(type: UuidType::NAME, unique: true, options: ['comment' => 'UUID'])]
    public UuidInterface $uuid;

    #[Column(type: Types::STRING, length: 512, options: ['comment' => 'Name'])]
    public string $name;

    #[Column(type: Types::STRING, length: 512, options: ['comment' => 'Surname'])]
    public string $surname;

    #[Column(type: Types::STRING, length: 512, unique: true, options: ['comment' => 'Username'])]
    public string $username;

    #[Column(type: Types::STRING, length: 512, unique: true, options: ['comment' => 'Email'])]
    public string $email;

    #[Column(type: Types::STRING, length: 1024, options: ['comment' => 'Password'])]
    public string $password;

    /**
     * Every session remembers a fingerprint of it; a new one ends them all (App\Core\IdentityFactory).
     */
    #[Column(type: Types::STRING, length: 32, options: ['comment' => 'Sessions of the user carry its fingerprint'])]
    public string $sessionKey;

    #[Column(type: Types::BOOLEAN, options: ['comment' => 'Is active?'])]
    public bool $isActive;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Created at'])]
    public DateTimeImmutable $createdAt;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true, options: ['comment' => 'Updated at'])]
    public ?DateTimeImmutable $updatedAt;

    #[ManyToOne(targetEntity: LanguageEntity::class, cascade: ['persist'])]
    #[JoinColumn(name: 'language_id', referencedColumnName: 'id', nullable: false, options: ['comment' => 'Language of the interface'])]
    public LanguageEntity $language;

    /** @var Collection<int, UserPasswordEntity> $passwords */
    #[OneToMany(targetEntity: UserPasswordEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $passwords;

    /** @var Collection<int, UserPasswordRequestEntity> $passwordRequests */
    #[OneToMany(targetEntity: UserPasswordRequestEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $passwordRequests;

    /** @var Collection<int, UserActivationEntity> $activationKeys */
    #[OneToMany(targetEntity: UserActivationEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $activationKeys;

    /** @var Collection<int, UserAutoLoginEntity> $autoLogins */
    #[OneToMany(targetEntity: UserAutoLoginEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $autoLogins;

    /** @var Collection<int, UserEmailEntity> $emails */
    #[OneToMany(targetEntity: UserEmailEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $emails;

    // cascade: 'remove' on a ManyToMany cascades an actual ENTITY remove, not just a join-table
    // row delete - it made deleting one User delete every RoleEntity they had assigned (which then
    // transitively deleted every OTHER user who shared that role). Removing a role/user must only
    // drop the user_role join row, which Doctrine already does on its own.
    /** @var Collection<int, RoleEntity> $roles */
    #[ManyToMany(targetEntity: RoleEntity::class, mappedBy: 'users', cascade: ['persist'])]
    public Collection $roles;

    public function __construct(DateTimeImmutable $now)
    {
        $this->uuid = Uuid::uuid4();

        $this->passwords = new ArrayCollection();
        $this->roles = new ArrayCollection();
        $this->activationKeys = new ArrayCollection();
        $this->autoLogins = new ArrayCollection();
        $this->emails = new ArrayCollection();
        $this->passwordRequests = new ArrayCollection();

        $this->createdAt = $now;
        $this->updatedAt = null;
        $this->newSessionKey();
    }

    public function newSessionKey() : void
    {
        $this->sessionKey = Random::generate(32, '0-9a-f');
    }

    public function addRoleEntity(RoleEntity $roleEntity) : void
    {
        $this->roles->add($roleEntity);
        $roleEntity->users->add($this);
    }

    public function removeRoleEntity(RoleEntity $roleEntity) : void
    {
        $this->roles->removeElement($roleEntity);
        $roleEntity->users->removeElement($this);
    }

    public function addUserPasswordEntity(UserPasswordEntity $userPasswordEntity) : void
    {
        $this->passwords->add($userPasswordEntity);
    }

    public function addUserPasswordRequestEntity(UserPasswordRequestEntity $userPasswordRequestEntity) : void
    {
        $this->passwordRequests->add($userPasswordRequestEntity);
    }

    public function addUserActivationEntity(UserActivationEntity $userActivationEntity) : void
    {
        $this->activationKeys->add($userActivationEntity);
    }

    /**
     * Call after an administrator saved the account: one he activated, or deactivated, has no waiting activation any more
     * (neither the old link nor a new one may activate it again). A registration he left inactive keeps it.
     */
    public function forgetActivationDecidedByAdmin(bool $wasActive) : void
    {
        if ($wasActive || $this->isActive) {
            $this->activationKeys->clear();
        }
    }

    public function addAutoLoginEntity(UserAutoLoginEntity $autoLoginEntity) : void
    {
        $this->autoLogins->add($autoLoginEntity);
    }

    public function addUserEmailEntity(UserEmailEntity $userEmailEntity) : void
    {
        $this->emails->add($userEmailEntity);
    }

    public function changePassword(#[\SensitiveParameter] string $password, DateTimeImmutable $now) : void
    {
        $this->password = $password;

        $userPassword = new UserPasswordEntity($now);
        $userPassword->user = $this;
        $userPassword->password = $password;

        $this->addUserPasswordEntity($userPassword);
    }

    public function changeEmail(string $email, DateTimeImmutable $now) : void
    {
        $this->email = $email;

        $userEmail = new UserEmailEntity($now);
        $userEmail->user = $this;
        $userEmail->email = $email;

        $this->addUserEmailEntity($userEmail);
    }
}
