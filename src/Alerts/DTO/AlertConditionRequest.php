<?php

namespace App\Alerts\DTO;

use Symfony\Component\Serializer\Annotation\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

class AlertConditionRequest
{
    #[Assert\NotBlank(message: 'Condition is required')]
    #[Assert\Choice(choices: ['greater_than', 'less_than', 'equal_to', 'between', 'dsl'], message: 'Invalid condition type')]
    public string $condition;

    #[Assert\NotBlank(message: 'Threshold is required')]
    #[Assert\Type(type: 'numeric', message: 'Threshold must be a number')]
    public float $threshold = 0.0;

    #[SerializedName('dsl_expression')]
    #[Assert\Type('string')]
    public ?string $dslExpression = null;

    #[Assert\Type(type: 'boolean')]
    public bool $enabled = false;

    #[SerializedName('data_type')]
    #[Assert\Choice(choices: ['temperature', 'humidity', 'pressure'], message: 'Invalid data type')]
    public ?string $dataType = null;

    #[Assert\NotBlank(message: 'At least one sensor is required')]
    #[Assert\All([
        new Assert\Type(type: 'integer', message: 'Sensor ID must be an integer'),
        new Assert\Positive(message: 'Sensor ID must be positive')
    ])]
    public array $sensors = [];

    // Add getter and setter for threshold to handle type conversion
    public function getThreshold(): float
    {
        return $this->threshold;
    }

    public function __construct(
        string $condition,
        float $threshold,
        bool $enabled = false,
        ?string $dataType = null,
        array $sensors = []
    ) {
        $this->condition = $condition;
        $this->threshold = $threshold;
        $this->enabled = $enabled;
        $this->dataType = $dataType;
        $this->sensors = $sensors;
    }
}
