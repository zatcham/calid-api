<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use App\User\Entity\UserSettings;
use App\User\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin controller for managing users.
 * All endpoints require ROLE_ADMIN.
 */
#[Route('/api/v1/admin/users', name: 'api.admin.users.')]
#[IsGranted('ROLE_ADMIN')]
#[OA\Tag(name: 'Admin - Users', description: 'Admin endpoints for managing users')]
class AdminUserController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(summary: 'List all users')]
    #[OA\Response(response: 200, description: 'List of users')]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 50)));
        $search = $request->query->get('search', '');

        $queryBuilder = $this->userRepository->createQueryBuilder('u')
            ->orderBy('u.id', 'DESC');

        if ($search) {
            $queryBuilder
                ->where('u.email LIKE :search OR u.firstName LIKE :search OR u.lastName LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        $total = (clone $queryBuilder)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();

        $users = $queryBuilder
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $usersData = array_map(fn(User $user) => $this->serializeUser($user), $users);

        return $this->successResponse([
            'users' => $usersData,
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => (int) $total,
                'pages' => (int) ceil($total / $limit),
            ],
        ]);
    }

    #[Route('/{id}', name: 'get', methods: ['GET'])]
    #[OA\Get(summary: 'Get user details')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'User details')]
    #[OA\Response(response: 404, description: 'User not found')]
    public function get(int $id): JsonResponse
    {
        $user = $this->userRepository->find($id);

        if (!$user) {
            return $this->notFoundResponse('User not found');
        }

        return $this->successResponse($this->serializeUser($user, detailed: true));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Post(summary: 'Create a new user')]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['email', 'password', 'first_name', 'last_name'],
            properties: [
                new OA\Property(property: 'email', type: 'string'),
                new OA\Property(property: 'password', type: 'string'),
                new OA\Property(property: 'first_name', type: 'string'),
                new OA\Property(property: 'last_name', type: 'string'),
                new OA\Property(property: 'roles', type: 'array', items: new OA\Items(type: 'string')),
                new OA\Property(property: 'plan', type: 'string'),
                new OA\Property(property: 'verified', type: 'boolean'),
            ]
        )
    )]
    #[OA\Response(response: 201, description: 'User created')]
    #[OA\Response(response: 422, description: 'Validation error')]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Validate required fields
        if (empty($data['email']) || empty($data['password']) || empty($data['first_name']) || empty($data['last_name'])) {
            return $this->validationErrorResponse('Missing required fields: email, password, first_name, last_name');
        }

        // Check if email exists
        if ($this->userRepository->findOneBy(['email' => $data['email']])) {
            return $this->errorResponse(ApiErrorCode::CONFLICT, 'A user with this email already exists');
        }

        $user = new User();
        $user->setEmail($data['email']);
        $user->setPassword($this->passwordHasher->hashPassword($user, $data['password']));
        $user->setFirstName($data['first_name']);
        $user->setLastName($data['last_name']);
        $user->setRoles($data['roles'] ?? ['ROLE_USER']);
        $user->setPlan($data['plan'] ?? 'basic');
        $user->setVerified($data['verified'] ?? true);
        $user->setUserSettings(
            (new UserSettings())
                ->setUnits('metric')
                ->setDarkMode(false)
                ->setNotifyAlertsByEmail(true)
                ->setNotifyBySms(false)
                ->setNotifyAlertsByPush(false)
                ->setGetStartedShown(false)
        );

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $this->successResponse($this->serializeUser($user), 201);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    #[OA\Put(summary: 'Update a user')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'email', type: 'string'),
            new OA\Property(property: 'first_name', type: 'string'),
            new OA\Property(property: 'last_name', type: 'string'),
            new OA\Property(property: 'roles', type: 'array', items: new OA\Items(type: 'string')),
            new OA\Property(property: 'plan', type: 'string'),
            new OA\Property(property: 'verified', type: 'boolean'),
            new OA\Property(property: 'password', type: 'string', description: 'New password (optional)'),
        ])
    )]
    #[OA\Response(response: 200, description: 'User updated')]
    #[OA\Response(response: 404, description: 'User not found')]
    public function update(int $id, Request $request): JsonResponse
    {
        $user = $this->userRepository->find($id);

        if (!$user) {
            return $this->notFoundResponse('User not found');
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['email'])) {
            // Check if new email conflicts with another user
            $existing = $this->userRepository->findOneBy(['email' => $data['email']]);
            if ($existing && $existing->getId() !== $user->getId()) {
                return $this->errorResponse(ApiErrorCode::CONFLICT, 'Email already in use');
            }
            $user->setEmail($data['email']);
        }

        if (isset($data['first_name'])) {
            $user->setFirstName($data['first_name']);
        }

        if (isset($data['last_name'])) {
            $user->setLastName($data['last_name']);
        }

        if (isset($data['roles'])) {
            $user->setRoles($data['roles']);
        }

        if (isset($data['plan'])) {
            $user->setPlan($data['plan']);
        }

        if (isset($data['verified'])) {
            $user->setVerified((bool) $data['verified']);
        }

        if (!empty($data['password'])) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $data['password']));
        }

        $this->entityManager->flush();

        return $this->successResponse($this->serializeUser($user));
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[OA\Delete(summary: 'Delete a user')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'User deleted')]
    #[OA\Response(response: 404, description: 'User not found')]
    #[OA\Response(response: 403, description: 'Cannot delete yourself')]
    public function delete(int $id): JsonResponse
    {
        $user = $this->userRepository->find($id);

        if (!$user) {
            return $this->notFoundResponse('User not found');
        }

        // Prevent admin from deleting themselves
        $currentUser = $this->getUser();
        if ($currentUser && $currentUser->getId() === $user->getId()) {
            return $this->errorResponse(ApiErrorCode::FORBIDDEN, 'You cannot delete your own account from admin panel');
        }

        // Soft delete
        $user->delete($currentUser?->getUserIdentifier());
        $this->entityManager->flush();

        return $this->successResponse(['message' => 'User deleted successfully']);
    }

    private function serializeUser(User $user, bool $detailed = false): array
    {
        $data = [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'first_name' => $user->getFirstName(),
            'last_name' => $user->getLastName(),
            'full_name' => $user->getFirstName() . ' ' . $user->getLastName(),
            'roles' => $user->getRoles(),
            'plan' => $user->getPlan(),
            'verified' => $user->isVerified(),
            'two_factor_enabled' => $user->isTwoFactorEnabled(),
            'has_active_subscription' => $user->hasActiveSubscription(),
        ];

        if ($detailed) {
            $data['sensors_count'] = $user->getSensors()->count();
            $data['alert_conditions_count'] = $user->getAlertConditions()->count();
            $data['organisation'] = $user->getOrganisation()?->getName();

            if ($user->getUserSettings()) {
                $settings = $user->getUserSettings();
                $data['settings'] = [
                    'units' => $settings->getUnits(),
                    'dark_mode' => $settings->isDarkMode(),
                    'notify_by_email' => $settings->isNotifyAlertsByEmail(),
                    'notify_by_sms' => $settings->isNotifyBySms(),
                    'notify_by_push' => $settings->isNotifyAlertsByPush(),
                ];
            }
        }

        return $data;
    }
}
