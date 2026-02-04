<?php

namespace App\Auth\Controller;

use App\Auth\Service\PasskeyService;
use App\User\Entity\User;
use Gesdinet\JWTRefreshTokenBundle\Generator\RefreshTokenGeneratorInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Serializer\SerializerInterface;

#[Route('/api/auth/passkey', name: 'api.auth.passkey.')]
class PasskeyController extends AbstractController
{
    public function __construct(
        private readonly PasskeyService $passkeyService,
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly RefreshTokenGeneratorInterface $refreshTokenGenerator,
        private readonly RefreshTokenManagerInterface $refreshTokenManager,
        private readonly SerializerInterface $serializer,
    ) {}

    #[Route('s', name: 'list', methods: ['GET'])]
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
    public function registerOptions(#[CurrentUser] User $user): JsonResponse
    {
        $options = $this->passkeyService->generateRegistrationOptions($user);
        
        return $this->json($options, context: ['groups' => ['webauthn']]);
    }

    #[Route('/register/verify', name: 'register.verify', methods: ['POST'])]
    public function registerVerify(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $credential = $data['credential'] ?? '';
        $name = $data['name'] ?? 'My Passkey';

        if (!$credential) {
            return $this->json(['error' => 'Missing credential'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $passkey = $this->passkeyService->verifyRegistration(
                $user,
                json_encode($credential),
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

    #[Route('/login/options', name: 'login.options', methods: ['POST'])]
    public function loginOptions(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $email = $data['email'] ?? null;

        $options = $this->passkeyService->generateAuthenticationOptions($email);
        
        return $this->json($options, context: ['groups' => ['webauthn']]);
    }

    #[Route('/login/verify', name: 'login.verify', methods: ['POST'])]
    public function loginVerify(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $credential = $data['credential'] ?? '';

        if (!$credential) {
            return $this->json(['error' => 'Missing credential'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $user = $this->passkeyService->verifyAuthentication(json_encode($credential));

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
    public function delete(int $id, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->passkeyService->deletePasskey($id, $user)) {
            return $this->json(['error' => 'Passkey not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['success' => true, 'message' => 'Passkey deleted']);
    }
}
