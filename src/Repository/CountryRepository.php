<?php

namespace App\Repository;

use App\Entity\Country;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class CountryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Country::class);
    }

    public function findAllWithLocale(int $locale, ?int $curriculum = null, ?bool $isForExpectedCountries = false): array
    {
        $req = $this->createQueryBuilder('c')
            ->select('c', 'i18n', 'locale')
            ->leftJoin('c.i18n', 'i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->andWhere('locale.id = :localeId')
            ->setParameter('localeId', $locale);

        if ($curriculum) {
            $req->setParameter('curriculumId', $curriculum);
            if ($isForExpectedCountries) {
                $req->andWhere('c.expectedCountry = :curriculumId');
            } else {
                $req->andWhere('c.visaAvailability = :curriculumId');
            }
        }

        return $req->getQuery()->getResult();
    }

    public function findOneWithLocale(int $country, int $locale): ?Country
    {
        return $this->createQueryBuilder('c')
            ->select('c', 'i18n', 'locale')
            ->andWhere('c.id = :countryId')
            ->setParameter('countryId', $country)
            ->leftJoin('c.i18n', 'i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->andWhere('locale.id = :localeId')
            ->setParameter('localeId', $locale)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
