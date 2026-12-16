<?php

declare(strict_types=1);

namespace App\Repository\Faq;

use App\Contract\Repository\FindByIdInterface;
use App\Entity\Faq\Faq;
use App\Repository\Traits\PositionRepositoryTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @method Faq|null find($id, $lockMode = null, $lockVersion = null)
 * @method Faq|null findOneBy(array $criteria, array $orderBy = null)
 * @method Faq[]    findAll()
 * @method Faq[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class FaqRepository extends ServiceEntityRepository implements FindByIdInterface
{
    use PositionRepositoryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Faq::class);
    }

    public function findOneById(Uuid $id): ?Faq
    {
        return $this->find($id);
    }

    /**
     * @return array<int, Faq>
     */
    public function findAllBySiteId(Uuid $siteId): array
    {
        $qb = $this->createQueryBuilder('q')
            ->join('q.site', 's', Join::WITH, 's.id = :siteId')
            ->setParameter('siteId', $siteId->toBinary())
            ->orderBy('q.position', 'ASC');

        return $qb->getQuery()
            ->getResult();
    }

    public function findOneActiveBySiteIdAndTokenAndFaqId(Uuid $siteId, string $token, Uuid $faqId): ?Faq
    {
        $qb = $this->createQueryBuilder('f')
            ->join('f.site', 's', Join::WITH, 's.id = :siteId AND s.token = :token')
            ->setParameter('siteId', $siteId->toBinary())
            ->setParameter('token', $token)
            ->andWhere('s.active = :siteActive')->setParameter('siteActive', true)
            ->andWhere('f.id = :faqId')->setParameter('faqId', $faqId->toBinary())
            ->andWhere('f.active = :faqActive')->setParameter('faqActive', true)
            ->setMaxResults(1);

        try {
            return $qb
                ->getQuery()
                ->getOneOrNullResult();
        } catch (NonUniqueResultException) {
            return null;
        }
    }
}
