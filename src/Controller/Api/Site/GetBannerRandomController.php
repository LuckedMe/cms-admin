<?php

declare(strict_types=1);

namespace App\Controller\Api\Site;

use App\Contract\Dictionary\ApiDocTag;
use App\DTO\Entity\Site\BannerDTO;
use App\Message\Query\Site\GetBannerRandomQuery;
use App\Security\User\ApiSiteUser;
use App\Service\Log\AppLogger;
use App\Service\MessageBusHandler;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

class GetBannerRandomController extends AbstractController
{
    #[Route(
        path: '/api/sites/{id}/banners/random',
        name: 'api.site.banner.get-random',
        requirements: ['id' => Requirement::UUID],
        options: ['expose' => true],
        methods: ['GET']
    )]
    #[OA\Parameter(ref: '#/components/parameters/accept_language')]
    #[OA\Response(ref: '#/components/responses/error', response: Response::HTTP_UNPROCESSABLE_ENTITY)]
    #[OA\Response(ref: '#/components/responses/invalid_json', response: Response::HTTP_BAD_REQUEST)]
    #[OA\Response(ref: '#/components/responses/invalid_credentials', response: Response::HTTP_UNAUTHORIZED)]
    #[OA\Response(ref: '#/components/responses/forbidden', response: Response::HTTP_FORBIDDEN)]
    #[OA\Response(ref: '#/components/responses/not_found', response: Response::HTTP_NOT_FOUND)]
    #[OA\Response(
        response: Response::HTTP_OK,
        description: 'Return site random banner',
        content: new OA\JsonContent(
            ref: new Model(
                type: BannerDTO::class,
                groups: ['link_details', 'banner_details'],
            )
        )
    )]
    #[OA\Tag(name: ApiDocTag::SITES)]
    public function __invoke(
        Uuid $id,
        AppLogger $logger,
        Request $httpRequest,
        #[CurrentUser] ApiSiteUser $user,
        MessageBusHandler $messageBusHandler,
    ): JsonResponse {
        $logId = Uuid::v7();

        if ($user->isApiLogEnabled) {
            $context = ['siteId' => $user->siteId, 'request' => $httpRequest->query->all(), 'payload' => $user];
            $logger->debug('api.site.banner.get-random', $logger::contextFromRequest($httpRequest, $context, $logId));
        }

        /** @var BannerDTO $dto */
        $dto = $messageBusHandler->handleQuery(new GetBannerRandomQuery(user: $user));

        if ($user->isApiLogEnabled) {
            $logger->update($logId, ['response' => $dto]);
        }

        return $this->json(
            data: $dto,
            context: ['groups' => ['link_details', 'banner_details']]
        );
    }
}
