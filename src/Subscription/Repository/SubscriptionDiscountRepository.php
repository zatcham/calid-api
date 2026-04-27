<?php

declare(strict_types=1);
namespace App\Subscription\Repository;

use App\Subscription\Entity\SubscriptionDiscount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SubscriptionDiscount>
 */
class SubscriptionDiscountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SubscriptionDiscount::class);
    }

}
