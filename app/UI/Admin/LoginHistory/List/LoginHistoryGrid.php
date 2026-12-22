<?php declare(strict_types=1);

namespace App\UI\Admin\LoginHistory\List;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use App\UI\Grid\GridTimeFormatter;
use App\UI\Grid\IdFilterCondition;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Datagrid;
use Doctrine\ORM\QueryBuilder;
use Nette\Http\IPAddress;
use Nette\Localization\Translator;

/**
 * The successful sign ins of all users, read only.
 *
 * @package App\UI\Admin\LoginHistory\List
 */
class LoginHistoryGrid
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly Translator             $translator,
        private readonly GridTimeFormatter      $timeFormatter,
    )
    {
    }

    public function createGrid() : Datagrid
    {
        $grid = new SecuredDatagrid();
        $grid->setDataSource($this->createDataSource());
        $grid->setDefaultPerPage(20);
        $grid->setTranslator($this->translator);
        $grid->setColumnsHideable();
        $grid->setDefaultSort(['createdAt' => 'DESC']);

        $grid->addColumnNumber('id', 'admin-loginHistory-list.id.name')
            ->setDefaultHide(true)
            ->setSortable(true)
            ->setFilterText()
            ->setCondition(new IdFilterCondition('_login.id'));

        $grid->addColumnText('createdAt', 'admin-loginHistory-list.createdAt')
            ->setRenderer(
                function (UserLoginEntity $login) : string {
                    return $this->timeFormatter->format($login->createdAt);
                },
            )
            ->setSortable(true);

        $grid->addColumnText('username', 'admin-loginHistory-list.user')
            ->setRenderer(fn (UserLoginEntity $login) : string => $login->user->username)
            ->setSortable('_user.username')
            ->setFilterText('_user.username');

        // the items of a select filter are not translated by the datagrid
        $methods = ['' => (string) $this->translator->translate('admin-loginHistory-list.method.all')];

        foreach (LoginMethod::cases() as $method) {
            $methods[$method->value] = (string) $this->translator->translate('admin-loginHistory-list.method.' . $method->value);
        }

        $grid->addColumnText('method', 'admin-loginHistory-list.method.name')
            ->setRenderer(
                fn (UserLoginEntity $login) : string => (string) $this->translator->translate('admin-loginHistory-list.method.' . $login->method->value)
            )
            ->setSortable(true)
            ->setFilterSelect($methods);

        $grid->addColumnText('ipAddress', 'admin-loginHistory-list.ipAddress')
            ->setSortable(true)
            ->setFilterText()
            ->setCondition($this->filterByAddress(...));

        $columns = ['countryCode', 'city', 'browser', 'browserVersion', 'platform'];

        foreach ($columns as $column) {
            $text = $grid->addColumnText($column, 'admin-loginHistory-list.' . $column);
            $text->setSortable(true);
            $text->setFilterText();
        }

        $grid->addColumnText('userAgent', 'admin-loginHistory-list.userAgent')
            ->setDefaultHide(true)
            ->setFilterText();

        return $grid;
    }

    private function createDataSource() : QueryBuilder
    {
        return $this->em
            ->getRepository(UserLoginEntity::class)
            ->createQueryBuilder('_login')
            ->addSelect('_user')
            ->innerJoin('_login.user', '_user');
    }

    /**
     * The column is `inet`: it has no LIKE, and PostgreSQL refuses a value that is no address. Only a whole address finds rows.
     */
    private function filterByAddress(QueryBuilder $queryBuilder, mixed $value) : void
    {
        $value = is_string($value) ? trim($value) : '';

        if (!IPAddress::isValid($value)) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $queryBuilder->andWhere('_login.ipAddress = :ipAddress')
            ->setParameter('ipAddress', $value);
    }
}
