<?php

declare(strict_types=1);

namespace App\Repository\Faq;

use App\Contract\Repository\FindByIdInterface;
use App\Entity\Faq\FaqItem;
use App\Repository\Traits\PositionRepositoryTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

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
}
