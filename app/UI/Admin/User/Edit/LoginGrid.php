<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use App\UI\Grid\GridTimeFormatter;
use App\UI\Grid\IdFilterCondition;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Datagrid;
use Doctrine\ORM\QueryBuilder;
use Nette\Localization\Translator;

/**
 * The successful sign ins of one user, read only. All users: App\UI\Admin\LoginHistory\List\LoginHistoryGrid.
 *
 * @package App\UI\Admin\User\Edit
 */
class LoginGrid
{
    private UserEntity $userEntity;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly Translator             $translator,
        private readonly GridTimeFormatter      $timeFormatter,
    )
    {
    }

    public function setUserEntity(UserEntity $userEntity) : LoginGrid
    {
        $this->userEntity = $userEntity;

        return $this;
    }

    public function create() : Datagrid
    {
        $grid = new SecuredDatagrid();
        $grid->setDataSource($this->createDataSource());
        $grid->setDefaultPerPage(10);
        $grid->setTranslator($this->translator);
        $grid->setColumnsHideable();
        $grid->setDefaultSort(['createdAt' => 'DESC']);

        $grid->addColumnNumber('id', 'admin-user-edit.loginGrid.id')
            ->setDefaultHide(true)
            ->setSortable(true)
            ->setFilterText()
            ->setCondition(new IdFilterCondition('_login.id'));

        $grid->addColumnText('createdAt', 'admin-user-edit.loginGrid.createdAt')
            ->setRenderer(
                function (UserLoginEntity $login) : string {
                    return $this->timeFormatter->format($login->createdAt);
                },
            )
            ->setSortable(true);

        // the items of a select filter are not translated by the datagrid
        $methods = ['' => (string) $this->translator->translate('admin-user-edit.loginGrid.method.all')];

        foreach (LoginMethod::cases() as $method) {
            $methods[$method->value] = (string) $this->translator->translate('admin-user-edit.loginGrid.method.' . $method->value);
        }

        $grid->addColumnText('method', 'admin-user-edit.loginGrid.method.name')
            ->setRenderer(
                fn (UserLoginEntity $login) : string => (string) $this->translator->translate('admin-user-edit.loginGrid.method.' . $login->method->value)
            )
            ->setSortable(true)
            ->setFilterSelect($methods);

        $columns = ['ipAddress', 'countryCode', 'city', 'browser', 'browserVersion', 'platform'];

        foreach ($columns as $column) {
            $grid->addColumnText($column, 'admin-user-edit.loginGrid.' . $column)
                ->setSortable(true);
        }

        return $grid;
    }

    private function createDataSource() : QueryBuilder
    {
        return $this->em
            ->getRepository(UserLoginEntity::class)
            ->createQueryBuilder('_login')
            ->where('_login.user = :user')
            ->setParameter('user', $this->userEntity);
    }
}
