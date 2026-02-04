<?php

namespace App\Auth\Service;

use App\Auth\Entity\UserPasskey;
use App\Auth\Repository\UserPasskeyRepository;
use App\User\Entity\User;
use App\User\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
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

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasskeyRepository $passkeyRepository,
        private readonly UserRepository $userRepository,
        private readonly RequestStack $requestStack,
        private readonly string $rpId,
    ) {}

    /**
     * Generate registration options for a new passkey.
     */
    public function generateRegistrationOptions(User $user): PublicKeyCredentialCreationOptions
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

        // Store in session for verification
        $this->getSession()->set('webauthn_registration_options', serialize($options));

        return $options;
    }

    /**
     * Verify and save a new passkey registration.
     */
    public function verifyRegistration(User $user, string $credentialJson, string $name = 'My Passkey'): UserPasskey
    {
        $serializer = $this->createSerializer();
        
        /** @var PublicKeyCredential $credential */
        $credential = $serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');
        
        $response = $credential->response;
        if (!$response instanceof AuthenticatorAttestationResponse) {
            throw new \RuntimeException('Invalid response type');
        }

        $optionsSerialized = $this->getSession()->get('webauthn_registration_options');
        if (!$optionsSerialized) {
            throw new \RuntimeException('Registration session expired');
        }

        /** @var PublicKeyCredentialCreationOptions $options */
        $options = unserialize($optionsSerialized);
        $this->getSession()->remove('webauthn_registration_options');

        // Validate the response
        $ceremonyStepManagerFactory = new CeremonyStepManagerFactory();
        $ceremonyStepManager = $ceremonyStepManagerFactory->creationCeremony();
        
        $validator = new AuthenticatorAttestationResponseValidator($ceremonyStepManager);
        
        $publicKeyCredentialSource = $validator->check(
            $response,
            $options,
            $this->requestStack->getCurrentRequest()->getHost(),
        );

        // Save the passkey
        $passkey = new UserPasskey();
        $passkey->setUser($user);
        $passkey->setCredentialId(base64_encode($publicKeyCredentialSource->publicKeyCredentialId));
        $passkey->setPublicKeyCredentialSource(serialize($publicKeyCredentialSource));
        $passkey->setName($name);
        $passkey->setSignCount($publicKeyCredentialSource->counter);
        $passkey->setAaguid($publicKeyCredentialSource->aaguid->toHex());

        $this->entityManager->persist($passkey);
        $this->entityManager->flush();

        return $passkey;
    }

    /**
     * Generate authentication options for passkey login.
     */
    public function generateAuthenticationOptions(?string $email = null): PublicKeyCredentialRequestOptions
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

        // Store in session for verification
        $this->getSession()->set('webauthn_authentication_options', serialize($options));

        return $options;
    }

    /**
     * Verify passkey authentication and return the user.
     */
    public function verifyAuthentication(string $credentialJson): User
    {
        $serializer = $this->createSerializer();
        
        /** @var PublicKeyCredential $credential */
        $credential = $serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');
        
        $response = $credential->response;
        if (!$response instanceof AuthenticatorAssertionResponse) {
            throw new \RuntimeException('Invalid response type');
        }

        $optionsSerialized = $this->getSession()->get('webauthn_authentication_options');
        if (!$optionsSerialized) {
            throw new \RuntimeException('Authentication session expired');
        }

        /** @var PublicKeyCredentialRequestOptions $options */
        $options = unserialize($optionsSerialized);
        $this->getSession()->remove('webauthn_authentication_options');

        // Find the passkey
        $credentialId = base64_encode($credential->rawId);
        $passkey = $this->passkeyRepository->findByCredentialId($credentialId);
        
        if (!$passkey) {
            throw new \RuntimeException('Unknown credential');
        }

        /** @var PublicKeyCredentialSource $publicKeyCredentialSource */
        $publicKeyCredentialSource = unserialize($passkey->getPublicKeyCredentialSource());

        // Validate the response
        $ceremonyStepManagerFactory = new CeremonyStepManagerFactory();
        $ceremonyStepManager = $ceremonyStepManagerFactory->requestCeremony();
        
        $validator = new AuthenticatorAssertionResponseValidator($ceremonyStepManager);
        
        $publicKeyCredentialSource = $validator->check(
            $publicKeyCredentialSource,
            $response,
            $options,
            $this->requestStack->getCurrentRequest()->getHost(),
            $response->userHandle,
        );

        // Update passkey metadata
        $passkey->setSignCount($publicKeyCredentialSource->counter);
        $passkey->setLastUsedAt(new \DateTimeImmutable());
        $passkey->setPublicKeyCredentialSource(serialize($publicKeyCredentialSource));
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

    private function getSession(): \Symfony\Component\HttpFoundation\Session\SessionInterface
    {
        return $this->requestStack->getSession();
    }

    private function createSerializer(): \Symfony\Component\Serializer\SerializerInterface
    {
        $attestationStatementSupportManager = new AttestationStatementSupportManager();
        $attestationStatementSupportManager->add(new NoneAttestationStatementSupport());
        
        $factory = new WebauthnSerializerFactory($attestationStatementSupportManager);
        return $factory->create();
    }
}
