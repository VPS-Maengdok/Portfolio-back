<?php

namespace App\Repository;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

class QuoteRepository extends ServiceEntityRepository
{
    public const SORT_FIELDS = [
        'createdAt' => 'q.createdAt',
        'lastExchangeAt' => 'q.lastExchangeAt',
        'purgeAfter' => 'q.purgeAfter',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Quote::class);
    }

    public function findPage(int $page, int $limit, ?QuoteType $type, ?QuoteStatus $status, string $sort, bool $descending): array
    {
        $builder = $this->createQueryBuilder('q')
            ->orderBy(self::SORT_FIELDS[$sort], $descending ? 'DESC' : 'ASC')
            ->addOrderBy('q.id', $descending ? 'DESC' : 'ASC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        if ($type !== null) {
            $builder->andWhere('q.type = :type')->setParameter('type', $type);
        }

        if ($status !== null) {
            $builder->andWhere('q.status = :status')->setParameter('status', $status);
        }

        $paginator = new Paginator($builder, false);

        return ['items' => iterator_to_array($paginator), 'total' => count($paginator)];
    }

    public function findOneByReference(string $reference): ?Quote
    {
        return $this->findOneBy(['reference' => $reference]);
    }

    public function lockById(int $id): ?int
    {
        $locked = $this->createQueryBuilder('q')
            ->select('q.id')
            ->andWhere('q.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        return $locked === null ? null : (int) $locked['id'];
    }

    public function countPurgeable(\DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('q')
            ->select('COUNT(q.id)')
            ->andWhere('q.purgeAfter < :now')
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findPurgeableIds(\DateTimeImmutable $now, int $limit): array
    {
        return array_map('intval', $this->createQueryBuilder('q')
            ->select('q.id')
            ->andWhere('q.purgeAfter < :now')
            ->setParameter('now', $now)
            ->orderBy('q.purgeAfter', 'ASC')
            ->addOrderBy('q.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult());
    }

    public function findByEmail(string $normalizedEmail): array
    {
        return $this->createQueryBuilder('q')
            ->andWhere('LOWER(q.email) = :email')
            ->setParameter('email', $normalizedEmail)
            ->orderBy('q.createdAt', 'ASC')
            ->addOrderBy('q.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function deleteByEmail(string $normalizedEmail): int
    {
        return (int) $this->createQueryBuilder('q')
            ->delete()
            ->andWhere('LOWER(q.email) = :email')
            ->setParameter('email', $normalizedEmail)
            ->getQuery()
            ->execute();
    }

    public function deleteExpiredByIds(array $ids, \DateTimeImmutable $now): int
    {
        if ($ids === []) {
            return 0;
        }

        return (int) $this->createQueryBuilder('q')
            ->delete()
            ->andWhere('q.id IN (:ids)')
            ->andWhere('q.purgeAfter < :now')
            ->setParameter('now', $now)
            ->setParameter('ids', $ids)
            ->getQuery()
            ->execute();
    }
}
