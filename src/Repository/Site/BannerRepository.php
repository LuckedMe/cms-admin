<?php

declare(strict_types=1);

namespace App\Repository\Site;

use App\Contract\Repository\FindByIdInterface;
use App\Entity\Site\Banner;
use App\Repository\Traits\PositionRepositoryTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

use function array_map;

/**
 * @extends ServiceEntityRepository<Banner>
 *
 * @method Banner|null find($id, $lockMode = null, $lockVersion = null)
 * @method Banner|null findOneBy(array $criteria, array $orderBy = null)
 * @method Banner[]    findAll()
 * @method Banner[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class BannerRepository extends ServiceEntityRepository implements FindByIdInterface
{
    use PositionRepositoryTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Banner::class);
    }

    public function findOneById(Uuid $id): ?Banner
    {
        return $this->find($id);
    }

    /**
     * @param list<Uuid> $ids
     *
     * @return list<Banner> the ones which belong to the site
     */
    public function findByIdsAndSiteId(array $ids, Uuid $siteId): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.id IN (:ids)')
            ->andWhere('b.site = :siteId')
            ->setParameter('ids', array_map(static fn (Uuid $id) => $id->toBinary(), $ids), ArrayParameterType::BINARY)
            ->setParameter('siteId', $siteId->toBinary())
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<string, array{id: string, priority: int}>
     */
    public function findAllActivePriorityBannersByActiveSiteIdAndToken(Uuid $siteId, string $token): array
    {
        $qb = $this->createQueryBuilder('b')
            ->select(
                'b.id as id',
                'b.priority',
            )
            ->join('b.site', 's', Join::WITH, 's.id = :siteId AND s.token = :token AND s.active = :siteActive')
            ->setParameter('siteId', $siteId->toBinary())
            ->setParameter('token', $token)
            ->setParameter('siteActive', true)
            ->where('b.active = :active')
            ->setParameter('active', true)
            ->groupBy('b.id');

        $data = $qb
            ->getQuery()
            ->getScalarResult();

        $result = [];

        foreach ($data as $item) {
            $result[Uuid::fromBinary($item['id'])->toString()] = [
                'id'       => $item['id'],
                'priority' => $item['priority'] ?: 1,
            ];
        }

        return $result;
    }
}
