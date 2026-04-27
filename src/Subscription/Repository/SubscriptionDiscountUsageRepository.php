<?php

declare(strict_types=1);
namespace App\Subscription\Repository;

use App\Subscription\Entity\SubscriptionDiscountUsage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SubscriptionDiscountUsage>
 */
class SubscriptionDiscountUsageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SubscriptionDiscountUsage::class);
    }

}
