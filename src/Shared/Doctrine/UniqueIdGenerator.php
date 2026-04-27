<?php

declare(strict_types=1);

namespace App\Shared\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Id\AbstractIdGenerator;

class UniqueIdGenerator extends AbstractIdGenerator
{

    /**
     * @inheritDoc
     * @throws \Exception
     */
    public function generateId(EntityManagerInterface $em, ?object $entity): mixed
    {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $length = 12;
        $randomId = '';
        for ($i = 0; $i < $length; $i++) {
            $randomId .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return $randomId;
    }
}