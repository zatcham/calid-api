<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\Auth\Entity\UserTotpSecret;
use App\Auth\Repository\UserTotpSecretRepository;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use OTPHP\TOTP;

class TotpService
{
    private const ISSUER = 'Calid';
    private const DIGITS = 6;
    private const PERIOD = 30;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserTotpSecretRepository $totpSecretRepository,
    ) {}

    public function generateSecret(User $user): UserTotpSecret
    {
        // Remove any existing unverified secret
        $existing = $this->totpSecretRepository->findByUser($user);
        if ($existing && !$existing->isVerified()) {
            $this->entityManager->remove($existing);
            $this->entityManager->flush();
        }

        // Don't allow if already has verified TOTP
        if ($existing && $existing->isVerified()) {
            throw new \RuntimeException('User already has TOTP enabled');
        }

        $totp = TOTP::generate();
        $totp->setLabel($user->getEmail());
        $totp->setIssuer(self::ISSUER);
        $totp->setDigits(self::DIGITS);
        $totp->setPeriod(self::PERIOD);

        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret($totp->getSecret());

        $this->entityManager->persist($totpSecret);
        $this->entityManager->flush();

        return $totpSecret;
    }

    public function getProvisioningUri(UserTotpSecret $totpSecret): string
    {
        $totp = $this->createTotpFromSecret($totpSecret);
        return $totp->getProvisioningUri();
    }

    public function generateQrCode(UserTotpSecret $totpSecret): string
    {
        $uri = $this->getProvisioningUri($totpSecret);

        $qrCode = new QrCode(
            data: $uri,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 10,
        );

        $writer = new PngWriter();
        $result = $writer->write($qrCode);

        return base64_encode($result->getString());
    }

    public function verifyCode(UserTotpSecret $totpSecret, string $code): bool
    {
        $totp = $this->createTotpFromSecret($totpSecret);
        // Allow 1 period window for clock drift
        return $totp->verify($code, null, 1);
    }

    public function confirmSetup(User $user, string $code): bool
    {
        $totpSecret = $this->totpSecretRepository->findByUser($user);
        
        if (!$totpSecret || $totpSecret->isVerified()) {
            return false;
        }

        if (!$this->verifyCode($totpSecret, $code)) {
            return false;
        }

        $totpSecret->setVerified(true);
        $user->setTwoFactorEnabled(true);
        $this->entityManager->flush();

        return true;
    }

    public function verifyUserCode(User $user, string $code): bool
    {
        $totpSecret = $this->totpSecretRepository->findVerifiedByUser($user);
        
        if (!$totpSecret) {
            return false;
        }

        return $this->verifyCode($totpSecret, $code);
    }

    public function disable(User $user): void
    {
        $totpSecret = $this->totpSecretRepository->findByUser($user);
        
        if ($totpSecret) {
            $this->entityManager->remove($totpSecret);
        }

        $user->setTwoFactorEnabled(false);
        $this->entityManager->flush();
    }

    public function isEnabled(User $user): bool
    {
        $totpSecret = $this->totpSecretRepository->findVerifiedByUser($user);
        return $totpSecret !== null;
    }

    private function createTotpFromSecret(UserTotpSecret $totpSecret): TOTP
    {
        $totp = TOTP::createFromSecret($totpSecret->getSecret());
        $totp->setLabel($totpSecret->getUser()->getEmail());
        $totp->setIssuer(self::ISSUER);
        $totp->setDigits(self::DIGITS);
        $totp->setPeriod(self::PERIOD);

        return $totp;
    }
}
