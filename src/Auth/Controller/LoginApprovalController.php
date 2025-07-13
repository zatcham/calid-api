<?php

namespace App\Auth\Controller;

use App\User\Entity\LoginAttempt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Handles the login approval process for suspicious login attempts.
 */
#[Route('/auth/login/approval', name: 'api.auth.login.approval.')]
class LoginApprovalController extends AbstractController
{
    /**
     * Approves a login attempt.
     * @param string $id
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/approve/{id}', name: 'approve')]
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

    #[Route('/approve', name: 'approve_post', methods: ['POST'])]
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
