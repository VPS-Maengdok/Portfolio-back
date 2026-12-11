<?php

namespace App\Repository;

use App\Entity\Link;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class LinkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Link::class);
    }

    public function findAllWithLocale(int $locale, ?int $curriculum = null): array
    {
        $req = $this->createQueryBuilder('l')
            ->select('l')
            ->leftJoin('l.i18n', 'i18n')
            ->addSelect('i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->addSelect('locale')
            ->andWhere('locale.id = :localeId')
            ->setParameter('localeId', $locale);

        if ($curriculum) {
            $req->andWhere('l.curriculum = :curriculumId')
                ->setParameter('curriculumId', $curriculum);
        }

        return $req->getQuery()->getResult();
    }

    public function findOneWithLocale(int $link, int $locale): ?Link
    {
        return $this->createQueryBuilder('l')
            ->select('l')
            ->andWhere('l.id = :linkId')
            ->setParameter('linkId', $link)
            ->leftJoin('l.i18n', 'i18n')
            ->addSelect('i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->addSelect('locale')
            ->andWhere('locale.id = :localeId')
            ->setParameter('localeId', $locale)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByI18nLabel(string $label, int $locale)
    {
        return $this->createQueryBuilder('l')
            ->select('distinct l, i18n, locale')
            ->leftJoin('l.i18n', 'i18n')
            ->leftJoin('i18n.locale', 'locale')
            ->andWhere('i18n.label = :label')
            ->andWhere('locale.id = :localeId')
            ->andWhere('l.isProject = false')
            ->setParameter('label', $label)
            ->setParameter('localeId', $locale)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
