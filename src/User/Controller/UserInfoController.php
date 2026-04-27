<?php

declare(strict_types=1);

namespace App\User\Controller;

use App\User\Entity\UserAddress;
use App\User\Dto\UserAddressDto;
use App\User\Dto\UserInfoDto;
use App\Shared\Response\ApiResponseTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use OpenApi\Attributes as OA;

/**
 * API Controller handling user related requests from frontend.
 * All endpoints require authentication.
 */
#[Route('/api/v1/users/me', name: 'api.v1.users.me.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'User - Info', description: 'Endpoints for retrieving user info')]
class UserInfoController extends AbstractController
{
    use ApiResponseTrait;

    /**
     * Get user's info
     * @return Response
     */
    #[Route('', name: 'info', methods: ['GET'])]
    #[OA\Get(description: 'Get user info', summary: 'Get user info')]
    public function getUserInfo(): Response
    {
        $user = $this->getUser();

        if (!$user) {
            return $this->unauthorizedResponse('Not authorized');
        }

        $userArray = array();
        $userArray['full_name'] = ($user->getFirstName() . ' ' . $user->getLastName());
        $userArray['first_name'] = $user->getFirstName();
        $userArray['last_name'] = $user->getLastName();
        $userArray['roles'] = $user->getRoles();
        $userArray['email'] = $user->getEmail();
        $userArray['plan'] = $user->getPlan();
        
        return $this->successResponse($userArray);
    }

    /**
     * Get user's address
     * @param Request $request
     * @return JsonResponse
     */
    #[Route('/address', name: 'address', methods: ['GET'])]
    #[OA\Get(description: 'Get user address', summary: 'Get user address')]
    public function getAddress(Request $request): JsonResponse {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse('Not authorized');
        }
        if (!$user->getAddress()) {
            return $this->notFoundResponse('No address found');
        }

        $userAddressArray = array();
        $userAddressArray['address_line'] = $user->getAddress()->getAddressLine();
        $userAddressArray['address_line_2'] = $user->getAddress()->getAddressLine2();
        $userAddressArray['city'] = $user->getAddress()->getCity();
        $userAddressArray['country'] = $user->getAddress()->getCountry();
        $userAddressArray['county'] = $user->getAddress()->getCounty();
        $userAddressArray['post_code'] = $user->getAddress()->getPostCode();

        return $this->successResponse($userAddressArray);
    }

    /**
     * Set user's address
     * @param UserAddressDto $addressDto
     * @param EntityManagerInterface $em
     * @return Response
     */
    #[Route('/address', name: 'address.set', methods: ['POST'])]
    #[OA\Post(description: 'Set user address', summary: 'Set user address')]
    public function setAddress(#[MapRequestPayload] UserAddressDto $addressDto, EntityManagerInterface $em): Response {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse('Not authorized');
        }

        // Check if user already has an address, otherwise make them one
        $address = $user->getAddress();
        if (!$address) {
            $address = new UserAddress();
            $user->setAddress($address);
        }

        $address->setAddressLine($addressDto->address_line);
        $address->setAddressLine2($addressDto->address_line_2);
        $address->setCity($addressDto->city);
        $address->setCountry($addressDto->country);
        $address->setCounty($addressDto->county);
        $address->setPostCode($addressDto->post_code);
        
        if ($addressDto->company_name) {
            $address->setCompanyName($addressDto->company_name);
        }
        if ($addressDto->vat_number) {
            $address->setVatNumber($addressDto->vat_number);
        }

        $em->persist($user);
        $em->flush();
        return $this->successResponse(['message' => 'Address set']);
    }

    /**
     * Set user's info
     * @param UserInfoDto $userInfoDto
     * @param EntityManagerInterface $em
     * @return JsonResponse
     */
    #[Route('', name: 'info.set', methods: ['POST'])]
    #[OA\Post(description: 'Set user info', summary: 'Set user info')]
    public function setUserInfo(#[MapRequestPayload] UserInfoDto $userInfoDto, EntityManagerInterface $em) : JsonResponse {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse('Not authorized');
        }
        
        if ($userInfoDto->first_name) {
            $user->setFirstName($userInfoDto->first_name);
        }
        if ($userInfoDto->last_name) {
            $user->setLastName($userInfoDto->last_name);
        }
        if ($userInfoDto->email) {
            $user->setEmail($userInfoDto->email);
        }
        
        $em->persist($user);
        $em->flush();
        return $this->successResponse(['message' => 'User info updated']);
    }

    /**
     * Request account deletion
     * Schedules the account for deletion after password verification
     */
    #[Route('/delete', name: 'delete', methods: ['POST'])]
    #[OA\Post(description: 'Request account deletion', summary: 'Schedule account for deletion')]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['password'],
            properties: [
                new OA\Property(property: 'password', type: 'string'),
                new OA\Property(property: 'reason', type: 'string'),
                new OA\Property(property: 'confirmation', type: 'string'),
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Account scheduled for deletion')]
    #[OA\Response(response: 422, description: 'Invalid password or confirmation')]
    public function deleteAccount(
        Request $request,
        EntityManagerInterface $em,
        \Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface $passwordHasher
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse('Not authorized');
        }

        $data = json_decode($request->getContent(), true);
        $password = $data['password'] ?? '';
        $confirmation = $data['confirmation'] ?? '';

        if ($confirmation !== 'DELETE MY ACCOUNT') {
            return $this->validationErrorResponse('Invalid confirmation text');
        }

        if (!$passwordHasher->isPasswordValid($user, $password)) {
            return $this->validationErrorResponse('Invalid password');
        }

        // Schedule deletion (set flag, actual deletion handled by scheduled job)
        $user->setDeletedAt(new \DateTimeImmutable('+30 days'));
        $em->persist($user);
        $em->flush();

        return $this->successResponse([
            'message' => 'Account scheduled for deletion in 30 days',
            'deletion_date' => $user->getDeletedAt()?->format('c'),
        ]);
    }

    /**
     * Export user data (GDPR compliance)
     * Returns all user data in JSON format
     */
    #[Route('/export', name: 'export', methods: ['POST'])]
    #[OA\Post(description: 'Export user data', summary: 'Export all user data (GDPR)')]
    #[OA\Response(response: 200, description: 'User data export')]
    public function exportData(EntityManagerInterface $em): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->unauthorizedResponse('Not authorized');
        }

        // Collect all user data
        $exportData = [
            'profile' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'first_name' => $user->getFirstName(),
                'last_name' => $user->getLastName(),
                'plan' => $user->getPlan(),
                'verified' => $user->isVerified(),
            ],
            'address' => null,
            'settings' => null,
            'sensors' => [],
            'devices' => [],
            'alert_conditions' => [],
            'exported_at' => (new \DateTimeImmutable())->format('c'),
        ];

        // Address
        if ($user->getAddress()) {
            $address = $user->getAddress();
            $exportData['address'] = [
                'address_line' => $address->getAddressLine(),
                'address_line_2' => $address->getAddressLine2(),
                'city' => $address->getCity(),
                'county' => $address->getCounty(),
                'country' => $address->getCountry(),
                'post_code' => $address->getPostCode(),
            ];
        }

        // Settings
        if ($user->getUserSettings()) {
            $settings = $user->getUserSettings();
            $exportData['settings'] = [
                'units' => $settings->getUnits(),
                'dark_mode' => $settings->isDarkMode(),
                'notify_by_email' => $settings->isNotifyAlertsByEmail(),
                'notify_by_sms' => $settings->isNotifyBySms(),
                'notify_by_push' => $settings->isNotifyAlertsByPush(),
            ];
        }

        // Sensors
        foreach ($user->getSensors() as $sensor) {
            $exportData['sensors'][] = [
                'unique_id' => $sensor->getUniqueId(),
                'name' => $sensor->getName(),
                'location' => $sensor->getLocation(),
                'status' => $sensor->getStatus(),
            ];
        }

        // Devices - fetch from repository since no inverse relation
        $devices = $em->getRepository(\App\Device\Entity\Device::class)->findBy(['user' => $user]);
        foreach ($devices as $device) {
            $exportData['devices'][] = [
                'id' => $device->getId(),
                'name' => $device->getName(),
                'type' => $device->getDeviceType()?->value,
                'status' => $device->getStatus(),
            ];
        }

        // Alert conditions
        foreach ($user->getAlertConditions() as $condition) {
            $exportData['alert_conditions'][] = [
                'id' => $condition->getId(),
                'name' => $condition->getName(),
                'condition' => $condition->getCondition(),
                'threshold' => $condition->getThreshold(),
                'enabled' => $condition->isEnabled(),
            ];
        }

        return new JsonResponse($exportData);
    }
}
