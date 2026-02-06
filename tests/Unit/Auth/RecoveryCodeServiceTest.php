<?php

namespace App\Tests\Unit\Auth;

use App\Auth\Entity\UserRecoveryCode;
use App\Auth\Repository\UserRecoveryCodeRepository;
use App\Auth\Service\RecoveryCodeService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RecoveryCodeServiceTest extends TestCase
{
    private RecoveryCodeService $recoveryCodeService;
    private MockObject&EntityManagerInterface $entityManager;
    private MockObject&UserRecoveryCodeRepository $recoveryCodeRepository;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->recoveryCodeRepository = $this->createMock(UserRecoveryCodeRepository::class);

        $this->recoveryCodeService = new RecoveryCodeService(
            $this->entityManager,
            $this->recoveryCodeRepository,
        );
    }

    public function testGenerateCodesCreates10Codes(): void
    {
        $user = $this->createUser();

        $this->recoveryCodeRepository
            ->expects($this->once())
            ->method('deleteAllByUser')
            ->with($user);

        $this->entityManager
            ->expects($this->exactly(10))
            ->method('persist')
            ->with($this->isInstanceOf(UserRecoveryCode::class));

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $codes = $this->recoveryCodeService->generateCodes($user);

        $this->assertCount(10, $codes);
    }

    public function testGenerateCodesReturnsUniqueFormattedCodes(): void
    {
        $user = $this->createUser();

        $this->recoveryCodeRepository
            ->method('deleteAllByUser');

        $codes = $this->recoveryCodeService->generateCodes($user);

        // All codes should be unique
        $this->assertCount(10, array_unique($codes));

        // Each code should match format XXXX-XXXX-XXXX-XXXX
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $code);
        }
    }

    public function testGenerateCodesDeletesExistingCodes(): void
    {
        $user = $this->createUser();

        $this->recoveryCodeRepository
            ->expects($this->once())
            ->method('deleteAllByUser')
            ->with($user);

        $this->recoveryCodeService->generateCodes($user);
    }

    public function testVerifyCodeWithValidCode(): void
    {
        $user = $this->createUser();
        $plainCode = 'ABCD-EFGH-IJKL-MNOP';
        $normalizedCode = 'ABCDEFGHIJKLMNOP';
        $codeHash = hash('sha256', $normalizedCode);

        $recoveryCode = $this->createMock(UserRecoveryCode::class);
        $recoveryCode
            ->method('getCodeHash')
            ->willReturn($codeHash);
        $recoveryCode
            ->expects($this->once())
            ->method('setUsed')
            ->with(true);

        $this->recoveryCodeRepository
            ->expects($this->once())
            ->method('findUnusedByUser')
            ->with($user)
            ->willReturn([$recoveryCode]);

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $result = $this->recoveryCodeService->verifyCode($user, $plainCode);

        $this->assertTrue($result);
    }

    public function testVerifyCodeWithInvalidCode(): void
    {
        $user = $this->createUser();

        $recoveryCode = $this->createMock(UserRecoveryCode::class);
        $recoveryCode
            ->method('getCodeHash')
            ->willReturn(hash('sha256', 'DIFFERENT_CODE'));

        $this->recoveryCodeRepository
            ->expects($this->once())
            ->method('findUnusedByUser')
            ->with($user)
            ->willReturn([$recoveryCode]);

        $this->entityManager
            ->expects($this->never())
            ->method('flush');

        $result = $this->recoveryCodeService->verifyCode($user, 'ABCD-EFGH-IJKL-MNOP');

        $this->assertFalse($result);
    }

    public function testVerifyCodeWithNoUnusedCodes(): void
    {
        $user = $this->createUser();

        $this->recoveryCodeRepository
            ->expects($this->once())
            ->method('findUnusedByUser')
            ->with($user)
            ->willReturn([]);

        $result = $this->recoveryCodeService->verifyCode($user, 'ABCD-EFGH-IJKL-MNOP');

        $this->assertFalse($result);
    }

    public function testVerifyCodeNormalizesInput(): void
    {
        $user = $this->createUser();
        // Hash for normalized code 'ABCDEFGHIJKLMNOP'
        $codeHash = hash('sha256', 'ABCDEFGHIJKLMNOP');

        $recoveryCode = $this->createMock(UserRecoveryCode::class);
        $recoveryCode
            ->method('getCodeHash')
            ->willReturn($codeHash);
        $recoveryCode
            ->expects($this->once())
            ->method('setUsed')
            ->with(true);

        $this->recoveryCodeRepository
            ->method('findUnusedByUser')
            ->willReturn([$recoveryCode]);

        // Test with lowercase and spaces
        $result = $this->recoveryCodeService->verifyCode($user, 'abcd efgh ijkl mnop');
        $this->assertTrue($result);
    }

    public function testCodeCanOnlyBeUsedOnce(): void
    {
        $user = $this->createUser();
        $plainCode = 'TEST-CODE-1234-5678';
        $normalizedCode = 'TESTCODE12345678';
        $codeHash = hash('sha256', $normalizedCode);

        $recoveryCode = $this->createMock(UserRecoveryCode::class);
        $recoveryCode
            ->method('getCodeHash')
            ->willReturn($codeHash);
        $recoveryCode
            ->expects($this->once())
            ->method('setUsed')
            ->with(true);

        // First verification - code is available
        $this->recoveryCodeRepository
            ->expects($this->exactly(2))
            ->method('findUnusedByUser')
            ->with($user)
            ->willReturnOnConsecutiveCalls(
                [$recoveryCode],
                []  // Second call returns empty (code is now used)
            );

        // First use - should succeed
        $result1 = $this->recoveryCodeService->verifyCode($user, $plainCode);
        $this->assertTrue($result1);

        // Second use - should fail (code no longer in unused list)
        $result2 = $this->recoveryCodeService->verifyCode($user, $plainCode);
        $this->assertFalse($result2);
    }

    public function testGetRemainingCount(): void
    {
        $user = $this->createUser();

        $this->recoveryCodeRepository
            ->expects($this->once())
            ->method('countUnusedByUser')
            ->with($user)
            ->willReturn(7);

        $count = $this->recoveryCodeService->getRemainingCount($user);

        $this->assertEquals(7, $count);
    }

    public function testHasRecoveryCodesReturnsTrueWhenCodesExist(): void
    {
        $user = $this->createUser();

        $this->recoveryCodeRepository
            ->method('countUnusedByUser')
            ->with($user)
            ->willReturn(5);

        $this->assertTrue($this->recoveryCodeService->hasRecoveryCodes($user));
    }

    public function testHasRecoveryCodesReturnsFalseWhenNoCodes(): void
    {
        $user = $this->createUser();

        $this->recoveryCodeRepository
            ->method('countUnusedByUser')
            ->with($user)
            ->willReturn(0);

        $this->assertFalse($this->recoveryCodeService->hasRecoveryCodes($user));
    }

    public function testGeneratedCodesDoNotContainAmbiguousCharacters(): void
    {
        $user = $this->createUser();
        
        $this->recoveryCodeRepository->method('deleteAllByUser');

        $codes = $this->recoveryCodeService->generateCodes($user);

        // Ambiguous characters: 0, 1, O, I
        $ambiguousPattern = '/[01OI]/';
        
        foreach ($codes as $code) {
            $codeWithoutDashes = str_replace('-', '', $code);
            $this->assertDoesNotMatchRegularExpression(
                $ambiguousPattern, 
                $codeWithoutDashes,
                "Code $code contains ambiguous characters"
            );
        }
    }

    private function createUser(): User
    {
        $user = new User();
        $user->setEmail('test@example.com');
        $user->setPassword('hashed_password');
        $user->setLastName('Test');
        return $user;
    }
}
