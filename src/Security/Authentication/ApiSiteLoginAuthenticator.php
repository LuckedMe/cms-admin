<?php

declare(strict_types=1);

namespace App\Security\Authentication;

use App\Security\ApiSiteAccessChecker;
use App\Security\UserProvider\RegularUserProvider;
use App\Service\Request\ApiRequestDetector;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Authentication\AuthenticationFailureHandler as LexikFailureHandler;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Authentication\AuthenticationSuccessHandler as LexikSuccessHandler;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;

class ApiSiteLoginAuthenticator extends AbstractAuthenticator
{
    public const string HEADER_SITE_ID    = 'X-Site-Id';
    public const string HEADER_SITE_TOKEN = 'X-Site-Token';

    public function __construct(
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly ApiRequestDetector $apiRequestDetector,
        private readonly RegularUserProvider $userProvider,
        private readonly ApiSiteAccessChecker $siteAccessChecker,

        #[Autowire(service: 'lexik_jwt_authentication.handler.authentication_failure')]
        private readonly LexikFailureHandler $jwtFailureHandler,

        #[Autowire(service: 'lexik_jwt_authentication.handler.authentication_success')]
        private readonly LexikSuccessHandler $jwtSuccessHandler,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return $this->apiRequestDetector->isApiRequest($request)
            && $request->attributes->get('_route') === 'api.site.auth.login';
    }

    public function authenticate(Request $request): Passport
    {
        $idClaim           = $this->jwtManager->getUserIdClaim();
        $payload[$idClaim] = $request->request->get($idClaim);

        $this->siteAccessChecker->check($request, $payload[$idClaim]);

        // create passport
        $passport = new Passport(
            new UserBadge(
                (string) $payload[$idClaim],
                fn ($userIdentifier) => $this->userProvider->loadUserByIdentifier($userIdentifier),
            ),
            new PasswordCredentials($request->request->getString('password'))
        );

        $passport->setAttribute('payload', $payload);

        return $passport;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return $this->jwtFailureHandler->onAuthenticationFailure($request, $exception);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return $this->jwtSuccessHandler->onAuthenticationSuccess($request, $token);
    }
}
