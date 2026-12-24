<?php

namespace App\Repository;

use App\Entity\Company;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class CompanyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Company::class);
    }

    public function findAllWithLocale(int $locale): array
    {
        return $this->createQueryBuilder('c')
            ->select('c')
            ->leftJoin('c.country', 'country')
            ->addSelect('country')
            ->leftJoin('country.i18n', 'i18n', 'WITH', 'i18n.locale = :localeId')
            ->addSelect('i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->addSelect('locale')
            ->setParameter('localeId', $locale)
            ->getQuery()
            ->getResult();
    }

    public function findOneWithLocale(int $company, int $locale): ?Company
    {
        return $this->createQueryBuilder('c')
            ->select('c')
            ->andWhere('c.id = :companyId')
            ->setParameter('companyId', $company)
            ->leftJoin('c.country', 'country')
            ->addSelect('country')
            ->leftJoin('country.i18n', 'i18n', 'WITH', 'i18n.locale = :localeId')
            ->addSelect('i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->addSelect('locale')
            ->setParameter('localeId', $locale)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
