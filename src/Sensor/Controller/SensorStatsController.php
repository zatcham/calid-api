<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Sensor\Repository\SensorRepository;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * API Controller for sensor statistics.
 * All endpoints require authentication.
 */
#[Route('/api/v1/sensor-stats', name: 'api.v1.sensors.stats.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class SensorStatsController extends AbstractController
{
    use ApiResponseTrait;
    /**
     * Get all stats for dashboard : TODO : refactor
     * @param SensorRepository $sensorRepository
     * @return Response
     */
    #[Route('', name: 'get', methods: ['GET'])]
    public function getAllStats(SensorRepository $sensorRepository): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }
        $response['total_count'] = $this->getSensorCount($user);
        $response['total_online'] = $this->getOnlineSensorCount($user, $sensorRepository);
        $response['total_alert'] = $this->getAlertSensorCount($user, $sensorRepository);
        $response['total_offline'] = $this->getOfflineSensorCount($user, $sensorRepository);

        return $this->successResponse($response);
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
    private function getAlertSensorCount(User $user, SensorRepository $sensorRepository): int {
        return $sensorRepository->countAlertSensorsForUser($user->getId());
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
