<?php

namespace App\Repository;

use App\Entity\ServiceOption;
use App\Enum\ServiceOptionKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class ServiceOptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServiceOption::class);
    }

    public function findAllWithLocale(int $locale, ?ServiceOptionKind $kind = null, bool $includeInactive = false): array
    {
        $builder = $this->withLocale($this->createQueryBuilder('o'), $locale, $includeInactive)
            ->addOrderBy('o.kind', 'ASC')
            ->addOrderBy('o.position', 'ASC')
            ->addOrderBy('o.id', 'ASC');

        if ($kind !== null) {
            $builder->andWhere('o.kind = :kind')->setParameter('kind', $kind);
        }

        return $builder->getQuery()->getResult();
    }

    public function findAllActive(): array
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.isActive = true')
            ->addOrderBy('o.kind', 'ASC')
            ->addOrderBy('o.code', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findActiveByCodes(int $locale, array $codes): array
    {
        return $this->withLocale($this->createQueryBuilder('o'), $locale, false)
            ->andWhere('o.code IN (:codes)')
            ->setParameter('codes', array_values(array_unique($codes)))
            ->getQuery()
            ->getResult();
    }

    public function findOneWithLocale(int $id, int $locale, bool $includeInactive = false): ?ServiceOption
    {
        return $this->withLocale($this->createQueryBuilder('o'), $locale, $includeInactive)
            ->andWhere('o.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneWithEveryLocale(int $id): ?ServiceOption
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
