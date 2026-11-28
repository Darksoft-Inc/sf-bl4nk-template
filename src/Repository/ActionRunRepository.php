<?php

namespace App\Repository;

use App\Entity\ActionRun;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ActionRun>
 */
class ActionRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ActionRun::class);
    }

    /**
     * Lists the runs newest first.
     */
    public function listQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->orderBy('r.ranAt', \SortDirection::Descending)
            ->addOrderBy('r.id', \SortDirection::Descending);
    }
}
