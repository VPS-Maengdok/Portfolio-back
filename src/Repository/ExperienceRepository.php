<?php

namespace App\Repository;

use App\Entity\Experience;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ExperienceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Experience::class);
    }

    public function findAllWithLocale(int $locale, ?int $curriculum = null, ?int $limit = null): array
    {
        $req = $this->createQueryBuilder('e')
            ->select('DISTINCT e', 'i18n', 'locale', 'company', 'company_country', 'country_i18n', 'country_locale', 'skill', 'skill_i18n', 'skill_locale', 'technology')

            ->leftJoin('e.i18n', 'i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->andWhere('locale.id = :localeId')

            ->leftJoin('e.company', 'company')
            ->leftJoin('company.country', 'company_country')
            ->leftJoin('company_country.i18n', 'country_i18n', 'WITH', 'country_i18n.locale = :localeId')
            ->leftJoin('country_i18n.locale', 'country_locale')

            ->leftJoin('e.skill', 'skill')
            ->leftJoin('skill.i18n', 'skill_i18n', 'WITH', 'skill_i18n.locale = :localeId')
            ->leftJoin('skill_i18n.locale', 'skill_locale')

            ->leftJoin('e.technology', 'technology')

            ->setParameter('localeId', $locale);

        if ($curriculum) {
            $req->andWhere('e.curriculum = :curriculumId')
                ->setParameter('curriculumId', $curriculum);
        }

        $req
            ->addSelect('CASE WHEN e.endingDate IS NULL THEN 1 ELSE 0 END AS HIDDEN currentFirst')
            ->addOrderBy('currentFirst', 'DESC')
            ->addOrderBy('e.endingDate', 'DESC')
            ->addOrderBy('e.startingDate', 'DESC');

        if ($limit && $limit > 0) {
            $req->setMaxResults($limit);
        }

        return $req->getQuery()->getResult();
    }

    public function findOneWithLocale(int $experience, int $locale): ?Experience
    {
        return $this->createQueryBuilder('e')
            ->select('DISTINCT e', 'i18n', 'locale', 'company', 'company_country', 'country_i18n', 'country_locale', 'skill', 'skill_i18n', 'skill_locale', 'technology')
            ->andWhere('e.id = :experienceId')
            ->setParameter('experienceId', $experience)

            ->leftJoin('e.i18n', 'i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->andWhere('locale.id = :localeId')

            ->leftJoin('e.company', 'company')
            ->leftJoin('company.country', 'company_country')
            ->leftJoin('company_country.i18n', 'country_i18n', 'WITH', 'country_i18n.locale = :localeId')
            ->leftJoin('country_i18n.locale', 'country_locale')

            ->leftJoin('e.skill', 'skill')
            ->leftJoin('skill.i18n', 'skill_i18n', 'WITH', 'skill_i18n.locale = :localeId')
            ->leftJoin('skill_i18n.locale', 'skill_locale')

            ->leftJoin('e.technology', 'technology')

            ->setParameter('localeId', $locale)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
