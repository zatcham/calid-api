<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\User\DTO\ChangePasswordDTO;
use App\User\Entity\LoginAttempt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use OpenApi\Attributes as OA;

/**
 * API controller for user security settings.
 * All endpoints require authentication.
 */
#[Route('/api/v1/user/security', name: 'api.user.security.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'User - Security', description: 'Endpoints for managing user security settings')]
class UserSecurityController extends AbstractController
{

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * Get the last 5 login attempts for the current user
     * @return Response
     */
    #[Route('/login-attempts', name: 'login-attempts', methods: ['GET'])]
    #[OA\Response(response: 200, description: 'List of login attempts')]
    public function getLastLoginAttempts() : Response
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }
        $usersAttempts = $user->getLoginAttempts()->toArray();
        $last10Attempts = array_slice($usersAttempts, -5);
        $attemptsArray = [];
        foreach ($last10Attempts as $attempt) {
            $attemptArray = [];
            if (isset($attempt->getIpDetails()['city'])) {
                $attemptArray['city'] = $attempt->getIpDetails()['city'];
                $attemptArray['region'] = $attempt->getIpDetails()['region'];
                $attemptArray['country'] = $attempt->getIpDetails()['country'];
//                $attemptArray['isp'] = $attempt->getIpDetails()['isp'];
            } else {
                $attemptArray['city'] = 'Unknown';
                $attemptArray['region'] = 'Unknown';
                $attemptArray['country'] = 'Unknown';
            }
            if ($attempt->getIpAddress() == '::1' || $attempt->getIpAddress() == '127.0.0.1') {
                $attemptArray['city'] = 'Localhost';
            }
            $attemptArray['id'] = $attempt->getId();
            $attemptArray['user_agent'] = $attempt->getUserAgent();
            $attemptArray['successful'] = $attempt->isSuccessful();
            $attemptArray['verified'] = $attempt->isVerified();
            $attemptArray['timestamp'] = $attempt->getTimestamp();
            $attemptArray['revoked'] = $attempt->isRevoked();
            $attemptsArray[] = $attemptArray;
        }

        return new JsonResponse($attemptsArray, Response::HTTP_OK);
    }

    /**
     * Revoke a refresh token
     * @param Request $request
     * @param EntityManagerInterface $em
     * @return Response
     */
    #[Route('/revoke', name: 'revoke-token', methods: ['POST'])]
    #[OA\Response(response: 200, description: 'Refresh token revoked')]
    public function revokeRefreshToken(Request $request, EntityManagerInterface $em) : Response
    {
        $requestData = json_decode($request->getContent(), true); // Axios is sending data in JSON
        $id = $requestData['id'] ?? null;

        if (!$id) {
            return new JsonResponse(['message' => 'ID parameter missing'], Response::HTTP_BAD_REQUEST);
        }
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }
        $loginAttempt = $em->getRepository(LoginAttempt::class)->find($id['id']);
        if (!$loginAttempt) {
            return new JsonResponse(['message' => 'Refresh token not found' . $id], Response::HTTP_NOT_FOUND);
        }
        if ($loginAttempt->getUser() !== $user) {
            return new JsonResponse(['message' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        // Remove the refresh token association from login attempt as otherwise we will have a constraint issue
        $refreshToken = $loginAttempt->getRefreshToken();
        if ($refreshToken) {
            $loginAttempts = $em->getRepository(LoginAttempt::class)->findBy(['refreshToken' => $refreshToken]);
            foreach($loginAttempts as $attempt) {
                $attempt->setRefreshToken(null);
                $attempt->setRevoked(true);
                $em->persist($attempt);
            }
//            $loginAttempt->setRefreshToken(null);
//            $loginAttempt->setRevoked(true);
//            $em->persist($loginAttempt);
            $em->flush(); // Flush em before deleting token

            // We can now remove the refresh token
            $em->remove($refreshToken);

            $em->flush();
            return new JsonResponse(['message' => 'Refresh token revoked'], Response::HTTP_OK);
        } else { // If a refresh token doesn't exist, 404 so frontend knows
            return new JsonResponse(['message' => 'Refresh token not found'], Response::HTTP_NOT_FOUND);
        }
    }

    #[Route('/change-password', name: 'change-password', methods: ['POST'])]
    #[OA\Response(response: 200, description: 'Password changed successfully')]
    public function changePassword(Request $request, EntityManagerInterface $em): JsonResponse {
        try {
            /** @var ChangePasswordDTO $passwordDTO */
            $passwordDTO = $this->serializer->deserialize(
                $request->getContent(),
                ChangePasswordDTO::class,
                'json'
            );

            $violations = $this->validator->validate($passwordDTO);
            if (count($violations) > 0) {
                $errors = [];
                foreach ($violations as $violation) {
                    $errors[$violation->getPropertyPath()] = $violation->getMessage();
                }
                return new JsonResponse(['errors' => $errors], Response::HTTP_BAD_REQUEST);
            }

            $user = $this->getUser();
            if (!$user) {
                return new JsonResponse(
                    ['message' => 'User not found'],
                    Response::HTTP_UNAUTHORIZED
                );
            }

            // Verify current password
            if (!$this->passwordHasher->isPasswordValid($user, $passwordDTO->currentPassword)) {
                return new JsonResponse(
                    ['message' => 'Current password is incorrect'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // Hash and set new password
            $hashedPassword = $this->passwordHasher->hashPassword(
                $user,
                $passwordDTO->newPassword
            );
            $user->setPassword($hashedPassword);

            $em->persist($user);
            $em->flush();

            return new JsonResponse(
                ['message' => 'Password changed successfully'],
                Response::HTTP_OK
            );

        } catch (\Exception $e) {
            return new JsonResponse(
                ['message' => 'An error occurred while changing the password'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

}