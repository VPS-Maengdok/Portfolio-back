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
            ->leftJoin('country.i18n', 'i18n')
            ->addSelect('i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->addSelect('locale')
            ->andWhere('locale.id = :localeId')
            ->setParameter('localeId', $locale)
            ->getQuery()
            ->getResult();
    }

    public function findOneWithLocale(int $company, int $locale): ?Company
    {
        return $this->createQueryBuilder('c')
        ->select('c')
        ->leftJoin('c.country', 'country')
        ->addSelect('country')
        ->andWhere('country.id = :countryId')
        ->setParameter('countryId', $company)
        ->leftJoin('country.i18n', 'i18n')
        ->addSelect('i18n')
        ->leftJoin('i18n.locale', 'locale')
        ->addSelect('locale')
        ->andWhere('locale.id = :localeId')
        ->setParameter('localeId', $locale)
        ->getQuery()
        ->getOneOrNullResult();
    }
}
