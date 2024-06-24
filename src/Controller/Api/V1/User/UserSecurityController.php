<?php

namespace App\Controller\Api\V1\User;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class UserSecurityController extends AbstractController
{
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

            $attemptArray['user_agent'] = $attempt->getUserAgent();
            $attemptArray['successful'] = $attempt->isSuccessful();
            $attemptArray['verified'] = $attempt->isVerified();
            $attemptArray['timestamp'] = $attempt->getTimestamp();
            $attemptsArray[] = $attemptArray;
        }

        return new JsonResponse($attemptsArray, Response::HTTP_OK);
    }

}