<?php

namespace App\Sensor\Repository;

use App\Sensor\Entity\Sensor;
use App\User\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Sensor>
 */
class SensorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Sensor::class);
    }

    public function countOnlineSensorsForUser($userId){
        return $this->createQueryBuilder('s')
            ->select('count(s.id)')
            ->where('s.user = :userId')
            ->andWhere('s.status = :status')
            ->setParameter('userId', $userId)
            ->setParameter('status', 'online')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countAlertSensorsForUser($userId) {
        return $this->createQueryBuilder('s')
            ->select('count(s.id)')
            ->where('s.user = :userId')
            ->andWhere('s.status = :status')
            ->setParameter('userId', $userId)
            ->setParameter('status', 'alert-pending')
            ->getQuery() // TODO : Rethink how we handle alerts, need to allow dismissal for 24 hrs etc, statuses, ..
            ->getSingleScalarResult();
    }

    public function countOfflineSensorsForUser($userId) {
        return $this->createQueryBuilder('s')
            ->select('count(s.id)')
            ->where('s.user = :userId')
            ->andWhere('s.status = :status')
            ->setParameter('userId', $userId)
            ->setParameter('status', 'offline')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findAccessibleByUser(User $user)
    {
        return $this->createQueryBuilder('s')
            ->leftJoin('s.accessPermissions', 'ap')
            ->where('s.user = :user')
            ->orWhere('ap.user = :user')
            ->orWhere('s.isPublic = true')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }

    /**
     * Adds (persists) an entity to the database.
     *
     * @param Sensor $entity The entity to save.
     * @param bool $flush Whether to execute the save immediately.
     */
    public function save(Sensor $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Removes an entity from the database.
     *
     * @param Sensor $entity The entity to remove.
     * @param bool $flush Whether to execute the removal immediately.
     */
    public function remove(Sensor $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    //    /**
    //     * @return Sensor[] Returns an array of Sensor objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('s')
    //            ->andWhere('s.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('s.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Sensor
    //    {
    //        return $this->createQueryBuilder('s')
    //            ->andWhere('s.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
