<?php

namespace App\Repository;

use App\Entity\Quote;
use App\Enum\QuoteStatus;
use App\Enum\QuoteType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
}
