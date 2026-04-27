<?php

declare(strict_types=1);

namespace App\Device\Enum;

/**
 * Supported sensor types that can be connected to device pins.
 */
enum SensorType: string
{
    // Temperature sensors
    case DHT11 = 'dht11';
    case DHT22 = 'dht22';
    case DS18B20 = 'ds18b20';
    case BME280 = 'bme280';
    case BMP280 = 'bmp280';
    case SHT31 = 'sht31';
    case LM35 = 'lm35';
    case TMP36 = 'tmp36';
    
    // Air quality
    case MQ2 = 'mq2';       // Smoke/Gas
    case MQ135 = 'mq135';   // Air quality
    case CCS811 = 'ccs811'; // CO2/VOC
    case SCD40 = 'scd40';   // CO2
    case PMS5003 = 'pms5003'; // Particulate matter
    
    // Light
    case BH1750 = 'bh1750'; // Light intensity
    case TSL2561 = 'tsl2561';
    case LDR = 'ldr';       // Light dependent resistor
    
    // Motion/Proximity
    case HC_SR04 = 'hc_sr04';   // Ultrasonic distance
    case PIR = 'pir';           // Motion
    case VL53L0X = 'vl53l0x';   // Laser distance
    
    // Soil/Water
    case SOIL_MOISTURE = 'soil_moisture';
    case WATER_LEVEL = 'water_level';
    case PH_SENSOR = 'ph_sensor';
    case TDS_METER = 'tds_meter';
    
    // Other
    case RELAY = 'relay';
    case CUSTOM = 'custom';

    public function getDisplayName(): string
    {
        return match($this) {
            self::DHT11 => 'DHT11 (Temp/Humidity)',
            self::DHT22 => 'DHT22 (Temp/Humidity)',
            self::DS18B20 => 'DS18B20 (Temperature)',
            self::BME280 => 'BME280 (Temp/Humidity/Pressure)',
            self::BMP280 => 'BMP280 (Temp/Pressure)',
            self::SHT31 => 'SHT31 (Temp/Humidity)',
            self::LM35 => 'LM35 (Temperature)',
            self::TMP36 => 'TMP36 (Temperature)',
            self::MQ2 => 'MQ-2 (Smoke/Gas)',
            self::MQ135 => 'MQ-135 (Air Quality)',
            self::CCS811 => 'CCS811 (CO2/VOC)',
            self::SCD40 => 'SCD40 (CO2)',
            self::PMS5003 => 'PMS5003 (Particulate)',
            self::BH1750 => 'BH1750 (Light)',
            self::TSL2561 => 'TSL2561 (Light)',
            self::LDR => 'LDR (Light)',
            self::HC_SR04 => 'HC-SR04 (Distance)',
            self::PIR => 'PIR (Motion)',
            self::VL53L0X => 'VL53L0X (Distance)',
            self::SOIL_MOISTURE => 'Soil Moisture',
            self::WATER_LEVEL => 'Water Level',
            self::PH_SENSOR => 'pH Sensor',
            self::TDS_METER => 'TDS Meter',
            self::RELAY => 'Relay (Output)',
            self::CUSTOM => 'Custom Sensor',
        };
    }

    /**
     * Get the communication protocol for this sensor.
     */
    public function getProtocol(): string
    {
        return match($this) {
            self::DHT11, self::DHT22, self::DS18B20 => 'one_wire',
            self::BME280, self::BMP280, self::SHT31, self::CCS811, 
            self::BH1750, self::TSL2561, self::VL53L0X, self::SCD40 => 'i2c',
            self::LM35, self::TMP36, self::LDR, self::SOIL_MOISTURE,
            self::WATER_LEVEL, self::MQ2, self::MQ135, self::TDS_METER => 'analog',
            self::HC_SR04 => 'digital_pulse',
            self::PIR, self::RELAY => 'digital',
            self::PMS5003 => 'uart',
            self::PH_SENSOR => 'analog',
            self::CUSTOM => 'custom',
        };
    }

    /**
     * Get data types this sensor can measure.
     * @return string[]
     */
    public function getDataTypes(): array
    {
        return match($this) {
            self::DHT11, self::DHT22, self::SHT31 => ['temperature', 'humidity'],
            self::DS18B20, self::LM35, self::TMP36 => ['temperature'],
            self::BME280 => ['temperature', 'humidity', 'pressure'],
            self::BMP280 => ['temperature', 'pressure'],
            self::MQ2 => ['smoke', 'gas'],
            self::MQ135 => ['air_quality', 'co2'],
            self::CCS811 => ['co2', 'tvoc'],
            self::SCD40 => ['co2', 'temperature', 'humidity'],
            self::PMS5003 => ['pm1', 'pm25', 'pm10'],
            self::BH1750, self::TSL2561, self::LDR => ['light'],
            self::HC_SR04, self::VL53L0X => ['distance'],
            self::PIR => ['motion'],
            self::SOIL_MOISTURE => ['soil_moisture'],
            self::WATER_LEVEL => ['water_level'],
            self::PH_SENSOR => ['ph'],
            self::TDS_METER => ['tds'],
            self::RELAY => ['state'],
            self::CUSTOM => [],
        };
    }

    /**
     * Get required pins for this sensor.
     * @return array<array{name: string, type: string, required: bool}>
     */
    public function getRequiredPins(): array
    {
        return match($this) {
            self::DHT11, self::DHT22 => [
                ['name' => 'data', 'type' => 'digital', 'required' => true],
            ],
            self::DS18B20 => [
                ['name' => 'data', 'type' => 'digital', 'required' => true],
            ],
            self::BME280, self::BMP280, self::SHT31, self::CCS811, 
            self::BH1750, self::TSL2561, self::VL53L0X, self::SCD40 => [
                ['name' => 'sda', 'type' => 'i2c_sda', 'required' => true],
                ['name' => 'scl', 'type' => 'i2c_scl', 'required' => true],
            ],
            self::LM35, self::TMP36, self::LDR, self::SOIL_MOISTURE,
            self::MQ2, self::MQ135, self::TDS_METER, self::PH_SENSOR => [
                ['name' => 'analog', 'type' => 'analog', 'required' => true],
            ],
            self::WATER_LEVEL => [
                ['name' => 'signal', 'type' => 'digital', 'required' => true],
            ],
            self::HC_SR04 => [
                ['name' => 'trigger', 'type' => 'digital', 'required' => true],
                ['name' => 'echo', 'type' => 'digital', 'required' => true],
            ],
            self::PIR => [
                ['name' => 'signal', 'type' => 'digital', 'required' => true],
            ],
            self::RELAY => [
                ['name' => 'control', 'type' => 'digital', 'required' => true],
            ],
            self::PMS5003 => [
                ['name' => 'rx', 'type' => 'uart_rx', 'required' => true],
                ['name' => 'tx', 'type' => 'uart_tx', 'required' => true],
            ],
            self::CUSTOM => [],
        };
    }
}
