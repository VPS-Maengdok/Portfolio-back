<?php

namespace App\Repository;

use App\Entity\ProjectI18n;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\Query;

class ProjectI18nRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectI18n::class);
    }

    public function findProjectIdBySlug(string $slug, int $locale): ?int
    {
        $id = $this->createQueryBuilder('i')
            ->select('IDENTITY(i.project)')
            ->andWhere('i.slug = :slug')
            ->andWhere('IDENTITY(i.locale) = :locale')
            ->setParameter('slug', $slug)
            ->setParameter('locale', $locale)
            ->orderBy('i.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(Query::HYDRATE_SINGLE_SCALAR);

        return $id === null ? null : (int) $id;
    }

    public function findAlternates(int $project): array
    {
        $rows = $this->createQueryBuilder('i')
            ->select('l.shortened AS locale', 'i.slug AS slug')
            ->innerJoin('i.locale', 'l')
            ->andWhere('IDENTITY(i.project) = :project')
            ->setParameter('project', $project)
            ->orderBy('l.shortened', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => ['locale' => $row['locale'], 'slug' => $row['slug']], $rows);
    }
}
