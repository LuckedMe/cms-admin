<?php

declare(strict_types=1);

namespace App\Security;

use App\Contract\Dictionary\User\UserRole;
use App\Exception\AppException;
use App\Exception\Security\AccessDeniedException;
use App\Exception\Validation\BadRequestException;
use App\Exception\Validation\EntityNotFoundException;
use App\Repository\Site\SiteRepository;
use App\Security\Authentication\ApiSiteLoginAuthenticator;
use App\Security\UserProvider\RegularUserProvider;
use Carbon\Carbon;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\InvalidTokenException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Checks that a user may get a JWT for the site named in the request headers.
 */
readonly class ApiSiteAccessChecker
{
    public function __construct(
        private TranslatorInterface $translator,
        private RegularUserProvider $userProvider,
        private SiteRepository $siteRepository,
    ) {
    }

    public function check(Request $request, ?string $userIdentifier): void
    {
        try {
            if (!$siteId = $request->headers->get(ApiSiteLoginAuthenticator::HEADER_SITE_ID)) {
                throw new BadRequestException($this->translator->trans(
                    id: 'SECURITY.HEADER_REQUIRED',
                    parameters: ['%HEADER%' => ApiSiteLoginAuthenticator::HEADER_SITE_ID],
                    domain: 'security',
                ));
            }

            if (!Uuid::isValid($siteId)) {
                throw new BadRequestException(
                    $this->translator->trans(
                        id: 'SECURITY.HEADER_INVALID',
                        parameters: ['%HEADER%' => ApiSiteLoginAuthenticator::HEADER_SITE_ID],
                        domain: 'security'
                    )
                );
            }

            if (!$token = $request->headers->get(ApiSiteLoginAuthenticator::HEADER_SITE_TOKEN)) {
                throw new BadRequestException(
                    $this->translator->trans(
                        id: 'SECURITY.HEADER_REQUIRED',
                        parameters: ['%HEADER%' => ApiSiteLoginAuthenticator::HEADER_SITE_TOKEN],
                        domain: 'security'
                    )
                );
            }

            // check the site exists
            if (!$site = $this->siteRepository->findOneActiveBySiteIdAndToken(Uuid::fromString($siteId), $token)) {
                throw new EntityNotFoundException(
                    $this->translator->trans(
                        id: 'SECURITY.SITE_NOT_FOUND',
                        parameters: ['%SITE%' => $siteId, '%TOKEN%' => $token],
                        domain: 'security'
                    )
                );
            }

            // check the site is not ExpireAt
            if ($site->getExpireAt() && $site->getExpireAt()->endOfDay() > Carbon::now()->endOfDay()) {
                throw new AccessDeniedException(
                    $this->translator->trans(
                        id: 'SECURITY.SITE_EXPIRED',
                        parameters: ['%SITE%' => (string) $site],
                        domain: 'security'
                    )
                );
            }

            // user is admin
            $isAdmin = ($user = $this->userProvider->loadUserByIdentifier($userIdentifier))
                && ($user->hasRole(UserRole::Admin->value) || $user->hasRole(UserRole::Supervisor->value));

            // when the user is not admin
            if (!$isAdmin
                // check the client belong to the site
                && !$this->siteRepository
                    ->findOneActiveBySiteIdAndTokenAndClientIdentifier(Uuid::fromString($siteId), $token, $userIdentifier)
            ) {
                throw new AccessDeniedException(
                    $this->translator->trans(
                        id: 'SECURITY.ACCESS_DENIED',
                        domain: 'security'
                    )
                );
            }
        } catch (BadRequestException|EntityNotFoundException|AccessDeniedException $e) {
            throw $e;
        } catch (AppException $e) {
            throw new InvalidTokenException($e->getMessage(), 0, $e);
        }
    }
}
