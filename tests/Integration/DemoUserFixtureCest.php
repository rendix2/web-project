<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Fixtures\DemoUserFixture;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Entity\UserPasswordEntity;
use Codeception\Attribute\Group;
use Nette\DI\Container;
use Tests\Support\IntegrationTester;

/**
 * The fixtures are not loaded by the tests, so the demo user is loaded here, inside a transaction that is rolled back.
 */
// serial (`make test-parallel`): removes and creates the same user as a loaded database has
#[Group('serial')]
class DemoUserFixtureCest
{
    public function theDemoUserHasHistory(IntegrationTester $I) : void
    {
        $em = $I->em();
        $em->getConnection()->beginTransaction();

        try {
            $existing = $em->getRepository(UserEntity::class)->findOneByUsername(DemoUserFixture::USERNAME);

            if ($existing !== null) {
                $em->remove($existing);
                $em->flush();
                $em->clear();
            }

            $fixture = new DemoUserFixture();
            $fixture->setContainer($I->grabService(Container::class));
            $fixture->load($em);
            $em->clear();

            $user = $em->getRepository(UserEntity::class)->findOneByUsername(DemoUserFixture::USERNAME);
            $I->assertNotNull($user);

            $counts = [];

            $entities = [UserLoginEntity::class, UserPasswordEntity::class, UserEmailEntity::class, UserAutoLoginEntity::class];

            foreach ($entities as $entity) {
                $counts[] = $em->getRepository($entity)->count(['user' => $user]);
            }

            $I->assertSame([DemoUserFixture::SIGN_INS, 6, 5, 3], $counts);
        } finally {
            $em->getConnection()->rollBack();
            $em->clear();
        }
    }
}
