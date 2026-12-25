<?php

namespace App\Repository;

use App\Entity\Skill;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class SkillRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Skill::class);
    }

    public function findAllWithLocale(int $locale, ?int $curriculum = null): array
    {
        $req = $this->createQueryBuilder('s')
            ->select('s')
            ->leftJoin('s.i18n', 'i18n')
            ->addSelect('i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->addSelect('locale')
            ->leftJoin('s.category', 'category')
            ->addSelect('category')
            ->leftJoin('category.i18n', 'categoryI18n')
            ->addSelect('categoryI18n')
            ->andWhere('locale.id = :localeId')
            ->setParameter('localeId', $locale);

        if ($curriculum) {
            $req->andWhere('s.curriculum = :curriculumId')
                ->setParameter('curriculumId', $curriculum);
        }

        return $req->getQuery()->getResult();
    }

    public function findOneWithLocale(int $skill, int $locale): ?Skill
    {
        return $this->createQueryBuilder('s')
            ->select('s')
            ->andWhere('s.id = :skillId')
            ->setParameter('skillId', $skill)
            ->leftJoin('s.i18n', 'i18n')
            ->addSelect('i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->addSelect('locale')
            ->leftJoin('s.category', 'category')
            ->addSelect('category')
            ->leftJoin('category.i18n', 'categoryI18n')
            ->addSelect('categoryI18n')
            ->andWhere('locale.id = :localeId')
            ->setParameter('localeId', $locale)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
