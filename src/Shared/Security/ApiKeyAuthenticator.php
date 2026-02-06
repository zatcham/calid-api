<?php

declare(strict_types=1);

namespace App\Shared\Security;

use App\Shared\Repository\ApiKeyRepository;
use App\User\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

class ApiKeyAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly ApiKeyRepository $repository,
        private readonly UserProviderInterface $userProvider,
    ) {
    }

    public function supports(Request $request): bool
    {
        return str_starts_with($request->getPathInfo(), '/api')
            && ($request->headers->has('X-API-Key') || $request->query->has('api_key'));
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $apiKey = $request->headers->get('X-API-Key') ?? $request->query->get('api_key');
        if (!$apiKey) {
            throw new CustomUserMessageAuthenticationException('API key missing');
        }

        $apiKeyEntity = $this->repository->findActiveByKey($apiKey);
        if (!$apiKeyEntity || ($apiKeyEntity->getExpiresAt() && $apiKeyEntity->getExpiresAt() < new \DateTimeImmutable())) {
            throw new CustomUserMessageAuthenticationException('Invalid or expired API key');
        }

        $user = $apiKeyEntity->getUser();
        if (!$user instanceof User) {
            throw new CustomUserMessageAuthenticationException('Invalid API key');
        }

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), function ($identifier) {
            return $this->userProvider->loadUserByIdentifier($identifier);
        }, fn (UserInterface $loaded) => $this->markUsage($apiKeyEntity)));
    }

    public function onAuthenticationSuccess(Request $request, $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNAUTHORIZED);
    }

    private function markUsage($apiKeyEntity): void
    {
        $apiKeyEntity->setLastUsedAt(new \DateTimeImmutable());
        $apiKeyEntity->incrementUsageCount();
        $this->repository->getEntityManager()->flush();
    }
}
