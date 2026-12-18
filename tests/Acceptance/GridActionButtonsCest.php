<?php declare(strict_types=1);

namespace Tests\Acceptance;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use PHPUnit\Framework\Assert;
use Tests\Support\AcceptanceTester;

/**
 * Every button of the action column of a grid has the same size, measured in the browser: "delete" was bigger than the rest.
 */
class GridActionButtonsCest
{
    public function theActionButtonsOfGridHaveOneSize(AcceptanceTester $I) : void
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);
        $user = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        Assert::assertNotNull($user);

        $I->amOnPage('/web.user.login/');
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->wait(1);

        $pages = ['/admin.role.list/', '/admin.user.list/', '/admin.user.edit/default/' . $user->uuid];

        foreach ($pages as $page) {
            $I->amOnPage($page);
            $I->wait(1);

            /** @var list<string> $sizes */
            $sizes = $I->executeJS(
                'return [...new Set([...document.querySelectorAll("td.col-action .btn")'
                . '].map((button) => Math.round(button.getBoundingClientRect().height) + "px " + getComputedStyle(button).fontSize))];'
            );

            Assert::assertCount(1, $sizes, $page . ': ' . implode(', ', $sizes));
        }
    }
}
