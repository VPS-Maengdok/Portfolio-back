<?php

namespace App\Repository;

use App\Entity\SkillCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class SkillCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SkillCategory::class);
    }

    public function findAllWithLocale(int $locale): array
    {
        return $this->withLocale($this->createQueryBuilder('c'), $locale)
            ->addOrderBy('c.position', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneWithLocale(int $id, int $locale): ?SkillCategory
    {
        return $this->withLocale($this->createQueryBuilder('c'), $locale)
            ->andWhere('c.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneWithEveryLocale(int $id): ?SkillCategory
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.i18n', 'i18n')
            ->addSelect('i18n')
            ->andWhere('c.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function withLocale(QueryBuilder $builder, int $locale): QueryBuilder
    {
        return $builder
            ->leftJoin('c.i18n', 'i18n', 'WITH', 'IDENTITY(i18n.locale) = :localeId')
            ->addSelect('i18n')
            ->setParameter('localeId', $locale);
    }
}
