<?php
// src/Controller/Api/V1/Alerts/SensorAlertConditionController.php

namespace App\Controller\Api\V1\Alerts;

use App\Entity\Sensor;
use App\Entity\AlertCondition;
use App\Repository\AlertConditionRepository;
use App\Service\SensorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Serializer\SerializerInterface;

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
    public function new(Request $request, EntityManagerInterface $entityManager, SerializerInterface $serializer): Response
    {
        $data = json_decode($request->getContent(), true);
        $condition = new AlertCondition();

        // Assuming 'condition', 'threshold', 'sensors' fields in request body, TODO : Validate input
        $condition->setCondition($data['condition']);
        $condition->setThreshold($data['threshold']);
        $condition->setEnabled($data['enabled'] ?? false);
        $condition->setDataType($data['data_type'] ?? null);
        $condition->setUser($this->getUser());

        foreach ($data['sensors'] as $sensorId) {
            $sensor = $entityManager->getRepository(Sensor::class)->find($sensorId);
            if ($sensor) {
                $condition->addSensor($sensor);
            }
        }

        $entityManager->persist($condition);
        $entityManager->flush();

        $json = $serializer->serialize($condition, 'json', ['groups' => 'alert_condition:read']);
        return new JsonResponse($json, 201, [], true);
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
