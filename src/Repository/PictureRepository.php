<?php

namespace App\Repository;

use App\Entity\Picture;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class PictureRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Picture::class);
    }

    public function findAllVisible(bool $includeHidden = false): array
    {
        return $this->visibleQuery($includeHidden)
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneVisible(int $id, bool $includeHidden = false): ?Picture
    {
        return $this->visibleQuery($includeHidden)
            ->andWhere('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function visibleQuery(bool $includeHidden): QueryBuilder
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.project', 'picture_project');

        if (!$includeHidden) {
            $qb->andWhere('(picture_project.id IS NULL OR picture_project.isHidden = false)');
        }

        return $qb;
    }
}
