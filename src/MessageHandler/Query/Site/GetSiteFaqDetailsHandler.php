<?php

declare(strict_types=1);

namespace App\MessageHandler\Query\Site;

use App\Contract\MessageHandler\QueryHandlerInterface;
use App\DTO\Entity\Site\FaqDTO;
use App\DTOFactory\Entity\Site\FaqDTOFactory;
use App\DTOFactory\Entity\Site\FaqItemDTOFactory;
use App\Entity\Faq\Faq;
use App\Entity\Faq\FaqItem;
use App\Exception\Security\AccessDeniedException;
use App\Exception\Validation\EntityNotFoundException;
use App\Message\Query\Site\GetSiteFaqDetailsQuery;
use App\Repository\Faq\FaqItemRepository;
use App\Repository\Faq\FaqRepository;
use App\Security\Voter\ApiSite\FaqVoter;
use App\Security\Voter\VoterSubject;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_map;

readonly class GetSiteFaqDetailsHandler implements QueryHandlerInterface
{
    public function __construct(
        private Security $security,
        private TranslatorInterface $translator,
        private FaqRepository $faqRepository,
        private FaqDTOFactory $faqDTOFactory,
        private FaqItemRepository $faqItemRepository,
        private FaqItemDTOFactory $faqItemDTOFactory,
    ) {
    }

    public function __invoke(GetSiteFaqDetailsQuery $query): FaqDTO
    {
        $siteId = $query->user->siteId;
        $token  = $query->user->token;

        /** @var Faq $faq @ */
        if (!$faq = $this->faqRepository->findOneActiveBySiteIdAndTokenAndSlug($siteId, $token, $query->faqSlug)) {
            throw new EntityNotFoundException($this->translator->trans(id: 'PAGE.NOT_FOUND', domain: 'validators'));
        }

        if (!$this->security->isGranted(FaqVoter::VIEW, new VoterSubject($siteId, $faq))) {
            throw new AccessDeniedException($this->translator->trans(id: 'SECURITY.ACCESS_DENIED', domain: 'security'));
        }

        // faq items
        $items = array_map(fn (FaqItem $faqItem) => $this->faqItemDTOFactory->fromEntity($faqItem),
            $this->faqItemRepository->findAllActiveBySiteIdAndTokenAndFaqId($siteId, $token, $faq->getId())
        );

        return $this->faqDTOFactory->fromEntity($faq, [
            FaqDTOFactory::CONTEXT_ITEMS => $items,
        ]);
    }
}
