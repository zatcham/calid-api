<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class UserApiController extends AbstractController
{
    #[Route('/api/v1/user/info', name: 'api.user-info')]
    public function getUserInfo(): Response
    {
        $user = $this->getUser();

        if (!$user) {
            return new JsonResponse(['message' => 'Not authorized'], 403);
        }

        $userArray = array();
        $userArray['full_name'] = ($user->getFirstName() . ' ' . $user->getLastName());
        $userArray['first_name'] = $user->getFirstName();
        $userArray['last_name'] = $user->getLastName();
        $userArray['roles'] = $user->getRoles();
        $userArray['email'] = $user->getEmail();
        return new JsonResponse($userArray, 200);
    }
}
