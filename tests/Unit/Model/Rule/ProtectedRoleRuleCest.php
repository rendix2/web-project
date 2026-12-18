<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\ProtectedRoleRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * ProtectedRoleRule: the role Admin is kept as it is; every other role is free.
 */
class ProtectedRoleRuleCest
{
    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('names')]
    public function onlyTheAdminRoleIsProtected(UnitTester $I, Example $example) : void
    {
        $name = $example[0];
        assert(is_string($name));

        $I->assertSame($example[1], new ProtectedRoleRule()->isProtected($name), 'Role: "' . $name . '"');
    }

    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('renames')]
    public function aProtectedRoleMayOnlyKeepItsName(UnitTester $I, Example $example) : void
    {
        $current = $example[0];
        $new = $example[1];
        assert(is_string($current) && is_string($new));

        $I->assertSame($example[2], new ProtectedRoleRule()->mayRename($current, $new), $current . ' -> ' . $new);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function names() : array
    {
        return [
            'Admin' => ['Admin', true],
            'Normal' => ['Normal', false],
            'a custom role' => ['Editors', false],
            'other case is another role (the database allows one admin in any case)' => ['admin', false],
            'with a space' => ['Admin ', false],
            'empty' => ['', false],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    protected function renames() : array
    {
        return [
            'Admin stays Admin' => ['Admin', 'Admin', true],
            'Admin to another name' => ['Admin', 'Boss', false],
            'Admin to the same name in another case' => ['Admin', 'admin', false],
            'Admin to empty' => ['Admin', '', false],
            'another role to Admin' => ['Editors', 'Admin', true],
            'another role to another name' => ['Editors', 'Writers', true],
            'another role keeps its name' => ['Editors', 'Editors', true],
        ];
    }
}
