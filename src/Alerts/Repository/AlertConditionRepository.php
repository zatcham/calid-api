<?php
// src/Repository/SensorAlertConditionRepository.php

namespace App\Alerts\Repository;

use App\Alerts\Entity\AlertCondition;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class AlertConditionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AlertCondition::class);
    }

    public function findBySensor($sensor): array
    {
        return $this->createQueryBuilder('ac')
            ->innerJoin('ac.sensors', 's')
            ->where('s.id = :sensor')
            ->setParameter('sensor', $sensor)
            ->getQuery()
            ->getResult();
    }

    // Custom query methods can be added here
}
