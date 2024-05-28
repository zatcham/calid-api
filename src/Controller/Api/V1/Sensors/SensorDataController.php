<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Sensors;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SensorDataController extends AbstractController
{
    #[Route('/sensor-data')]
    public function index(): Response
    {
        return $this->render('sensor_data/index.html.twig');
    }
}
