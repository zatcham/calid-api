<?php

namespace App\Controller\Api\V1\User;

use App\Entity\LoginAttempt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class UserSecurityController extends AbstractController
{

    /**
     * Get the last 5 login attempts for the current user
     * @return Response
     */
    #[Route('/api/v1/user/security/login-attempts', name: 'api.user.security.login-attempts', methods: ['GET'])]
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
    #[Route('/api/v1/user/security/revoke', name: 'api.user.security.revoke', methods: ['POST'])]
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

}