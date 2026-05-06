<?php

declare(strict_types=1);
namespace App\Auth\Security;

use App\Sensor\Entity\Sensor;
use App\Sensor\Security\SensorProvider;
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

    /**
     * Check if the request has the necessary headers
     * @param Request $request
     * @return bool
     */
    public function supports(Request $request): bool
    {
        $path = $request->getPathInfo();
        if (!preg_match('#^/api(?:/v1)?/sensor/m2m/#', $path)) {
            return false;
        }

        return !str_ends_with($path, '/heartbeat');
    }

    /**
     * Authenticate the request for the sensor API
     * @param Request $request
     * @return SelfValidatingPassport
     */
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

    /**
     * Called when authentication is successful, but not needed for this authenticator
     * @param Request $request
     * @param TokenInterface $token
     * @param string $firewallName
     * @return Response|null
     */
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null; // Shouldn't need anything special if it succeeds
    }

    /**
     * Called when authentication fails
     * @param Request $request
     * @param AuthenticationException $exception
     * @return JsonResponse
     */
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        $data = [
            'message' => strtr($exception->getMessageKey(), $exception->getMessageData()),
        ];

        return new JsonResponse($data, Response::HTTP_UNAUTHORIZED);
    }
}
