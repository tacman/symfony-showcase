<?php

namespace App\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\OidcAuthorizationRequestEvent;

/**
 * Speakers sign up at the identity provider, never in the app: a link to the OIDC login with
 * "?signup=1" asks the provider to show its registration form instead of the sign-in form
 * (prompt=create, OpenID Connect Prompt Create 1.0). The app creates the user on their first login.
 */
#[AsEventListener]
final class OidcSignUpListener
{
    public function __invoke(OidcAuthorizationRequestEvent $event): void
    {
        if ($event->getRequest()->query->getBoolean('signup')) {
            $event->setParam('prompt', 'create');
        }
    }
}
