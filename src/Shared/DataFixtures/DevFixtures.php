<?php

namespace App\Shared\DataFixtures;

use App\User\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class DevFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {}

    public static function getGroups(): array
    {
        return ['dev'];
    }

    public function load(ObjectManager $manager): void
    {
        // Create test users
        $users = [
            [
                'email' => 'admin@example.com',
                'password' => 'password123',
                'firstName' => 'Admin',
                'lastName' => 'User',
                'roles' => ['ROLE_ADMIN'],
                'verified' => true,
            ],
            [
                'email' => 'user@example.com',
                'password' => 'password123',
                'firstName' => 'Test',
                'lastName' => 'User',
                'roles' => ['ROLE_USER'],
                'verified' => true,
            ],
            [
                'email' => '2fa@example.com',
                'password' => 'password123',
                'firstName' => '2FA',
                'lastName' => 'User',
                'roles' => ['ROLE_USER'],
                'verified' => true,
                'twoFactorEnabled' => true,
            ],
        ];

        foreach ($users as $userData) {
            $user = new User();
            $user->setEmail($userData['email']);
            $user->setPassword($this->passwordHasher->hashPassword($user, $userData['password']));
            $user->setFirstName($userData['firstName']);
            $user->setLastName($userData['lastName']);
            $user->setRoles($userData['roles']);
            $user->setVerified($userData['verified']);
            
            if (isset($userData['twoFactorEnabled'])) {
                $user->setTwoFactorEnabled($userData['twoFactorEnabled']);
            }

            $manager->persist($user);
            $this->addReference('user-' . $userData['email'], $user);
        }

        $manager->flush();
    }
}
