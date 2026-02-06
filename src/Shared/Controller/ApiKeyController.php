<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Shared\Entity\ApiKey;
use App\Shared\Repository\ApiKeyRepository;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

#[Route('/api/admin/api-keys')]
#[IsGranted('ROLE_ADMIN')]
class ApiKeyController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ApiKeyRepository $repository,
    ) {
    }

    #[Route('', name: 'api_keys_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $keys = $this->repository->findAll();
        return $this->successResponse([
            'keys' => array_map(fn (ApiKey $k) => [
                'key' => $k->getKey(),
                'user_id' => $k->getUser()->getId(),
                'active' => $k->isActive(),
                'scopes' => $k->getScopes(),
                'expires_at' => $k->getExpiresAt()?->format(\DateTimeInterface::ATOM),
                'created_at' => $k->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ], $keys),
        ]);
    }

    #[Route('', name: 'api_keys_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $userId = $payload['user_id'] ?? null;
        $scopes = $payload['scopes'] ?? [];
        $ttlDays = $payload['ttl_days'] ?? null;

        if (!$userId) {
            return $this->validationErrorResponse(['user_id' => ['user_id is required']]);
        }

        /** @var User|null $user */
        $user = $this->em->getRepository(User::class)->find($userId);
        if (!$user) {
            return $this->validationErrorResponse(['user_id' => ['user not found']]);
        }

        $apiKey = new ApiKey();
        $apiKey->setKey(bin2hex(random_bytes(32)))
            ->setUser($user)
            ->setScopes($scopes ?: null);

        if ($ttlDays) {
            $apiKey->setExpiresAt((new \DateTimeImmutable())->modify('+' . (int)$ttlDays . ' days'));
        }

        $this->em->persist($apiKey);
        $this->em->flush();

        return $this->successResponse([
            'key' => $apiKey->getKey(),
            'user_id' => $user->getId(),
            'scopes' => $apiKey->getScopes(),
            'expires_at' => $apiKey->getExpiresAt()?->format(\DateTimeInterface::ATOM),
        ]);
    }

    #[Route('/revoke', name: 'api_keys_revoke', methods: ['POST'])]
    public function revoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $key = $payload['key'] ?? null;
        if (!$key) {
            return $this->validationErrorResponse(['key' => ['key is required']]);
        }

        $apiKey = $this->repository->findOneBy(['key' => $key]);
        if (!$apiKey) {
            return $this->notFoundResponse('Key not found');
        }

        $apiKey->setActive(false);
        $this->em->flush();

        return $this->successResponse(['revoked' => true]);
    }
}
