<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Contract\CmsEmbed\CmsEmbedInterface;
use App\Contract\Dictionary\ApiDocTag;
use App\DTO\Collection\CmsEmbedCollectionDTO;
use App\DTOFactory\CmsEmbed\CmsEmbedDTOFactory;
use App\Service\CmsEmbed\Helper\CmsEmbedCollection;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

class CmsEmbedAdminController extends AbstractController
{
    #[Route(
        path: '/admin/api/cms-embeds',
        name: 'api.admin.cms_embed.collection',
        options: ['expose' => true],
        methods: ['GET']
    )]
    #[OA\Response(
        response: 200,
        description: 'Returns cms-embed collection',
        content: new OA\JsonContent(
            ref: new Model(
                type: CmsEmbedCollectionDTO::class,
                groups: [
                    'cms_embed_collection',
                ],
            )
        )
    )]
    #[OA\Response(ref: '#/components/responses/invalid_json', response: '400')]
    #[OA\Response(ref: '#/components/responses/unauthorized', response: '401')]
    #[OA\Response(ref: '#/components/responses/forbidden', response: '403')]
    #[OA\Tag(name: ApiDocTag::ADMIN)]
    public function __invoke(
        Request $request,
        CmsEmbedCollection $cmsEmbedCollection,
        CmsEmbedDTOFactory $cmsEmbedDTOFactory,
    ): JsonResponse {
        $siteId = Uuid::isValid($request->query->get('site_id') ?? '')
                ? Uuid::fromString($request->query->get('site_id'))
                : null;

        $items     = [];
        $cmsEmbeds = $cmsEmbedCollection->getCmsEmbeds();

        foreach ($cmsEmbeds as $cmsEmbed) {
            $items[] = $cmsEmbedDTOFactory->fromCmsEmbed($cmsEmbed, [
                CmsEmbedInterface::CONTEXT_SITE_ID => $siteId,
            ]);
        }

        $dto = new CmsEmbedCollectionDTO($items);

        return $this->json(
            data: $dto,
            context: ['groups' => ['cms_embed_collection']],
        );
    }
}
