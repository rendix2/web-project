<?php declare(strict_types=1);

namespace App\Model\Entity;

use App\Database\Types\IpAddressType;
use App\Model\Enum\LoginMethod;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;

/**
 * A successful sign in (App\Service\LoginLogService). The failed ones are UserLoginAttemptEntity.
 */
#[Entity()]
#[Table(name: 'user_login', options: ['comment' => 'Successful sign ins of the users'])]
#[Index(name: 'K__User_login__User_id', columns: ['user_id'])]
class UserLoginEntity
{
    #[Id()]
    #[GeneratedValue()]
    #[Column(type: Types::BIGINT, options: ['comment' => 'ID'])]
    public int $id;

    #[ManyToOne(targetEntity: UserEntity::class, cascade: ['persist'])]
    #[JoinColumn(nullable: false, onDelete: 'CASCADE', options: ['comment' => 'User ID'])]
    public UserEntity $user;

    #[Column(type: Types::STRING, length: 32, enumType: LoginMethod::class, options: ['comment' => 'How the user signed in'])]
    public LoginMethod $method;

    #[Column(type: IpAddressType::NAME, options: ['comment' => 'IP address'])]
    public string $ipAddress;

    #[Column(type: Types::STRING, length: 16, nullable: true, options: ['comment' => 'Country code'])]
    public ?string $countryCode;

    #[Column(type: Types::STRING, length: 255, nullable: true, options: ['comment' => 'City'])]
    public ?string $city;

    #[Column(type: Types::STRING, length: 64, nullable: true, options: ['comment' => 'Browser'])]
    public ?string $browser;

    #[Column(type: Types::STRING, length: 64, nullable: true, options: ['comment' => 'Browser version'])]
    public ?string $browserVersion;

    #[Column(type: Types::STRING, length: 64, nullable: true, options: ['comment' => 'Operating system'])]
    public ?string $platform;

    #[Column(type: Types::STRING, length: 1024, nullable: true, options: ['comment' => 'User-Agent header'])]
    public ?string $userAgent;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Created at'])]
    public DateTimeImmutable $createdAt;

    public function __construct(DateTimeImmutable $now)
    {
        $this->countryCode = null;
        $this->city = null;
        $this->browser = null;
        $this->browserVersion = null;
        $this->platform = null;
        $this->userAgent = null;
        $this->createdAt = $now;
    }
}
