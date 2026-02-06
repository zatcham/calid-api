<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Shared\Entity\FeatureFlag;
use App\Shared\Repository\FeatureFlagRepository;
use App\Shared\Response\ApiResponseTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/admin/feature-flags/{key}', methods: ['POST'])]
#[IsGranted('ROLE_ADMIN')]
class FeatureFlagToggleController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FeatureFlagRepository $repository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(string $key): JsonResponse
    {
        $flag = $this->repository->findByKey($key);
        if (!$flag) {
            $flag = (new FeatureFlag())->setKey($key);
            $this->em->persist($flag);
        }

        $flag->setEnabled(!$flag->isEnabled());
        $this->em->flush();

        return $this->successResponse([
            'key' => $flag->getKey(),
            'enabled' => $flag->isEnabled(),
            'rollout' => $flag->getRollout(),
        ]);
    }
}
