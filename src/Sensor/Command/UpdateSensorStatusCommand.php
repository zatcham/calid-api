<?php

declare(strict_types=1);

namespace App\Sensor\Command;

use App\Sensor\Repository\SensorRepository;
use App\Sensor\Service\SensorStatusService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:update-sensor-status', description: 'Update sensor status in the database based on InfluxDB data')]
class UpdateSensorStatusCommand extends Command
{
    private SensorRepository $sensorRepository;
    private SensorStatusService $sensorStatusService;

    public function __construct(SensorRepository $sensorRepository, SensorStatusService $sensorStatusService)
    {
        parent::__construct();

        $this->sensorRepository = $sensorRepository;
        $this->sensorStatusService = $sensorStatusService;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $sensors = $this->sensorRepository->findAll();

        foreach ($sensors as $sensor) {
            $this->sensorStatusService->updateSensorStatus($sensor);
        }

        $output->writeln('Sensor statuses updated.');

        return Command::SUCCESS;
    }
}
