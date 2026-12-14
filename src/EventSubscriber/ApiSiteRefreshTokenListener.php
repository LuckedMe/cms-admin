<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Security\ApiSiteAccessChecker;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * A refreshed JWT takes the site from the request headers, so it needs the same access check as login.
 */
#[AsEventListener]
final readonly class ApiSiteRefreshTokenListener
{
    public function __construct(
        private RequestStack $requestStack,
        private ApiSiteAccessChecker $siteAccessChecker,
    ) {
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        $request = $this->requestStack->getMainRequest();

        if ($request?->attributes->get('_route') !== 'api.site.auth.refresh_token') {
            return;
        }

        $this->siteAccessChecker->check($request, $event->getPassport()->getUser()->getUserIdentifier());
    }
}
