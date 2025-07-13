<?php

namespace App\Sensor\Controller;

use App\Sensor\Entity\Sensor;
use App\Sensor\Entity\SensorAccess;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/sensors', name: 'api.sensors.sharing.')]
class SensorSharingController extends AbstractController
{
    /**
     * Get list of users with access to a sensor
     */
    #[Route('/{unique_id}/shared-users', name: 'shared_users', methods: ['GET'])]
    public function getSharedUsers(
        string $unique_id,
        EntityManagerInterface $em
    ): JsonResponse {
        try {
            $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
            if (!$sensor) {
                return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
            }

            $this->denyAccessUnlessGranted('SENSOR_VIEW', $sensor);

            $sharedUsers = [];
            foreach ($sensor->getAccessPermissions() as $access) {
                $user = $access->getUser();
                $sharedUsers[] = [
                    'id' => $user->getId(),
                    'email' => $user->getEmail(),
                    'access_level' => $access->getAccessLevel(),
                    'granted_at' => $access->getGrantedAt()->format('Y-m-d H:i:s'),
                    'granted_by' => $access->getGrantedBy()->getEmail(),
                ];
            }

            return new JsonResponse([
                'owner' => [
                    'id' => $sensor->getUser()->getId(),
                    'email' => $sensor->getUser()->getEmail(),
                ],
                'shared_users' => $sharedUsers,
                'is_public' => $sensor->isPublic()
            ]);

        } catch (\Exception $e) {
            return new JsonResponse(
                ['message' => 'An error occurred while fetching shared users'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Share sensor with a user
     */
    #[Route('/{unique_id}/share', name: 'share', methods: ['POST'])]
    public function shareSensor(
        string $unique_id,
        Request $request,
        EntityManagerInterface $em
    ): JsonResponse {
        try {
            $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
            if (!$sensor) {
                return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
            }

            $this->denyAccessUnlessGranted('SENSOR_SHARE', $sensor);

            $data = json_decode($request->getContent(), true);

            // Validate required fields
            if (!isset($data['user_email']) || !isset($data['access_level'])) {
                return new JsonResponse(
                    ['message' => 'Missing required fields'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // Validate access level
            $validAccessLevels = ['READ', 'WRITE', 'ADMIN'];
            if (!in_array($data['access_level'], $validAccessLevels)) {
                return new JsonResponse(
                    ['message' => 'Invalid access level'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // Find target user
            $targetUser = $em->getRepository(User::class)->findOneBy(['email' => $data['user_email']]);
            if (!$targetUser) {
                return new JsonResponse(
                    ['message' => 'User not found'],
                    Response::HTTP_NOT_FOUND
                );
            }

            // Check if user already has access
            foreach ($sensor->getAccessPermissions() as $access) {
                if ($access->getUser() === $targetUser) {
                    $access->setAccessLevel($data['access_level']); // Update existing access
                    $em->flush();
                    return new JsonResponse(['message' => 'Access level updated']);
                }
            }

            // Create new access permission
            $access = new SensorAccess();
            $access->setSensor($sensor);
            $access->setUser($targetUser);
            $access->setAccessLevel($data['access_level']);
            $access->setGrantedBy($this->getUser());

            $em->persist($access);
            $em->flush();

            return new JsonResponse(
                ['message' => 'Sensor shared successfully'],
                Response::HTTP_CREATED
            );

        } catch (\Exception $e) {
            return new JsonResponse(
                ['message' => 'An error occurred while sharing the sensor'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Remove user's access to a sensor
     */
    #[Route('/{unique_id}/unshare/{user_id}', name: 'unshare', methods: ['DELETE'])]
    public function removeSensorAccess(
        string $unique_id,
        int $user_id,
        EntityManagerInterface $em
    ): JsonResponse {
        try {
            $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
            if (!$sensor) {
                return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
            }

            $this->denyAccessUnlessGranted('SENSOR_SHARE', $sensor);

            $targetUser = $em->getRepository(User::class)->find($user_id);
            if (!$targetUser) {
                return new JsonResponse(['message' => 'User not found'], Response::HTTP_NOT_FOUND);
            }

            // Can't remove owner's access
            if ($sensor->getUser() === $targetUser) {
                return new JsonResponse(
                    ['message' => 'Cannot remove owner\'s access'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // Find and remove access
            $accessRemoved = false;
            foreach ($sensor->getAccessPermissions() as $access) {
                if ($access->getUser() === $targetUser) {
                    $em->remove($access);
                    $accessRemoved = true;
                    break;
                }
            }

            if (!$accessRemoved) {
                return new JsonResponse(
                    ['message' => 'User did not have access to this sensor'],
                    Response::HTTP_NOT_FOUND
                );
            }

            $em->flush();
            return new JsonResponse(['message' => 'Access removed successfully']);

        } catch (\Exception $e) {
            return new JsonResponse(
                ['message' => 'An error occurred while removing access'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Toggle public access for a sensor
     */
    #[Route('/{unique_id}/toggle-public', name: 'toggle_public', methods: ['POST'])]
    public function togglePublicAccess(
        string $unique_id,
        Request $request,
        EntityManagerInterface $em
    ): JsonResponse {
        try {
            $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $unique_id]);
            if (!$sensor) {
                return new JsonResponse(['message' => 'Sensor not found'], Response::HTTP_NOT_FOUND);
            }

            $this->denyAccessUnlessGranted('SENSOR_SHARE', $sensor);

            $data = json_decode($request->getContent(), true);
            $isPublic = $data['is_public'] ?? false;

            $sensor->setIsPublic($isPublic);
            $em->flush();

            return new JsonResponse([
                'message' => $isPublic ? 'Sensor is now public' : 'Sensor is now private',
                'is_public' => $isPublic
            ]);

        } catch (\Exception $e) {
            return new JsonResponse(
                ['message' => 'An error occurred while updating public access'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }
}