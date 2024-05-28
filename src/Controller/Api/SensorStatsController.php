<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Sensor;
use App\Repository\SensorRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SensorStatsController extends AbstractController
{
    // Get all stats for dashboard
    #[Route('/api/v1/sensors/stats')]
    public function getAllStats(SensorRepository $sensorRepository): Response
    {
        $user = $this->getUser();
        $response['total_count'] = $this->getSensorCount($user);
        $response['total_online'] = $this->getOnlineSensorCount($user, $sensorRepository);
        $response['total_alert'] = $this->getAlertSensorCount($user, $sensorRepository);
        $response['total_offline'] = $this->getOfflineSensorCount($user, $sensorRepository);
        return new JsonResponse($response, 200);
    }

    // Get amount of sensors belonging to user
    private function getSensorCount($user): int {
        $sensors = $user->getSensors();
        return count($sensors);
    }

    private function getOnlineSensorCount($user, SensorRepository $sensorRepository): int {
        $userId = $user->getId();
        return $sensorRepository->countOnlineSensorsForUser($userId);
    }

    private function getAlertSensorCount($user, SensorRepository $sensorRepository): int {
        $userId = $user->getId();
        return $sensorRepository->countAlertSensorsForUser($userId);
    }

    private function getOfflineSensorCount($user, SensorRepository $sensorRepository): int {
        $userId = $user->getId();
        return $sensorRepository->countOfflineSensorsForUser($userId);
    }
}
