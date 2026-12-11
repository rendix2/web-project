<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\RoleEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;
use InvalidArgumentException;
use Tests\Support\IntegrationTester;

/**
 * The role Admin can never be deleted or renamed, by nobody: the database refuses it, whatever code asks. Every attempt runs in
 * its own transaction that is rolled back.
 */
class AdminRoleIsProtectedCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('attempts')]
    public function theDatabaseRefuses(IntegrationTester $I, Example $example) : void
    {
        $attempt = $example[0];
        $message = $example[1];
        assert(is_string($attempt) && is_string($message));

        $em = $I->em();
        $builder = $em->createQueryBuilder();

        // a bulk statement: no entity, no listener, only the database stands in the way
        $query = match ($attempt) {
            'delete' => $builder->delete(RoleEntity::class, '_role'),
            'rename' => $builder->update(RoleEntity::class, '_role')->set('_role.name', ':new')->setParameter('new', 'Renamed'),
            'change case' => $builder->update(RoleEntity::class, '_role')->set('_role.name', ':new')->setParameter('new', 'admin'),
            default => throw new InvalidArgumentException($attempt),
        };
        $query->where('_role.name = :admin')->setParameter('admin', BuiltInRole::Admin->value);

        $em->getConnection()->beginTransaction();

        try {
            $query->getQuery()->execute();
            $I->fail('The database allowed: ' . $attempt);
        } catch (DbalException $exception) {
            $I->assertStringContainsString($message, $exception->getMessage());
        } finally {
            $em->getConnection()->rollBack();
        }
    }

    public function thereIsOnlyOneAdminButItsDescriptionMayChange(IntegrationTester $I) : void
    {
        $em = $I->em();
        $admin = $em->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);

        $em->getConnection()->beginTransaction();

        try {
            $admin->description = 'changed';
            $em->flush();

            $second = new RoleEntity(new DateTimeImmutable());
            $second->name = 'ADMIN';
            $second->description = 'a second one';
            $em->persist($second);

            $I->expectThrowable(DbalException\UniqueConstraintViolationException::class, static fn () => $em->flush());
        } finally {
            $em->getConnection()->rollBack();
        }
    }

    /**
     * @return list<array{string, string}>
     */
    protected function attempts() : array
    {
        return [
            ['delete', 'The role Admin cannot be deleted'],
            ['rename', 'The role Admin cannot be renamed'],
            ['change case', 'The role Admin cannot be renamed'],
        ];
    }
}
