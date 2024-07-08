<?php
// src/Repository/SensorAlertConditionRepository.php

namespace App\Repository;

use App\Entity\AlertCondition;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class AlertConditionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AlertCondition::class);
    }

    // Custom query methods can be added here
}
