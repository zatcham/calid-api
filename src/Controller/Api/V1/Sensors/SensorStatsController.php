<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Sensors;

use App\Entity\User;
use App\Repository\SensorRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * API Controller for sensor statistics
 */
class SensorStatsController extends AbstractController
{
    /**
     * Get all stats for dashboard
     * @param SensorRepository $sensorRepository
     * @return Response
     */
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

    /**
     * Get amount of sensors belonging to user
     * @param User $user
     * @return int
     */
    private function getSensorCount(User $user): int {
        $sensors = $user->getSensors();
        return count($sensors);
    }

    /**
     * Get amount of online sensors belonging to user
     * @param User $user
     * @param SensorRepository $sensorRepository
     * @return int
     */
    private function getOnlineSensorCount(User $user, SensorRepository $sensorRepository): int {
        $userId = $user->getId();
        return $sensorRepository->countOnlineSensorsForUser($userId);
    }

    /**
     * Get amount of sensors with alerts belonging to user
     * @param User $user
     * @param SensorRepository $sensorRepository
     * @return int
     */
    private function getAlertSensorCount(User $user): int {
        $count = 0;
        $usersSensors = $user->getSensors();
        foreach ($usersSensors as $sensor) {
            $alerts = $sensor->getSensorAlerts();
            foreach ($alerts as $alert) {
                if ($alert->getCreatedAt() > new \DateTime('-1 day')) {
                    $count++;
                }
            }
        }
        return $count;
    }

    /**
     * Get amount of offline sensors belonging to user
     * @param $user
     * @param SensorRepository $sensorRepository
     * @return int
     */
    private function getOfflineSensorCount($user, SensorRepository $sensorRepository): int {
        $userId = $user->getId();
        return $sensorRepository->countOfflineSensorsForUser($userId);
    }
}
