<?php

declare(strict_types=1);

namespace App\Repository\Faq;

use App\Contract\Repository\FindByIdInterface;
use App\Entity\Faq\FaqItem;
use App\Repository\Traits\PositionRepositoryTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

use function array_flip;
use function array_map;
use function usort;

/**
 * @method FaqItem|null find($id, $lockMode = null, $lockVersion = null)
 * @method FaqItem|null findOneBy(array $criteria, array $orderBy = null)
 * @method FaqItem[]    findAll()
 * @method FaqItem[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class FaqItemRepository extends ServiceEntityRepository implements FindByIdInterface
{
    use PositionRepositoryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FaqItem::class);
    }

    public function findOneById(Uuid $id): ?FaqItem
    {
        return $this->find($id);
    }

    /** @return array<int, FaqItem> */
    public function findAllActiveBySiteIdAndTokenAndFaqId(Uuid $siteId, string $token, Uuid $faqId): array
    {
        $qb = $this->createQueryBuilder('fi')
            ->join('fi.faq', 'f', Join::WITH, 'f.id = :faqId AND f.active = :faqActive')
            ->join('f.site', 's', Join::WITH, 's.id = :siteId AND s.token = :token')
            ->setParameter('faqActive', true)
            ->setParameter('siteId', $siteId->toBinary())
            ->setParameter('token', $token)
            ->andWhere('s.active = :siteActive')->setParameter('siteActive', true)
            ->andWhere('f.id = :faqId')->setParameter('faqId', $faqId->toBinary());

        return $qb->getQuery()
            ->getResult();
    }

    /**
     * @param list<Uuid> $faqIds
     *
     * @return list<FaqItem> grouped by FAQ in the order of $faqIds, then by position
     */
    public function findByFaqIds(array $faqIds): array
    {
        $items = $this->createQueryBuilder('fi')
            ->andWhere('fi.faq IN (:faqIds)')
            ->setParameter('faqIds', array_map(static fn (Uuid $id) => $id->toBinary(), $faqIds), ArrayParameterType::BINARY)
            ->orderBy('fi.position', 'ASC')
            ->addOrderBy('fi.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        $order = array_flip(array_map('strval', $faqIds));
        usort($items, static fn (FaqItem $a, FaqItem $b) => $order[(string) $a->getFaq()->getId()] <=> $order[(string) $b->getFaq()->getId()]);

        return $items;
    }

    /**
     * @param list<Uuid> $ids
     *
     * @return list<FaqItem> the ones which belong to the site
     */
    public function findByIdsAndSiteId(array $ids, Uuid $siteId): array
    {
        return $this->createQueryBuilder('fi')
            ->join('fi.faq', 'f')
            ->andWhere('fi.id IN (:ids)')
            ->andWhere('f.site = :siteId')
            ->setParameter('ids', array_map(static fn (Uuid $id) => $id->toBinary(), $ids), ArrayParameterType::BINARY)
            ->setParameter('siteId', $siteId->toBinary())
            ->getQuery()
            ->getResult();
    }
}
