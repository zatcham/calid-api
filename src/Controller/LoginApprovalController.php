<?php

namespace App\Controller;

use App\Entity\LoginAttempt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Handles the login approval process for suspicious login attempts.
 */
class LoginApprovalController extends AbstractController
{
    /**
     * Approves a login attempt.
     * @param string $id
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/login/approval/{id}', name: 'login_approval')]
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
}
