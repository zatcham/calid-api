<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\UserSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

/**
 * API Controller to handle User Settings.
 * All endpoints require authentication.
 */
#[Route('/api/v1/user/settings', name: 'api.v1.user.settings.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'User - Settings', description: 'Endpoints for managing user settings')]
class UserSettingsController extends AbstractController
{
    use ApiResponseTrait;
    /**
     * Get user's settings
     * @return Response
     */
    #[Route('', name: 'get', methods: ['GET'])]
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
            'units' => $userSettings->getUnits() ?? 'metric',
            'notify_by_email' => $userSettings->isNotifyAlertsByEmail() ?? false,
            'notify_by_sms' => $userSettings->isNotifyBySms() ?? false,
            'notify_by_push' => $userSettings->isNotifyAlertsByPush() ?? false,
            'get_started_shown' => $userSettings->isGetStartedShown() ?? false,
        ];
        return $this->successResponse($data);
    }

    /**
     * Update user's settings
     * @param Request $request
     * @param EntityManagerInterface $em
     * @return Response
     * @throws \JsonException
     */
    #[Route('', name: 'update', methods: ['POST'])]
    #[OA\Response(response: 200, description: 'User settings updated')]
    public function setUserSettings(Request $request, EntityManagerInterface $em) : Response {
        $user = $this->getUser();
        $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        if (!$user || !$data) {
            return $this->errorResponse(ApiErrorCode::BAD_REQUEST, 'Invalid request data');
        }
        $userSettings = $user->getUserSettings();

        if (!$userSettings) { // If user has never changed settings before, create them
            $userSettings = new UserSettings();
            $userSettings->setUser($user);
        }

        $settingsMap = [
            'dark_mode' => ['setter' => 'setDarkMode', 'getter' => 'isDarkMode', 'type' => 'bool'],
            'units' => ['setter' => 'setUnits', 'getter' => 'getUnits', 'type' => 'string', 'values' => ['metric', 'imperial']],
            'notify_by_email' => ['setter' => 'setNotifyAlertsByEmail', 'getter' => 'isNotifyAlertsByEmail', 'type' => 'bool'],
            'notify_by_sms' => ['setter' => 'setNotifyBySms', 'getter' => 'isNotifyBySms', 'type' => 'bool'],
            'notify_by_push' => ['setter' => 'setNotifyAlertsByPush', 'getter' => 'isNotifyAlertsByPush', 'type' => 'bool'],
            'get_started_shown' => ['setter' => 'setGetStartedShown', 'getter' => 'isGetStartedShown', 'type' => 'bool'],
        ];

        $changesMade = false;
        foreach ($settingsMap as $key => $setting) {
            if (isset($data[$key])) {
                $newValue = $data[$key];
                $getterMethod = $setting['getter'];
                $setterMethod = $setting['setter'];

                if ($setting['type'] === 'bool' && is_bool($newValue) && $newValue !== $userSettings->$getterMethod()) {
                    $userSettings->$setterMethod($newValue);
                    $changesMade = true;
                } elseif ($setting['type'] === 'string' && in_array($newValue, $setting['values'], true) && $newValue !== $userSettings->$getterMethod()) {
                    $userSettings->$setterMethod($newValue);
                    $changesMade = true;
                }
            }
        }

        if ($changesMade) {
            $em->persist($userSettings);
            $em->flush();
            return $this->successResponse(['message' => 'User settings updated']);
        }

        return $this->successResponse(['message' => 'No changes made to user settings'], Response::HTTP_NOT_MODIFIED);
    }

}
