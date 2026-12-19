<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

use App\Repository\Faq\FaqRepository;
use App\Repository\Site\SiteRepository;
use Symfony\Component\Uid\Uuid;

use function array_filter;
use function array_merge;
use function array_multisort;
use function htmlspecialchars;
use function implode;
use function trim;

use const SORT_ASC;
use const SORT_STRING;

class Faq extends AbstractCmsEmbed
{
    public const string ID    = 'faq';
    public const string LABEL = 'FAQs';
    public const string HELP  = 'FAQ Embed Content';
    public const bool ACTIVE  = true;

    public function __construct(
        private readonly SiteRepository $siteRepository,
        private readonly FaqRepository $faqRepository,
    ) {
    }

    public function render(array $params = []): ?string
    {
        return $this->twig->render($this->resolveRenderTemplate(), $params);
    }

    public function getParams(array $context = []): array
    {
        $items  = [];
        $labels = [];
        $siteId = ($context[self::CONTEXT_SITE_ID] ?? null) instanceof Uuid ? $context[self::CONTEXT_SITE_ID] : null;
        $site   = $siteId ? $this->siteRepository->findOneById($siteId) : null;

        if ($site) {
            foreach ($this->faqRepository->findAllBySiteId($siteId) as $faq) {
                $rows   = [];
                $rows[] = trim($faq->getTitle() ?? 'No Title');
                $rows[] = !$this->isActive() ? '(inactive)' : null;
                $label  = implode(' ', array_filter($rows));

                $items[]  = [$label ?: (self::ID . ':: ' . (string) $faq->getId()), (string) $faq->getSlug()];
                $labels[] = $label;
            }

            // sort by label
            array_multisort($labels, SORT_STRING, SORT_ASC, $items);
        }

        $params = [];

        if ($site ?? null) {
            //            $params[] = [
            //                'id'           => 'site-id',
            //                'type'         => 'text',
            //                'label'        => 'Site Id',
            //                'default'      => $site->getId()->toString(),
            //                'replace_help' => false, // custom parameter: show selected value as help
            //                'hidden'       => true,
            //            ];
            $params[] = [
                'id'           => 'site-label',
                'type'         => 'text',
                'label'        => 'Site',
                'default'      => htmlspecialchars($site->getTitle() ?? $site->getDomain()),
                'replace_help' => true, // custom parameter: show selected value as help
                'hidden'       => true,
            ];
        }

        return array_merge($params, [
            [
                'id'           => 'faq-slug',
                'type'         => 'select',
                'label'        => static::LABEL,
                'default'      => null,
                'replace_help' => true, // custom parameter: show selected value as help
                'items'        => $items,
            ],
        ]);
    }
}
