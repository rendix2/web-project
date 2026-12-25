<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use Tests\Support\IntegrationTester;

/**
 * The cleanup deletes accounts without a sign of use (AccountUseService): a new relation to a user must be asked there, or be listed
 * here as one that says nothing about use.
 */
class AccountUseCoversEveryRelationCest
{
    /** asked by AccountUseService::isUsed() */
    private const array ASKED = [UserLoginEntity::class];

    /**
     * What a registration creates or a guest can ask for, and the roles; "stay logged in" and a change of the e-mail exist only
     * after a sign in, which is recorded as UserLoginEntity.
     */
    private const array NOT_A_TRACE = [
        RoleEntity::class,
        UserActivationEntity::class,
        UserAutoLoginEntity::class,
        UserEmailChangeRequestEntity::class,
        UserEmailEntity::class,
        UserPasswordEntity::class,
        UserPasswordRequestEntity::class,
    ];

    public function everyRelationToUserIsKnown(IntegrationTester $I) : void
    {
        $related = [];
        $all = $I->grabService(EntityManagerDecorator::class)
            ->getMetadataFactory()
            ->getAllMetadata();

        foreach ($all as $metadata) {
            foreach ($metadata->getAssociationMappings() as $mapping) {
                if ($mapping->isOwningSide() && $mapping->targetEntity === UserEntity::class) {
                    $related[] = $metadata->getName();
                }
            }
        }

        $known = [...self::ASKED, ...self::NOT_A_TRACE];
        sort($related);
        sort($known);
        $I->assertSame($known, $related);
    }
}
