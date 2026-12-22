<?php declare(strict_types=1);

namespace App\Model\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;

#[Entity()]
#[Table(name: 'user_password_request', options: ['comment' => 'User forgotten passwords requests'])]
#[UniqueConstraint(name: 'UK__User_password_request__Forget_key_hash', columns: ['forget_key_hash'])]
class UserPasswordRequestEntity
{
    #[Id()]
    #[GeneratedValue()]
    #[Column(type: Types::BIGINT, options: ['comment' => 'ID'])]
    public int $id;

    #[ManyToOne(targetEntity: UserEntity::class, inversedBy: 'passwordRequests', cascade: ['persist'])]
    #[JoinColumn(unique: true, nullable: false, onDelete: 'CASCADE', options: ['comment' => 'User ID'])]
    public UserEntity $user;

    #[Column(type: Types::STRING, length: 64, options: ['comment' => 'SHA-256 of the key in the link'])]
    public string $forgetKeyHash;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Key is valid until'])]
    public DateTimeImmutable $validUntil;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Created at'])]
    public DateTimeImmutable $createdAt;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true, options: ['comment' => 'Updated at'])]
    public ?DateTimeImmutable $updatedAt;

    public function __construct(DateTimeImmutable $now)
    {
        $this->validUntil = $now->modify('+1 day');
        $this->createdAt = $now;
        $this->updatedAt = null;
    }
}
