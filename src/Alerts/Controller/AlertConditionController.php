<?php

declare(strict_types=1);
// src/Controller/Api/V1/Alerts/SensorAlertConditionController.php

namespace App\Alerts\Controller;

use App\Alerts\DTO\AlertConditionRequest;
use App\Alerts\Entity\AlertCondition;
use App\Alerts\Repository\AlertConditionRepository;
use App\Sensor\Entity\Sensor;
use App\Sensor\Service\SensorService;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use OpenApi\Attributes as OA;

/**
 * API controller for managing alert conditions.
 * All endpoints require authentication.
 */
#[Route('/api/v1/alert/condition', name: 'api.alert.condition.')]
#[OA\Tag(name: 'Alert Conditions', description: 'Alert conditions for sensors')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class AlertConditionController extends AbstractController
{
    use ApiResponseTrait;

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
    #[Route('', name: 'get-all', methods: ['GET'])]
    #[OA\Response(response: 200, description: 'List of alert conditions')]
    public function index(AlertConditionRepository $repository, SerializerInterface $serializer): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse();
        }
        $conditions = $repository->findBy(['user' => $user]);
        if (!$conditions) {
            return $this->successResponse([]);
        }
        $data = array_map([$this, 'alertConditionToArray'], $conditions);

        return $this->successResponse($data);
    }

    /**
     * Create a new alert condition
     * @param Request $request
     * @param EntityManagerInterface $entityManager
     * @param SerializerInterface $serializer
     * @param ValidatorInterface $validator
     * @return Response
     */
    #[Route('', name: 'new', methods: ['POST'])]
    #[OA\Response(response: 201, description: 'New alert condition created')]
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

            if ($alertRequest->condition === 'dsl' && !$alertRequest->dslExpression) {
                return new JsonResponse(['errors' => ['dsl_expression' => 'dsl_expression is required for DSL conditions']], Response::HTTP_BAD_REQUEST);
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
            $condition->setDslExpression($alertRequest->dslExpression);
            if ($alertRequest->dataType) {
                $condition->setDataType($alertRequest->dataType);
            }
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
                    'server' => 'An unexpected error occurred']
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Get a single alert condition
     * @param AlertCondition $condition
     * @param SerializerInterface $serializer
     * @return Response
     */
    #[Route('/{id}', name: 'get-one', methods: ['GET'])]
    #[OA\Response(response: 200, description: 'Alert condition details')]
    public function show(AlertCondition $condition, SerializerInterface $serializer): Response
    {
        $data = $this->alertConditionToArray($condition);
        return $this->successResponse($data);
    }

    /**
     * Edit an alert condition
     * @param Request $request
     * @param AlertCondition $condition
     * @param EntityManagerInterface $entityManager
     * @param SerializerInterface $serializer
     * @return Response
     */
    #[Route('/{id}', name: 'edit', methods: ['PUT'])]
    #[OA\Response(response: 200, description: 'Alert condition updated')]
    public function edit(Request $request, AlertCondition $condition, EntityManagerInterface $entityManager, SerializerInterface $serializer): Response
    {
        $data = json_decode($request->getContent(), true);

        $condition->setCondition($data['condition']);
        $condition->setThreshold((float) $data['threshold']);
        $condition->setDslExpression($data['dsl_expression'] ?? null);
        if (!empty($data['data_type'])) {
            $condition->setDataType($data['data_type']);
        }
        if (($condition->getCondition() === 'dsl') && !$condition->getDslExpression()) {
            return $this->validationErrorResponse('dsl_expression is required when condition is dsl');
        }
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
        $responseData = $this->alertConditionToArray($condition);
        return $this->successResponse($responseData);
    }

    /**
     * Delete an alert condition
     * @param AlertCondition $condition
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[OA\Response(response: 204, description: 'Alert condition deleted')]
    public function delete(AlertCondition $condition, EntityManagerInterface $entityManager): Response
    {
        $entityManager->remove($condition);
        $entityManager->flush();

        return $this->noContentResponse();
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
