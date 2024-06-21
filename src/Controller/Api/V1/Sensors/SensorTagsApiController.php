<?php

namespace App\Controller\Api\V1\Sensors;

use App\Entity\Sensor;
use App\Entity\SensorTags;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * API Controller for Sensor Tags. TODO : Complete
 */
class SensorTagsApiController extends AbstractController
{
    /**
     * Create a tag
     * @param Request $request
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('/api/v1/tags/create', name: 'api.tag-create', methods: ['POST'])]
    public function createTag(Request $request, EntityManagerInterface $em): JsonResponse {
        $data = json_decode($request->getContent(), true);
        $tagName = $data['name'];
        if (!$tagName || empty($tagName)) { // TODO : Enough validiation?
            return new JsonResponse(['message' => 'Tag name is required'], 400);
        }
        $tag = new SensorTags();
        $tag->setName($tagName);
        $tag->setUser($this->getUser());
        $tag->setUniqueId($this->generateTagId());
        $em->persist($tag);
        $em->flush();
        return new JsonResponse(['message' => 'Tag created', 'tag' => $tag], 201);
    }

    /**
     * Add a tag to a sensor
     * @param Request $request
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('/api/v1/sensor/tags/add', name: 'api.sensor-tags-add', methods: ['POST'])]
    public function addTagToSensor(Request $request, EntityManagerInterface $em) : JsonResponse {
        $data = json_decode($request->getContent(), true);
        $sensorId = $data['sensor_id']; // Actually unique ID of sensor
        $tagId = $data['tag_id'];
        $sensor = $em->getRepository(Sensor::class)->findOneBy(['unique_id' => $sensorId]);
        $tag = $em->getRepository(SensorTags::class)->findOneBy(['uniqueId' => $tagId]); // Why did I use 2 different capitalisations?

        if (!$sensor) {
            return new JsonResponse(['message' => 'Sensor not found'], 404);
        }
        if (!$tag) {
            return new JsonResponse(['message' => 'Tag not found'], 404);
        }
        if ($this->getUser() !== $sensor->getUser()) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }
        if ($this->getUser() !== $tag->getUser()) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }

        $sensor->addTag($tag);
        $em->persist($sensor);
        $em->flush();
        return new JsonResponse(['message' => 'Tag added to sensor', 'sensor' => $sensor], 200);
    }

    /**
     * Get all tags that belong to a user
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/api/v1/tags/list', name: 'api.tags-list', methods: ['GET'])]
    public function getUsersTags(Request $request) : JsonResponse {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }
        $tags = $user->getSensorTags();
        if (count($tags) === 0) {
            return new JsonResponse(['message' => 'No tags found'], 404);
        }
        $tagsArray = array();
        foreach($tags as $tag) {
            $tagArray['name'] = $tag->getName();
            $tagArray['unique_id'] = $tag->getUniqueId();
            $tagArray['created_at'] = $tag->getCreatedAt()->format('Y-m-d H:i:s');
            $tagsArray[] = $tagArray;
        }
        return new JsonResponse($tagsArray, 200);
    }


    // Helper functions

    /**
     * Generate an ID for the tag
     * @return string
     */
    private function generateTagId(): string {
        return uniqid('tag_', true); // Why do i not use this more
    }

}
