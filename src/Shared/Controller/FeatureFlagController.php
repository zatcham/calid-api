<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Shared\Entity\FeatureFlag;
use App\Shared\Repository\FeatureFlagRepository;
use App\Shared\Response\ApiResponseTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/admin/feature-flags')]
#[IsGranted('ROLE_ADMIN')]
class FeatureFlagController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FeatureFlagRepository $repository,
    ) {
    }

    #[Route('', name: 'feature_flags_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $flags = $this->repository->findAll();
        return $this->successResponse([
            'flags' => array_map(fn (FeatureFlag $f) => [
                'key' => $f->getKey(),
                'enabled' => $f->isEnabled(),
                'rollout' => $f->getRollout(),
                'description' => $f->getDescription(),
                'updated_at' => $f->getUpdatedAt()->format(\DateTimeInterface::ATOM),
            ], $flags),
        ]);
    }

    #[Route('', name: 'feature_flags_upsert', methods: ['POST'])]
    public function upsert(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $key = $payload['key'] ?? null;
        $enabled = (bool) ($payload['enabled'] ?? false);
        $rollout = (int) ($payload['rollout'] ?? 100);
        $description = $payload['description'] ?? null;

        if (!$key) {
            return $this->validationErrorResponse(['key' => ['Key is required']]);
        }

        $flag = $this->repository->findByKey($key) ?? new FeatureFlag();
        $flag->setKey($key)
            ->setEnabled($enabled)
            ->setRollout($rollout)
            ->setDescription($description);

        $this->em->persist($flag);
        $this->em->flush();

        return $this->successResponse([
            'key' => $flag->getKey(),
            'enabled' => $flag->isEnabled(),
            'rollout' => $flag->getRollout(),
            'description' => $flag->getDescription(),
        ]);
    }
}
