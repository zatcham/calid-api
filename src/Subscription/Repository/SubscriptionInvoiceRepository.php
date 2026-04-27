<?php

declare(strict_types=1);
namespace App\Subscription\Repository;

use App\Subscription\Entity\SubscriptionInvoice;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class SubscriptionInvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SubscriptionInvoice::class);
    }

    public function getNextInvoiceNumber(string $year): int
    {
        $result = $this->createQueryBuilder('i')
            ->select('MAX(SUBSTRING(i.invoiceNumber, 5)) as maxNumber')
            ->where('i.invoiceNumber LIKE :year')
            ->setParameter('year', $year . '%')
            ->getQuery()
            ->getOneOrNullResult();

        return $result['maxNumber'] ? (int)$result['maxNumber'] + 1 : 1;
    }

    public function findByUser(User $user): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }

    public function findByOrganisation(User $user): array
    {
        $qb = $this->createQueryBuilder('i')
            ->where('i.user = :user')
            ->setParameter('user', $user);

        // Add organizations where user is billing contact
        $qb->orWhere('i.organisation IN (
                SELECT o FROM App\Entity\Organisation o 
                WHERE o.billingContact = :user
            )');

        return $qb->getQuery()->getResult();
    }
}