<?php declare(strict_types=1);

namespace App\UI\Web\User\LoginHistory;

use App\Core\Attribute\RequiresLogin;
use App\Core\SignedInUser;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserLoginEntity;
use Nette\Application\UI\Presenter;
use Nette\Utils\Paginator;

/**
 * The own sign ins of the signed in user, the newest first. There is no id in the address: nobody else's can be asked for.
 *
 * @package App\UI\Web\User\LoginHistory
 */
#[RequiresLogin]
class LoginHistoryPresenter extends Presenter
{
    public const int PER_PAGE = 20;

    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly EntityManagerDecorator $em,
    )
    {
        parent::__construct();
    }

    public function renderDefault(int $page = 1) : void
    {
        $logins = $this->em->getRepository(UserLoginEntity::class);
        $own = ['user' => $this->signedInUser->id()];

        $paginator = new Paginator();
        $paginator->setItemsPerPage(self::PER_PAGE);
        $paginator->setItemCount($logins->count($own));
        // out of the range is the first / the last page
        $paginator->setPage($page);

        $this->getTemplate()->paginator = $paginator;
        $this->getTemplate()->logins = $logins
            ->createQueryBuilder('_login')
            ->where('_login.user = :user')
            ->setParameter(
                'user',
                $this->signedInUser
                    ->id(),
            )
            ->orderBy('_login.createdAt', 'DESC')
            ->addOrderBy('_login.id', 'DESC')
            ->setFirstResult($paginator->getOffset())
            ->setMaxResults($paginator->getLength())
            ->getQuery()
            ->getResult();
    }
}
