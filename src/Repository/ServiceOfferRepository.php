<?php

namespace App\Repository;

use App\Entity\ServiceOffer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class ServiceOfferRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServiceOffer::class);
    }

    public function findAllWithLocale(int $locale, bool $includeInactive = false): array
    {
        return $this->withLocale($this->createQueryBuilder('o'), $locale, $includeInactive)
            ->addOrderBy('o.position', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneWithLocale(int $id, int $locale, bool $includeInactive = false): ?ServiceOffer
    {
        return $this->withLocale($this->createQueryBuilder('o'), $locale, $includeInactive)
            ->andWhere('o.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneWithEveryLocale(int $id): ?ServiceOffer
    {
        return $this->createQueryBuilder('o')
            ->leftJoin('o.i18n', 'i18n')
            ->addSelect('i18n')
            ->andWhere('o.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function withLocale(QueryBuilder $builder, int $locale, bool $includeInactive): QueryBuilder
    {
        $builder
            ->leftJoin('o.i18n', 'i18n', 'WITH', 'IDENTITY(i18n.locale) = :localeId')
            ->addSelect('i18n')
            ->setParameter('localeId', $locale);

        if (!$includeInactive) {
            $builder->andWhere('o.isActive = true');
        }

        return $builder;
    }
}
