<?php
namespace App\Security;

use App\Entity\Sensor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

class SensorApiAuthenticator extends AbstractAuthenticator
{
    private EntityManagerInterface $em;
    private UserProviderInterface $sensorProvider;

    public function __construct(EntityManagerInterface $em, UserProviderInterface $sensorProvider)
    {
        $this->sensorProvider = $sensorProvider;
        $this->em = $em;
    }

    public function supports(Request $request): bool
    {
        return $request->headers->has('X-Sensor-Api-Key');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $apiKey = $request->headers->get('X-Sensor-Api-Key');
        if (null === $apiKey) {
            throw new CustomUserMessageAuthenticationException('Missing API key');
        }

        $uniqueId = $request->headers->get('X-Sensor-Id');
        if (null === $uniqueId) {
            throw new CustomUserMessageAuthenticationException('Missing sensor ID');
        }

        $sensor = $this->em->getRepository(Sensor::class)->findOneBy([
            'api_key' => $apiKey,
            'unique_id' => $uniqueId
        ]);

        if (!$sensor) {
            throw new CustomUserMessageAuthenticationException('Invalid API key or unique ID');
        }

        $sensorProvider = new SensorProvider($this->em);

        return new SelfValidatingPassport(new UserBadge($sensor->getUniqueId(), function($uniqueId) {
            return $this->sensorProvider->loadUserByIdentifier($uniqueId);
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null; // Shouldn't need anything special if it succeeds
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        $data = [
            'message' => strtr($exception->getMessageKey(), $exception->getMessageData()),
        ];

        return new JsonResponse($data, Response::HTTP_UNAUTHORIZED);
    }
}
