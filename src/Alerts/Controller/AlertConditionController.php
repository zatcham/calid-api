<?php
// src/Controller/Api/V1/Alerts/SensorAlertConditionController.php

namespace App\Alerts\Controller;

use App\Alerts\DTO\AlertConditionRequest;
use App\Alerts\Entity\AlertCondition;
use App\Alerts\Repository\AlertConditionRepository;
use App\Sensor\Entity\Sensor;
use App\Sensor\Service\SensorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class AlertConditionController extends AbstractController
{
    private SensorService $sensorService;

    public function __construct(SensorService $sensorService)
    {
        $this->sensorService = $sensorService;
    }

    /**
     * Get all alert conditions for the current user
     * @param AlertConditionRepository $repository
     * @param SerializerInterface $serializer
     * @return Response
     */
    #[Route('/api/v1/alert/condition/get-all', name: 'api.alert.condition.get-all', methods: ['GET'])]
    public function index(AlertConditionRepository $repository, SerializerInterface $serializer): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Unauthorized'], 401);
        }
        $conditions = $repository->findBy(['user' => $user]);
        if (!$conditions) {
            return new JsonResponse([], 200);
        }
        $data = array_map([$this, 'alertConditionToArray'], $conditions);

        return new JsonResponse($data, 200);
    }

    /**
     * Create a new alert condition
     * @param Request $request
     * @param EntityManagerInterface $entityManager
     * @param SerializerInterface $serializer
     * @return Response
     */
    #[Route('/api/v1/alert/condition/new', name: 'api.alert.condition.new', methods: ['POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, SerializerInterface $serializer, ValidatorInterface $validator): Response
    {
        try {
            $user = $this->getUser();
            if (!$user) {
                throw new AccessDeniedException('User must be logged in');
            }

            $alertRequest = $serializer->deserialize($request->getContent(), AlertConditionRequest::class, 'json');

            $errors = $validator->validate($alertRequest);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }
                return new JsonResponse(['errors' => $errorMessages], Response::HTTP_BAD_REQUEST);
            }

            $sensorRepository = $entityManager->getRepository(Sensor::class);
            $validSensors = [];
            $invalidSensorIds = [];
            $unauthorizedSensorIds = [];

            foreach ($alertRequest->sensors as $sensorId) {
                $sensor = $sensorRepository->find($sensorId);
                if (!$sensor) {
                    $invalidSensorIds[] = $sensorId;
                    continue;
                }

                // Check if sensor belongs to user
                if ($sensor->getUser() !== $user) {
                    $unauthorizedSensorIds[] = $sensorId;
                    continue;
                }

                $validSensors[] = $sensor;
            }

            if (!empty($invalidSensorIds) || !empty($unauthorizedSensorIds)) {
                $errors = [];
                if (!empty($invalidSensorIds)) {
                    $errors['invalid_sensors'] = sprintf('Invalid sensor IDs: %s', implode(', ', $invalidSensorIds));
                }
                if (!empty($unauthorizedSensorIds)) {
                    $errors['unauthorized_sensors'] = sprintf('You do not have access to sensors: %s', implode(', ', $unauthorizedSensorIds));
                }
                return new JsonResponse(['errors' => $errors], Response::HTTP_FORBIDDEN);
            }

            // Ensure at least one valid sensor remains
            if (empty($validSensors)) {
                return new JsonResponse([
                    'errors' => ['sensors' => 'At least one valid sensor is required']
                ], Response::HTTP_BAD_REQUEST);
            }


            $condition = new AlertCondition();
            // Assuming 'condition', 'threshold', 'sensors' fields in request body
            $condition->setCondition($alertRequest->condition);
            $condition->setThreshold($alertRequest->getThreshold());
            $condition->setEnabled($alertRequest->enabled);
            $condition->setDataType($alertRequest->dataType);
            $condition->setUser($this->getUser());

            foreach ($validSensors as $sensor) {
                $condition->addSensor($sensor);
            }

            $entityManager->persist($condition);
            $entityManager->flush();

            $json = $serializer->serialize($condition, 'json', ['groups' => 'alert_condition:read']);
            return new JsonResponse($json, 201, [], true);


        } catch (AccessDeniedException $e) {
            return new JsonResponse([
                'errors' => ['auth' => $e->getMessage()]
            ], Response::HTTP_FORBIDDEN);
        }
        catch (\JsonException $e) {
            return new JsonResponse([
                'errors' => ['json' => 'Invalid JSON format']
            ], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $e) {
            return new JsonResponse([
                'errors' => [
                    'server' => 'An unexpected error occurred',
                    'debug' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()]
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Get a single alert condition
     * @param AlertCondition $condition
     * @param SerializerInterface $serializer
     * @return Response
     */
    #[Route('/api/v1/alert/condition/get/{id}', name: 'api.alert.condition.get', methods: ['GET'])]
    public function show(AlertCondition $condition, SerializerInterface $serializer): Response
    {
        $json = $serializer->serialize($condition, 'json', ['groups' => 'alert_condition:read']);
        return new JsonResponse($json, 200, [], true);
    }

    /**
     * Edit an alert condition
     * @param Request $request
     * @param AlertCondition $condition
     * @param EntityManagerInterface $entityManager
     * @param SerializerInterface $serializer
     * @return Response
     */
    #[Route('/api/v1/alert/condition/edit/{id}', name: 'api.alert.condition.edit', methods: ['PUT'])]
    public function edit(Request $request, AlertCondition $condition, EntityManagerInterface $entityManager, SerializerInterface $serializer): Response
    {
        $data = json_decode($request->getContent(), true);

        $condition->setCondition($data['condition']);
        $condition->setThreshold((float) $data['threshold']);
        $condition->setEnabled($data['enabled'] ?? false);
        $condition->setDataType($data['data_type'] ?? null);

        $condition->getSensors()->clear();
        foreach ($data['sensors'] as $sensorId) {
            $sensor = $entityManager->getRepository(Sensor::class)->find($sensorId);
            if ($sensor) {
                $condition->addSensor($sensor);
            }
        }
        $entityManager->flush();
        $data = $this->alertConditionToArray($condition);
        $json = $serializer->serialize($data, 'json', ['groups' => 'alert_condition:read']);
        return new JsonResponse($json, 200, [], true);
    }

    /**
     * Delete an alert condition
     * @param AlertCondition $condition
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/api/v1/alert/condition/delete/{id}', name: 'api.alert.condition.delete', methods: ['DELETE'])]
    public function delete(AlertCondition $condition, EntityManagerInterface $entityManager): Response
    {
        $entityManager->remove($condition);
        $entityManager->flush();

        return new JsonResponse(null, 204);
    }

    /**
     * Convert an alert condition to an array
     * @param AlertCondition $condition
     * @return array
     */
    protected function alertConditionToArray(AlertCondition $condition): array
    {
        return [
            'id' => $condition->getId(),
            'condition' => $condition->getCondition(),
            'threshold' => $condition->getThreshold(),
            'sensors' => array_map([$this->sensorService, 'sensorToArray'], $condition->getSensors()->toArray()),
            'enabled' => $condition->isEnabled(),
            'data_type' => $condition->getDataType(),
        ];
    }
}
