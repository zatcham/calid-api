<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\User;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class UserSettingsController extends AbstractController
{
    #[Route('/user-settings')]
    public function index(): Response
    {
        return $this->render('user_settings/index.html.twig');
    }
}
