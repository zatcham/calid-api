<?php

declare(strict_types=1);

namespace App\Mqtt\Command;

use App\Mqtt\Service\MqttSensorService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:mqtt:consume',
    description: 'Consume MQTT sensor messages from the broker'
)]
class MqttConsumeCommand extends Command
{
    public function __construct(private readonly MqttSensorService $mqttSensorService)
    {
        parent::__construct();
    }

    public function execute(InputInterface $input, OutputInterface $output) : int
    {
        $output->writeln('Starting MQTT consumer...');
        try {
            $this->mqttSensorService->connect();
            $this->mqttSensorService->subscribe();
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $output->writeln('<error>Failed to consume MQTT messages: ' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

    }
}