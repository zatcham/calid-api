<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * API Controller to handle User Settings
 */
class UserSettingsController extends AbstractController
{
    /**
     * Get user's settings
     * @return Response
     */
    #[Route('/api/v1/user/settings', name: 'api.user.settings', methods: ['GET'])]
    public function getUserSettings(): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Forbidden'], 403);
        }
        $userSettings = $user->getUserSettings();
        if (!$userSettings) {
            return new JsonResponse(['message' => 'User settings not found'], 404);
        }
        $data = [
            'dark_mode' => $userSettings->isDarkMode() ?? false,
        ];
        return new JsonResponse($data, 200);
    }

    /**
     * Update user's settings
     * @param Request $request
     * @param EntityManagerInterface $em
     * @return Response
     */
    #[Route('/api/v1/user/settings', name: 'api.user.settings.update', methods: ['POST'])]
    public function setUserSettings(Request $request, EntityManagerInterface $em) : Response {
        $user = $this->getUser();
        $data = json_decode($request->getContent(), true);
        $userSettings = $user->getUserSettings();
        if (!$userSettings) { // If user has never changed settings before, create them
            $userSettings = new UserSettings();
            $userSettings->setUser($user);
            // TODO
        } else { // Already has them, just update
            // Check dark mode
            if (isset($data['dark_mode']) && is_bool($data['dark_mode']) && $data['dark_mode'] !== $userSettings->isDarkMode()) {
                $userSettings->setDarkMode($data['dark_mode']);
                $em->persist($userSettings);
                $em->flush();
            }
            // TODO : add check and return what has been changed
            return new JsonResponse(['message' => 'User settings updated'], Response::HTTP_OK);
        }
        return new JsonResponse(['message' => 'No user settings to change'], Response::HTTP_NOT_MODIFIED); // TODO : Is this right?
    }
}
