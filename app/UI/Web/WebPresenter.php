<?php declare(strict_types=1);

namespace App\UI\Web;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\UI\LocalizedPresenter;

/**
 * A page of the public part: its layout has the navigation, which needs the signed in user (the link to the profile).
 */
abstract class WebPresenter extends LocalizedPresenter
{
    private EntityManagerDecorator $navigationEntityManager;

    public function injectNavigationEntityManager(EntityManagerDecorator $em) : void
    {
        $this->navigationEntityManager = $em;
    }

    protected function beforeRender() : void
    {
        parent::beforeRender();

        $id = $this->getUser()->getId();

        $this->getTemplate()->signedInUser = $this->getUser()->isLoggedIn() && is_scalar($id)
            ? $this->navigationEntityManager->getRepository(UserEntity::class)->findOneBy(['id' => $id])
            : null;
    }
}
