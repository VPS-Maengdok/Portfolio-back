<?php

namespace App\Repository;

use App\Entity\Technology;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class TechnologyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Technology::class);
    }

    public function findAllForCurriculum(int $curriculum): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.curriculum = :id')
            ->setParameter(':id', $curriculum)
            ->getQuery()
            ->getResult();
    }
}
