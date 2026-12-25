<?php declare(strict_types=1);

namespace Tests\Integration;

use App\ConsoleModule\Commands\CreateAdminCommand;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\IntegrationTester;

/**
 * `app:create-admin`: the first administrator of a new installation (fixtures are a development tool).
 */
class CreateAdminCommandCest
{
    public function anActiveAdministratorWhoCanSignInIsCreated(IntegrationTester $I) : void
    {
        $tag = 'createadmin' . random_int(100000, 999999);

        $code = $this->tester($I, [IntegrationTester::PASSWORD, IntegrationTester::PASSWORD])->execute($this->arguments($tag));

        $I->assertSame(Command::SUCCESS, $code);
        $user = $I->em()->getRepository(UserEntity::class)->findOneByUsername($tag);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
        $I->assertTrue($user->isActive);
        $roles = [];

        foreach ($user->roles as $role) {
            $roles[] = $role->name;
        }

        $I->assertSame([BuiltInRole::Admin->value], $roles);
        $I->login($tag, IntegrationTester::PASSWORD);
    }

    public function nothingIsCreatedForWeakPasswordTypoOrTakenName(IntegrationTester $I) : void
    {
        $tag = 'createadminno' . random_int(100000, 999999);
        $taken = $I->createUser('createadmintaken');

        $weak = $this->tester($I, ['abc', 'abc']);
        $I->assertSame(Command::FAILURE, $weak->execute($this->arguments($tag)));

        $typo = $this->tester($I, [IntegrationTester::PASSWORD, IntegrationTester::PASSWORD . 'x']);
        $I->assertSame(Command::FAILURE, $typo->execute($this->arguments($tag)));

        $same = $this->tester($I, [IntegrationTester::PASSWORD, IntegrationTester::PASSWORD]);
        $I->assertSame(Command::FAILURE, $same->execute($this->arguments($taken->username)));

        $I->assertNull($I->em()->getRepository(UserEntity::class)->findOneByUsername($tag));
    }

    /**
     * @param list<string> $inputs
     */
    private function tester(IntegrationTester $I, array $inputs) : CommandTester
    {
        $tester = new CommandTester($I->grabService(CreateAdminCommand::class));
        $tester->setInputs($inputs);

        return $tester;
    }

    /**
     * @return array<string, string>
     */
    private function arguments(string $username) : array
    {
        return [
            'username' => $username,
            'email' => $username . '@example.com',
            'name' => 'First',
            'surname' => 'Admin',
        ];
    }
}
