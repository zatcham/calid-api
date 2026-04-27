<?php

declare(strict_types=1);

// src/Controller/Api/V1/Sensors/SensorTagsController.php
namespace App\Sensor\Controller;

use App\Sensor\DTO\AddTagToSensorRequest;
use App\Sensor\DTO\CreateTagRequest;
use App\Sensor\DTO\UpdateTagRequest;
use App\Sensor\Entity\Sensor;
use App\Sensor\Entity\SensorTags;
use App\Shared\Service\UniqueIdGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use OpenApi\Attributes as OA;

/**
 * API controller for managing sensor tags.
 * All endpoints require authentication.
 */
#[Route('/api/v1/sensors/tags', name: 'api.sensor.tags.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Sensors - Tags', description: 'Endpoints for managing sensor tags')]
class SensorTagsController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SerializerInterface $serializer,
        private ValidatorInterface $validator,
        private UniqueIdGenerator $idGenerator
    ) {}

    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Response(response: 201, description: 'Tag created')]
    public function createTag(Request $request): JsonResponse
    {
        try {
            $createTagRequest = $this->serializer->deserialize(
                $request->getContent(),
                CreateTagRequest::class,
                'json'
            );

            $errors = $this->validator->validate($createTagRequest);
            if (count($errors) > 0) {
                return $this->json(['errors' => $errors], Response::HTTP_BAD_REQUEST);
            }

            $tag = new SensorTags();
            $tag->setName($createTagRequest->name);
            $tag->setUser($this->getUser());
            $tag->setUniqueId($this->idGenerator->generate('tag'));

            $this->entityManager->persist($tag);
            $this->entityManager->flush();

            return $this->json(
                ['message' => 'Tag created', 'tag' => $tag],
                Response::HTTP_CREATED,
                [],
                ['groups' => 'tag:read']
            );
        } catch (\Exception $e) {
            return $this->json(['error' => 'Failed to create tag'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/add', name: 'add_to_sensor', methods: ['POST'])]
    #[OA\Post(description: 'Add an existing tag to a sensor')]
    #[OA\RequestBody(
        description: 'Sensor ID and Tag ID',
        required: true,
        content: new OA\JsonContent(
            example: [
                'sensorId' => 'sensor-123',
                'tagId' => 'tag-456'
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Tag added to sensor')]
    public function addTagToSensor(Request $request): JsonResponse
    {
        try {
            $addTagRequest = $this->serializer->deserialize(
                $request->getContent(),
                AddTagToSensorRequest::class,
                'json'
            );

            $errors = $this->validator->validate($addTagRequest);
            if (count($errors) > 0) {
                return $this->json(['errors' => $errors], Response::HTTP_BAD_REQUEST);
            }

            $sensor = $this->entityManager->getRepository(Sensor::class)
                ->findOneBy(['unique_id' => $addTagRequest->sensorId]);
            $tag = $this->entityManager->getRepository(SensorTags::class)
                ->findOneBy(['uniqueId' => $addTagRequest->tagId]);

            if (!$sensor || !$tag) {
                return $this->json(
                    ['error' => !$sensor ? 'Sensor not found' : 'Tag not found'],
                    Response::HTTP_NOT_FOUND
                );
            }

            $this->validateOwnership($sensor, $tag);

            $sensor->addTag($tag);
            $this->entityManager->flush();

            return $this->json(
                ['message' => 'Tag added to sensor', 'sensor' => $sensor],
                Response::HTTP_OK,
                [],
                ['groups' => 'sensor:read']
            );
        } catch (AccessDeniedException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_FORBIDDEN);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Failed to add tag to sensor'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(description: 'List user tags')]
    #[OA\Response(response: 200, description: 'List of user tags')]
    public function getUsersTags(): JsonResponse
    {
        try {
            $user = $this->getUser();
            if (!$user) {
                throw new AccessDeniedException('User must be authenticated');
            }

            $tags = $user->getSensorTags();
            if ($tags->isEmpty()) {
                return $this->json([], Response::HTTP_OK);
            }

            return $this->json(
                $tags,
                Response::HTTP_OK,
                [],
                ['groups' => 'tag:read']
            );
        } catch (AccessDeniedException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_FORBIDDEN);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Failed to retrieve tags'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[OA\Delete(description: 'Delete a user tag')]
    #[OA\Response(response: 204, description: 'Tag deleted')]
    public function deleteTag(string $id): JsonResponse
    {
        try {
            $tag = $this->entityManager->getRepository(SensorTags::class)
                ->findOneBy(['uniqueId' => $id]);

            if (!$tag) {
                return $this->json(['error' => 'Tag not found'], Response::HTTP_NOT_FOUND);
            }

            if ($tag->getUser() !== $this->getUser()) {
                throw new AccessDeniedException('You do not have permission to delete this tag');
            }

            $this->entityManager->remove($tag);
            $this->entityManager->flush();

            return $this->json(null, Response::HTTP_NO_CONTENT);
        } catch (AccessDeniedException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_FORBIDDEN);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Failed to delete tag'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    #[OA\Put(description: 'Update a user tag')]
    #[OA\RequestBody(
        description: 'Tag name',
        required: true,
        content: new OA\JsonContent(example: ['name' => 'My new tag name'])
    )]
    #[OA\Response(response: 200, description: 'Tag updated')]
    public function updateTag(string $id, Request $request): JsonResponse
    {
        try {
            $updateTagRequest = $this->serializer->deserialize(
                $request->getContent(),
                UpdateTagRequest::class,
                'json'
            );

            $tag = $this->entityManager->getRepository(SensorTags::class)
                ->findOneBy(['uniqueId' => $id]);

            if (!$tag) {
                return $this->json(['error' => 'Tag not found'], Response::HTTP_NOT_FOUND);
            }

            if ($tag->getUser() !== $this->getUser()) {
                throw new AccessDeniedException('You do not have permission to update this tag');
            }

            $errors = $this->validator->validate($updateTagRequest);
            if (count($errors) > 0) {
                return $this->json(['errors' => $errors], Response::HTTP_BAD_REQUEST);
            }

            $tag->setName($updateTagRequest->name);
            $this->entityManager->flush();

            return $this->json(
                $tag,
                Response::HTTP_OK,
                [],
                ['groups' => 'tag:read']
            );
        } catch (AccessDeniedException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_FORBIDDEN);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Failed to update tag'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{tagId}/remove/{sensorId}', name: 'remove-from-sensor', methods: ['DELETE'])]
    #[OA\Delete(description: 'Remove a tag from a sensor')]
    #[OA\Response(response: 204, description: 'Tag removed from sensor')]
    public function removeTagFromSensor(string $sensorId, string $tagId): JsonResponse
    {
        try {
            $sensor = $this->entityManager->getRepository(Sensor::class)
                ->findOneBy(['unique_id' => $sensorId]);
            $tag = $this->entityManager->getRepository(SensorTags::class)
                ->findOneBy(['uniqueId' => $tagId]);

            if (!$sensor || !$tag) {
                return $this->json(
                    ['error' => !$sensor ? 'Sensor not found' : 'Tag not found'],
                    Response::HTTP_NOT_FOUND
                );
            }

            $this->validateOwnership($sensor, $tag);

            if (!$sensor->getTags()->contains($tag)) {
                return $this->json(
                    ['error' => 'This tag is not associated with this sensor'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $sensor->removeTag($tag);
            $this->entityManager->flush();

            return $this->json(null, Response::HTTP_NO_CONTENT);
        } catch (AccessDeniedException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_FORBIDDEN);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Failed to remove tag from sensor'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function validateOwnership(Sensor $sensor, SensorTags $tag): void
    {
        $user = $this->getUser();
        if ($sensor->getUser() !== $user) {
            throw new AccessDeniedException('You do not have permission to modify this sensor');
        }
        if ($tag->getUser() !== $user) {
            throw new AccessDeniedException('You do not have permission to use this tag');
        }
    }
}