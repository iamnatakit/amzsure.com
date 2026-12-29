<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\Account;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,NotFoundHttpException};
final class OwnerScope
{
    public function __construct(private Security $security) {}
    public function actor(): Account
    {
        $user=$this->security->getUser();
        if (!$user instanceof Account || !$user->isActive()) throw new AccessDeniedHttpException();
        return $user;
    }
    public function filter(): array { return $this->security->isGranted('ROLE_ADMIN')?[]:['owner'=>$this->actor()]; }
    public function assert(Account $owner): void
    {
        if (!$this->security->isGranted('ROLE_ADMIN') && $owner->getId()!==$this->actor()->getId()) throw new NotFoundHttpException();
    }
}
