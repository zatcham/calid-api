<?php

namespace App\Controller\Api\V1;

use App\Entity\UserSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\HttpFoundation\Request;
use App\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\HttpFoundation\Response;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;


//use Symfony\Component\Ratelimiter

class SignUpController extends AbstractController
{
    private EntityManagerInterface $entityManager;
    private UserPasswordHasherInterface $passwordHasher;
    private ValidatorInterface $validator;

    public function __construct(EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher, ValidatorInterface $validator)
    {
        $this->entityManager = $entityManager;
        $this->passwordHasher = $passwordHasher;
        $this->validator = $validator;
    }

    #[Route('/api/signup', name: 'api.signup', methods: ['POST'])]
    public function signUp(Request $request, MailerInterface $mailer, VerifyEmailHelperInterface $emailHelper): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $constraints = new Assert\Collection([
            'email' => [new Assert\Email(['message' => 'Please enter a valid email address.']), new Assert\NotBlank()],
            'first_name' => [new Assert\NotBlank(['message' => 'Please enter a valid first name.']), new Assert\Length(['min' => 2])],
            'last_name' => [new Assert\NotBlank(['message' => 'Please enter a valid last name.']), new Assert\Length(['min' => 2])],
            'password' => [new Assert\NotBlank(),  new Assert\Length(['min' => 8, 'minMessage' => 'Password must be at least 8 characters long.']),
                new Assert\Regex([
                    'pattern' => '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/',
                    'message' => 'Password must be at least 8 characters long and contain at least 1 number, 1 uppercase letter, 1 lowercase letter, and 1 special character.',
                ]),
            ],
        ]);

        $errors = $this->validator->validate($data, $constraints);
        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return new JsonResponse([
                'message' => 'Validation failed',
                'errors' => $errorMessages,
            ], Response::HTTP_BAD_REQUEST);
        }

        $user = new User();
        $user->setEmail($data['email']);
        $user->setFirstName($data['first_name']);
        $user->setLastName($data['last_name']);
        $user->setPlan('basic');
        $user->setPassword($this->passwordHasher->hashPassword($user, $data['password']));
        $user->setRoles(['ROLE_USER']);
        $user->setUserSettings((new UserSettings())->setGetStartedShown(true)->setUnits('metric')->setDarkMode(false)->setNotifyAlertsByEmail(true)->setNotifyBySms(false)->setNotifyAlertsByPush(false));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Send verification email
        $signatureComponents = $emailHelper->generateSignature(
            '',
            $user->getId(),
            $user->getEmail(),
            ['id' => $user->getId()]
        );

        $email = (new TemplatedEmail())
            ->from('calid@zmit.uk')
            ->to($user->getEmail())
            ->subject('Please Verify Your Email Address')
            ->htmlTemplate('emails/verify_email.html.twig')
            ->context([
                'signedUrl' => $signatureComponents->getSignedUrl(),
                'expiresAt' => $signatureComponents->getExpiresAt(),
            ]);

        $mailer->send($email);
        // TODO : If reputation is low, send email to admin to review user

        return new JsonResponse(['message' => 'User created. Please check your email to verify your account.'], Response::HTTP_CREATED);
    }

    public function verifyUser(Request $request) : JsonResponse
    {
        $userId = $request->get('id');
        $user = $this->entityManager->getRepository(User::class)->find($userId);

        if (!$user) {
            return new JsonResponse(['message' => 'User not found'], Response::HTTP_NOT_FOUND);
        }

        $user->setVerified(true);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        // TODO : Make a static page for this to be forwarded to
        return new JsonResponse(['message' => 'User verified'], Response::HTTP_OK);
    }
}
