<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\Auth\Entity\UserPasskey;
use App\Auth\Repository\UserPasskeyRepository;
use App\User\Entity\User;
use App\User\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Cache\CacheInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialSource;
use Webauthn\PublicKeyCredentialUserEntity;

class PasskeyService
{
    private const TIMEOUT = 60000; // 60 seconds
    private const RP_NAME = 'Calid';
    private const CACHE_TTL = 300; // 5 minutes

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasskeyRepository $passkeyRepository,
        private readonly UserRepository $userRepository,
        private readonly RequestStack $requestStack,
        private readonly CacheInterface $cache,
        private readonly string $rpId,
    ) {}

    /**
     * Generate registration options for a new passkey.
     * Returns options and a challenge token for stateless verification.
     * @return array{options: array, challengeToken: string}
     */
    public function generateRegistrationOptions(User $user): array
    {
        $rpEntity = new PublicKeyCredentialRpEntity(
            self::RP_NAME,
            $this->rpId,
        );

        $userEntity = new PublicKeyCredentialUserEntity(
            $user->getEmail(),
            (string)$user->getId(),
            $user->getFirstName() . ' ' . $user->getLastName(),
        );

        // Exclude existing credentials
        $existingCredentialIds = $this->passkeyRepository->findCredentialIdsByUser($user);
        $excludeCredentials = array_map(
            fn(string $id) => new PublicKeyCredentialDescriptor(base64_decode($id)),
            $existingCredentialIds
        );

        $options = new PublicKeyCredentialCreationOptions(
            rp: $rpEntity,
            user: $userEntity,
            challenge: random_bytes(32),
            pubKeyCredParams: [
                new PublicKeyCredentialParameters('public-key', -7),   // ES256
                new PublicKeyCredentialParameters('public-key', -257), // RS256
            ],
            timeout: self::TIMEOUT,
            excludeCredentials: $excludeCredentials,
            authenticatorSelection: new \Webauthn\AuthenticatorSelectionCriteria(
                residentKey: \Webauthn\AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED,
                userVerification: \Webauthn\AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
            ),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
        );

        // Store in cache with unique token for stateless verification
        $challengeToken = bin2hex(random_bytes(32));
        $cacheKey = 'webauthn_reg_' . $challengeToken;
        $serializer = $this->createSerializer();
        $this->cache->get($cacheKey, function() use ($options, $user, $serializer) {
            return [
                'options' => $serializer->serialize($options, 'json'),
                'user_id' => $user->getId(),
                'expires' => time() + self::CACHE_TTL,
            ];
        });

        // Serialize options to JSON-compatible array using WebAuthn serializer
        $serializer = $this->createSerializer();
        $optionsJson = $serializer->serialize($options, 'json');
        $optionsArray = json_decode($optionsJson, true);

        return [
            'options' => $optionsArray,
            'challengeToken' => $challengeToken,
        ];
    }

    /**
     * Verify and save a new passkey registration.
     */
    public function verifyRegistration(User $user, string $credentialJson, string $challengeToken, string $name = 'My Passkey'): UserPasskey
    {
        $serializer = $this->createSerializer();
        
        /** @var PublicKeyCredential $credential */
        $credential = $serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');
        
        $response = $credential->response;
        if (!$response instanceof AuthenticatorAttestationResponse) {
            throw new \RuntimeException('Invalid response type');
        }

        // Retrieve options from cache
        $cacheKey = 'webauthn_reg_' . $challengeToken;
        $cached = $this->cache->get($cacheKey, fn() => null);
        
        if (!$cached || !isset($cached['options'])) {
            throw new \RuntimeException('Registration session expired');
        }
        
        if ($cached['user_id'] !== $user->getId()) {
            throw new \RuntimeException('User mismatch');
        }

        /** @var PublicKeyCredentialCreationOptions $options */
        $options = $serializer->deserialize($cached['options'], PublicKeyCredentialCreationOptions::class, 'json');
        
        // Delete from cache
        $this->cache->delete($cacheKey);

        // Validate the response
        $ceremonyStepManagerFactory = new CeremonyStepManagerFactory();
        $ceremonyStepManager = $ceremonyStepManagerFactory->creationCeremony();
        
        $validator = new AuthenticatorAttestationResponseValidator($ceremonyStepManager);
        
        $publicKeyCredentialSource = $validator->check(
            $response,
            $options,
            $this->requestStack->getCurrentRequest()?->getHost(),
        );

        // Save the passkey
        $passkey = new UserPasskey();
        $passkey->setUser($user);
        $passkey->setCredentialId(base64_encode($publicKeyCredentialSource->publicKeyCredentialId));
        $passkey->setPublicKeyCredentialSource($serializer->serialize($publicKeyCredentialSource, 'json'));
        $passkey->setName($name);
        $passkey->setSignCount($publicKeyCredentialSource->counter);
        $passkey->setAaguid($publicKeyCredentialSource->aaguid->toHex());

        $this->entityManager->persist($passkey);
        $this->entityManager->flush();

        return $passkey;
    }

    /**
     * Generate authentication options for passkey login.
     * @return array{options: array, challengeToken: string}
     */
    public function generateAuthenticationOptions(?string $email = null): array
    {
        $allowCredentials = [];

        // If email provided, only allow that user's credentials
        if ($email) {
            $user = $this->userRepository->findOneBy(['email' => $email]);
            if ($user) {
                $credentialIds = $this->passkeyRepository->findCredentialIdsByUser($user);
                $allowCredentials = array_map(
                    fn(string $id) => new PublicKeyCredentialDescriptor(base64_decode($id)),
                    $credentialIds
                );
            }
        }

        $options = new PublicKeyCredentialRequestOptions(
            challenge: random_bytes(32),
            timeout: self::TIMEOUT,
            rpId: $this->rpId,
            allowCredentials: $allowCredentials,
            userVerification: \Webauthn\AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
        );

        // Store in cache with unique token for stateless verification
        $challengeToken = bin2hex(random_bytes(32));
        $cacheKey = 'webauthn_auth_' . $challengeToken;
        $serializer = $this->createSerializer();
        $this->cache->get($cacheKey, function() use ($options, $serializer) {
            return [
                'options' => $serializer->serialize($options, 'json'),
                'expires' => time() + self::CACHE_TTL,
            ];
        });

        // Serialize options to JSON-compatible array using WebAuthn serializer
        $serializer = $this->createSerializer();
        $optionsJson = $serializer->serialize($options, 'json');
        $optionsArray = json_decode($optionsJson, true);

        return [
            'options' => $optionsArray,
            'challengeToken' => $challengeToken,
        ];
    }

    /**
     * Verify passkey authentication and return the user.
     */
    public function verifyAuthentication(string $credentialJson, string $challengeToken): User
    {
        $serializer = $this->createSerializer();
        
        /** @var PublicKeyCredential $credential */
        $credential = $serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');
        
        $response = $credential->response;
        if (!$response instanceof AuthenticatorAssertionResponse) {
            throw new \RuntimeException('Invalid response type');
        }

        // Retrieve options from cache
        $cacheKey = 'webauthn_auth_' . $challengeToken;
        $cached = $this->cache->get($cacheKey, fn() => null);
        
        if (!$cached || !isset($cached['options'])) {
            throw new \RuntimeException('Authentication session expired');
        }

        /** @var PublicKeyCredentialRequestOptions $options */
        $options = $serializer->deserialize($cached['options'], PublicKeyCredentialRequestOptions::class, 'json');

        // Delete from cache
        $this->cache->delete($cacheKey);

        // Find the passkey
        $credentialId = base64_encode($credential->rawId);
        $passkey = $this->passkeyRepository->findByCredentialId($credentialId);

        if (!$passkey) {
            throw new \RuntimeException('Unknown credential');
        }

        /** @var PublicKeyCredentialSource $publicKeyCredentialSource */
        $publicKeyCredentialSource = $serializer->deserialize($passkey->getPublicKeyCredentialSource(), PublicKeyCredentialSource::class, 'json');

        // Validate the response
        $ceremonyStepManagerFactory = new CeremonyStepManagerFactory();
        $ceremonyStepManager = $ceremonyStepManagerFactory->requestCeremony();
        
        $validator = new AuthenticatorAssertionResponseValidator($ceremonyStepManager);
        
        $publicKeyCredentialSource = $validator->check(
            $publicKeyCredentialSource,
            $response,
            $options,
            $this->requestStack->getCurrentRequest()?->getHost(),
            $response->userHandle,
        );

        // Update passkey metadata
        $passkey->setSignCount($publicKeyCredentialSource->counter);
        $passkey->setLastUsedAt(new \DateTimeImmutable());
        $passkey->setPublicKeyCredentialSource($serializer->serialize($publicKeyCredentialSource, 'json'));
        $this->entityManager->flush();

        return $passkey->getUser();
    }

    /**
     * Delete a passkey.
     */
    public function deletePasskey(int $passkeyId, User $user): bool
    {
        $passkey = $this->passkeyRepository->find($passkeyId);

        if (!$passkey || $passkey->getUser()->getId() !== $user->getId()) {
            return false;
        }

        $this->entityManager->remove($passkey);
        $this->entityManager->flush();

        return true;
    }

    /**
     * Get all passkeys for a user.
     * @return UserPasskey[]
     */
    public function getPasskeys(User $user): array
    {
        return $this->passkeyRepository->findByUser($user);
    }

    /**
     * Check if user has any passkeys.
     */
    public function hasPasskeys(User $user): bool
    {
        return count($this->passkeyRepository->findByUser($user)) > 0;
    }

    private function createSerializer(): \Symfony\Component\Serializer\SerializerInterface
    {
        $attestationStatementSupportManager = new AttestationStatementSupportManager();
        $attestationStatementSupportManager->add(new NoneAttestationStatementSupport());
        
        $factory = new WebauthnSerializerFactory($attestationStatementSupportManager);
        return $factory->create();
    }
}
