<?php

namespace App\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class AdminLoginRedirect
{
    public function __construct(
        private AccessDecisionManagerInterface $access,
        private UrlGeneratorInterface $urls,
    ) {
    }

    #[AsEventListener]
    public function onLogin(LoginSuccessEvent $event): void
    {
        if ($this->access->decide($event->getAuthenticatedToken(), ['ROLE_ADMIN'])) {
            $event->setResponse(new RedirectResponse($this->urls->generate('admin_users')));
        }
    }
}
