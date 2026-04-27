<?php

declare(strict_types=1);

namespace App\Mqtt\Command;

use App\Mqtt\Service\MqttSensorService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:mqtt:listen',
    description: 'Connects to the MQTT broker and listens for sensor data.',
)]
class MqttListenCommand extends Command
{
    public function __construct(
        private readonly MqttSensorService $mqttSensorService,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('MQTT Sensor Data Listener');

        // Gracefully handle process termination signals (e.g., from systemd or Ctrl+C)
        $signalHandler = function (int $signal) use ($io) {
            $io->warning("Caught signal {$signal}, shutting down gracefully...");
            $this->mqttSensorService->disconnect();
            exit;
        };
        pcntl_signal(SIGINT, $signalHandler);
        pcntl_signal(SIGTERM, $signalHandler);

        try {
            $this->mqttSensorService->connect();
            $io->success('Successfully connected to MQTT broker. Listening for messages...');
            $this->mqttSensorService->subscribe();
        } catch (\Exception $e) {
            $this->logger->critical('MQTT listener failed: ' . $e->getMessage());
            $io->error('Failed to start MQTT listener. Check the logs for details.');
            return Command::FAILURE;
        }


        return Command::SUCCESS;
    }
}