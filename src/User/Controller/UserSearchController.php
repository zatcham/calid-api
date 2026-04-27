<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

/**
 * API controller for searching users.
 * All endpoints require authentication.
 */
#[Route('/api/v1/users', name: 'api.v1.users.search.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'User - Search', description: 'Endpoints for searching users')]
class UserSearchController extends AbstractController
{
    use ApiResponseTrait;
    #[Route('/search', name: 'get', methods: ['GET'])]
    #[OA\Get(summary: 'Search users')]
    public function searchUsers(
        Request $request, EntityManagerInterface $em): JsonResponse
    {
        $searchTerm = $request->query->get('email');

        if (!$searchTerm) {
            return $this->errorResponse(ApiErrorCode::BAD_REQUEST,'Missing search term');
        }
        if (!$this->getUser()) {
            return $this->unauthorizedResponse('Not authorized');
        }

        // Search for users by email, excluding the current user
        $users = $em->getRepository(User::class)
            ->createQueryBuilder('u')
            ->where('u.email LIKE :searchTerm')
            ->andWhere('u.id != :currentUserId')
            ->setParameter('searchTerm', '%' . $searchTerm . '%')
            ->setParameter('currentUserId', $this->getUser()->getId())
            ->setMaxResults(10)  // Limit results for performance
            ->getQuery()
            ->getResult();

        // Map to array with only necessary information
        $results = array_map(static function ($user) {
            return [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                // Add other fields you want to return, like name if you have it
            ];
        }, $users);

        return $this->json($results);
    }
}