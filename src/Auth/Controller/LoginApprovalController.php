<?php

declare(strict_types=1);

namespace App\Auth\Controller;

use App\User\Entity\LoginAttempt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

/**
 * Handles the login approval process for suspicious login attempts.
 * All endpoints in this controller are PUBLIC - they are accessed via email links.
 */
#[Route('/api/v1/auth/login/approval', name: 'api.auth.login.approval.')]
#[IsGranted('IS_AUTHENTICATED_ANONYMOUSLY')]
#[OA\Tag(name: 'Auth - Login Approval', description: 'Endpoints for approving login attempts')]
class LoginApprovalController extends AbstractController
{
    /**
     * PUBLIC ENDPOINT: Approves a login attempt via email link.
     * @param string $id
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/approve/{id}', name: 'approve', methods: ['GET'])]
    #[OA\Response(response: 302, description: 'Login attempt approved')]
    public function approve(string $id, EntityManagerInterface $entityManager): Response
    {
        $loginAttempt = $entityManager->getRepository(LoginAttempt::class)->findOneBy(['uniqueId' => $id]);

        if (!$loginAttempt || $loginAttempt->isVerified()) {
            return $this->redirect($_ENV['VUE_APP_URL'] . '/signin');
        }

        $loginAttempt->setVerified(true);
        $entityManager->flush();

        // TODO : Is this the right path
        return $this->redirect($_ENV['VUE_APP_URL'] . '/signin');
    }

    /**
     * PUBLIC ENDPOINT: Approves a login attempt via POST (used by frontend).
     */
    #[Route('/approve', name: 'approve_post', methods: ['POST'])]
    #[OA\Post(description: 'Approve a login attempt via POST request')]
    public function postApprove(Request $request, EntityManagerInterface $em) {
        $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new JsonResponse(['message' => 'Invalid JSON data'], 400);
        }

        if (!is_array($data)) {
            return new JsonResponse(['message' => 'Invalid data format', 'data' => $data], 400);
        }

        if (!isset($data['id'])) {
            return new JsonResponse(['message' => 'Missing id', 'data' => $data], 400);
        }
        $id = $data['id'];
        $loginAttempt = $em->getRepository(LoginAttempt::class)->findOneBy(['uniqueId' => $id]);
        if (!$loginAttempt) {
            return new JsonResponse(['message' => 'Login attempt not found'], 404);
        }
        if ($loginAttempt->isVerified()) {
            return new JsonResponse(['message' => 'Login attempt already approved'], 400);
        }
        $loginAttempt->setVerified(true);
        $em->flush();
        return new JsonResponse(['message' => 'Login attempt approved'], 200);

    }
}
