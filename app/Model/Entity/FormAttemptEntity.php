<?php declare(strict_types=1);

namespace App\Model\Entity;

use App\Database\Types\IpAddressType;
use App\Model\Enum\FormAttemptType;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\Table;

/**
 * class FormAttemptEntity
 *
 * One use of a rate limited public form.
 *
 * @package App\Model\Entity
 */
#[Entity()]
#[Table(name: 'form_attempt', options: ['comment' => 'Attempts of rate limited public forms'])]
#[Index(name: 'K__Form_attempt__Type_ip_address_created_at', columns: ['type', 'ip_address', 'created_at'])]
#[Index(name: 'K__Form_attempt__Type_email_created_at', columns: ['type', 'email', 'created_at'])]
class FormAttemptEntity
{
    #[Id()]
    #[GeneratedValue()]
    #[Column(type: Types::BIGINT, unique: true, options: ['comment' => 'ID'])]
    public int $id;

    #[Column(type: Types::STRING, length: 32, enumType: FormAttemptType::class, options: ['comment' => 'Form'])]
    public FormAttemptType $type;

    #[Column(type: Types::STRING, length: 512, options: ['comment' => 'Email'])]
    public string $email;

    #[Column(type: IpAddressType::NAME, nullable: false, options: ['comment' => 'IP Address'])]
    public string $ipAddress;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Created at'])]
    public DateTimeImmutable $createdAt;

    public function __construct(DateTimeImmutable $now)
    {
        $this->createdAt = $now;
    }
}
