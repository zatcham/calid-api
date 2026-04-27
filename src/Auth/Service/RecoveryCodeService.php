<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\Auth\Entity\UserRecoveryCode;
use App\Auth\Repository\UserRecoveryCodeRepository;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class RecoveryCodeService
{
    private const CODE_COUNT = 10;
    private const CODE_LENGTH = 16;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRecoveryCodeRepository $recoveryCodeRepository,
    ) {}

    /**
     * Generate new recovery codes for a user, replacing any existing ones.
     * @return string[] The plain text codes (only shown once)
     */
    public function generateCodes(User $user): array
    {
        // Delete existing codes
        $this->recoveryCodeRepository->deleteAllByUser($user);

        $plainCodes = [];

        for ($i = 0; $i < self::CODE_COUNT; $i++) {
            $code = $this->generateCode();
            $plainCodes[] = $code;

            $recoveryCode = new UserRecoveryCode();
            $recoveryCode->setUser($user);
            $recoveryCode->setCodeHash($this->hashCode($code));

            $this->entityManager->persist($recoveryCode);
        }

        $this->entityManager->flush();

        return $plainCodes;
    }

    /**
     * Verify and consume a recovery code.
     */
    public function verifyCode(User $user, string $code): bool
    {
        $codes = $this->recoveryCodeRepository->findUnusedByUser($user);
        $normalizedCode = $this->normalizeCode($code);

        foreach ($codes as $recoveryCode) {
            if (hash_equals($recoveryCode->getCodeHash(), $this->hashCode($normalizedCode))) {
                $recoveryCode->setUsed(true);
                $this->entityManager->flush();
                return true;
            }
        }

        return false;
    }

    /**
     * Get count of remaining unused recovery codes.
     */
    public function getRemainingCount(User $user): int
    {
        return $this->recoveryCodeRepository->countUnusedByUser($user);
    }

    /**
     * Check if user has any recovery codes.
     */
    public function hasRecoveryCodes(User $user): bool
    {
        return $this->getRemainingCount($user) > 0;
    }

    private function generateCode(): string
    {
        $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // Removed ambiguous chars
        $code = '';
        
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= $characters[random_int(0, strlen($characters) - 1)];
        }

        // Format as XXXX-XXXX-XXXX-XXXX for readability
        return implode('-', str_split($code, 4));
    }

    private function normalizeCode(string $code): string
    {
        // Remove dashes and convert to uppercase
        return strtoupper(str_replace(['-', ' '], '', $code));
    }

    private function hashCode(string $code): string
    {
        $normalized = $this->normalizeCode($code);
        return hash('sha256', $normalized);
    }
}
