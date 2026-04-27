<?php

declare(strict_types=1);

namespace App\Auth\Controller;

use App\Auth\Service\PasskeyService;
use App\User\Entity\User;
use Gesdinet\JWTRefreshTokenBundle\Generator\RefreshTokenGeneratorInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Manages passkey authentication.
 * Some endpoints are public (login flow), others require authentication.
 */
#[Route('/api/v1/auth/passkey', name: 'api.auth.passkey.')]
#[OA\Tag(name: 'Auth - Passkeys', description: 'WebAuthn passkey authentication and management')]
class PasskeyController extends AbstractController
{
    public function __construct(
        private readonly PasskeyService $passkeyService,
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly RefreshTokenGeneratorInterface $refreshTokenGenerator,
        private readonly RefreshTokenManagerInterface $refreshTokenManager,
        private readonly SerializerInterface $serializer,
    ) {}

    #[Route('/list', name: 'list', methods: ['GET'])]
    #[Route('s', name: 'list.alias', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[OA\Get(
        summary: 'List passkeys',
        description: 'Returns all registered passkeys for the authenticated user'
    )]
    #[OA\Response(
        response: 200,
        description: 'List of passkeys',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'passkeys', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(property: 'createdAt', type: 'string', format: 'date-time'),
                new OA\Property(property: 'lastUsedAt', type: 'string', format: 'date-time', nullable: true),
            ])),
        ])
    )]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        $passkeys = $this->passkeyService->getPasskeys($user);

        return $this->json([
            'passkeys' => array_map(fn($passkey) => [
                'id' => $passkey->getId(),
                'name' => $passkey->getName(),
                'createdAt' => $passkey->getCreatedAt()->format('c'),
                'lastUsedAt' => $passkey->getLastUsedAt()?->format('c'),
            ], $passkeys),
        ]);
    }

    #[Route('/register/options', name: 'register.options', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[OA\Post(
        summary: 'Get passkey registration options',
        description: 'Generates WebAuthn registration options for creating a new passkey'
    )]
    #[OA\Response(response: 200, description: 'Registration options for WebAuthn credential creation')]
    public function registerOptions(#[CurrentUser] User $user): JsonResponse
    {
        $result = $this->passkeyService->generateRegistrationOptions($user);
        
        return $this->json([
            'options' => $result['options'],
            'challengeToken' => $result['challengeToken'],
        ]);
    }

    #[Route('/register/verify', name: 'register.verify', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[OA\Post(
        summary: 'Verify passkey registration',
        description: 'Verifies and stores a newly created WebAuthn credential'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['credential', 'challengeToken'],
            properties: [
                new OA\Property(property: 'credential', type: 'object', description: 'WebAuthn credential response'),
                new OA\Property(property: 'challengeToken', type: 'string', description: 'Challenge token from registration options'),
                new OA\Property(property: 'name', type: 'string', description: 'Friendly name for the passkey'),
            ]
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Passkey registered successfully',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'success', type: 'boolean'),
            new OA\Property(property: 'passkey', type: 'object', properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(property: 'createdAt', type: 'string', format: 'date-time'),
            ]),
        ])
    )]
    #[OA\Response(response: 400, description: 'Invalid credential or verification failed')]
    public function registerVerify(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $credential = $data['credential'] ?? '';
        $challengeToken = $data['challengeToken'] ?? '';
        $name = $data['name'] ?? 'My Passkey';

        if (!$credential || !$challengeToken) {
            return $this->json(['error' => 'Missing credential or challengeToken'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $passkey = $this->passkeyService->verifyRegistration(
                $user,
                json_encode($credential),
                $challengeToken,
                $name
            );

            return $this->json([
                'success' => true,
                'passkey' => [
                    'id' => $passkey->getId(),
                    'name' => $passkey->getName(),
                    'createdAt' => $passkey->getCreatedAt()->format('c'),
                ],
            ]);
        } catch (\Exception $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * PUBLIC ENDPOINT: Get passkey login options (part of authentication flow).
     */
    #[Route('/login/options', name: 'login.options', methods: ['POST'])]
    #[OA\Post(
        summary: 'Get passkey login options',
        description: 'Generates WebAuthn authentication options for passkey login (public endpoint)'
    )]
    #[OA\RequestBody(
        required: false,
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'email', type: 'string', description: 'Optional email to filter allowed credentials'),
        ])
    )]
    #[OA\Response(response: 200, description: 'Authentication options for WebAuthn assertion')]
    public function loginOptions(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $email = $data['email'] ?? null;

        $result = $this->passkeyService->generateAuthenticationOptions($email);
        
        return $this->json([
            'options' => $result['options'],
            'challengeToken' => $result['challengeToken'],
        ]);
    }

    /**
     * PUBLIC ENDPOINT: Verify passkey login (part of authentication flow).
     */
    #[Route('/login/verify', name: 'login.verify', methods: ['POST'])]
    #[OA\Post(
        summary: 'Verify passkey login',
        description: 'Verifies WebAuthn assertion and returns JWT tokens (public endpoint)'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['credential', 'challengeToken'],
            properties: [
                new OA\Property(property: 'credential', type: 'object', description: 'WebAuthn assertion response'),
                new OA\Property(property: 'challengeToken', type: 'string', description: 'Challenge token from login options'),
            ]
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Login successful',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'token', type: 'string', description: 'JWT access token'),
            new OA\Property(property: 'refresh_token', type: 'string', description: 'JWT refresh token'),
        ])
    )]
    #[OA\Response(response: 400, description: 'Missing credential or challengeToken')]
    #[OA\Response(response: 401, description: 'Authentication failed')]
    public function loginVerify(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $credential = $data['credential'] ?? '';
        $challengeToken = $data['challengeToken'] ?? '';

        if (!$credential || !$challengeToken) {
            return $this->json(['error' => 'Missing credential or challengeToken'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $user = $this->passkeyService->verifyAuthentication(json_encode($credential), $challengeToken);

            // Issue JWT tokens
            $token = $this->jwtManager->create($user);
            
            $refreshToken = $this->refreshTokenGenerator->createForUserWithTtl(
                $user,
                (new \DateTime())->modify('+1 month')->getTimestamp()
            );
            $this->refreshTokenManager->save($refreshToken);

            return $this->json([
                'token' => $token,
                'refresh_token' => $refreshToken->getRefreshToken(),
            ]);
        } catch (\Exception $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNAUTHORIZED);
        }
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[OA\Delete(
        summary: 'Delete passkey',
        description: 'Deletes a registered passkey'
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'Passkey deleted successfully')]
    #[OA\Response(response: 404, description: 'Passkey not found')]
    public function delete(int $id, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->passkeyService->deletePasskey($id, $user)) {
            return $this->json(['error' => 'Passkey not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['success' => true, 'message' => 'Passkey deleted']);
    }
}
