<?php

declare(strict_types=1);

namespace App\Device\Enum;

/**
 * Supported device hardware types.
 */
enum DeviceType: string
{
    case ESP32 = 'esp32';
    case ESP8266 = 'esp8266';
    case RASPBERRY_PI = 'raspberry_pi';
    case RASPBERRY_PI_PICO = 'raspberry_pi_pico';
    case ARDUINO = 'arduino';
    case CUSTOM = 'custom';

    /**
     * @return string[]
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getDisplayName(): string
    {
        return match($this) {
            self::ESP32 => 'ESP32',
            self::ESP8266 => 'ESP8266',
            self::RASPBERRY_PI => 'Raspberry Pi',
            self::RASPBERRY_PI_PICO => 'Raspberry Pi Pico',
            self::ARDUINO => 'Arduino',
            self::CUSTOM => 'Custom Device',
        };
    }

    /**
     * Get default available pins for this device type.
     * @return array<array{pin: int|string, type: string, capabilities: array}>
     */
    public function getDefaultPins(): array
    {
        return match($this) {
            self::ESP32 => [
                ['pin' => 'GPIO2', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'GPIO4', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'i2c_sda']],
                ['pin' => 'GPIO5', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'i2c_scl']],
                ['pin' => 'GPIO12', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'adc']],
                ['pin' => 'GPIO13', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'adc']],
                ['pin' => 'GPIO14', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'adc']],
                ['pin' => 'GPIO15', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'adc']],
                ['pin' => 'GPIO16', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO17', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO18', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_clk']],
                ['pin' => 'GPIO19', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_miso']],
                ['pin' => 'GPIO21', 'type' => 'digital', 'capabilities' => ['input', 'output', 'i2c_sda']],
                ['pin' => 'GPIO22', 'type' => 'digital', 'capabilities' => ['input', 'output', 'i2c_scl']],
                ['pin' => 'GPIO23', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_mosi']],
                ['pin' => 'GPIO25', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'dac']],
                ['pin' => 'GPIO26', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'dac', 'adc']],
                ['pin' => 'GPIO27', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'adc']],
                ['pin' => 'GPIO32', 'type' => 'analog', 'capabilities' => ['input', 'output', 'adc']],
                ['pin' => 'GPIO33', 'type' => 'analog', 'capabilities' => ['input', 'output', 'adc']],
                ['pin' => 'GPIO34', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'GPIO35', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'GPIO36', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'GPIO39', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
            ],
            self::ESP8266 => [
                ['pin' => 'GPIO0', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'GPIO2', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'GPIO4', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'i2c_sda']],
                ['pin' => 'GPIO5', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'i2c_scl']],
                ['pin' => 'GPIO12', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_miso']],
                ['pin' => 'GPIO13', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_mosi']],
                ['pin' => 'GPIO14', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_clk']],
                ['pin' => 'GPIO15', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_cs']],
                ['pin' => 'GPIO16', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'A0', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
            ],
            self::RASPBERRY_PI => [
                ['pin' => 'GPIO2', 'type' => 'digital', 'capabilities' => ['input', 'output', 'i2c_sda']],
                ['pin' => 'GPIO3', 'type' => 'digital', 'capabilities' => ['input', 'output', 'i2c_scl']],
                ['pin' => 'GPIO4', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO17', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO27', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO22', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO10', 'type' => 'digital', 'capabilities' => ['input', 'output', 'spi_mosi']],
                ['pin' => 'GPIO9', 'type' => 'digital', 'capabilities' => ['input', 'output', 'spi_miso']],
                ['pin' => 'GPIO11', 'type' => 'digital', 'capabilities' => ['input', 'output', 'spi_clk']],
                ['pin' => 'GPIO5', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO6', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO13', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'GPIO19', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'GPIO26', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO14', 'type' => 'digital', 'capabilities' => ['input', 'output', 'uart_tx']],
                ['pin' => 'GPIO15', 'type' => 'digital', 'capabilities' => ['input', 'output', 'uart_rx']],
                ['pin' => 'GPIO18', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'GPIO23', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO24', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO25', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO8', 'type' => 'digital', 'capabilities' => ['input', 'output', 'spi_ce0']],
                ['pin' => 'GPIO7', 'type' => 'digital', 'capabilities' => ['input', 'output', 'spi_ce1']],
                ['pin' => 'GPIO12', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'GPIO16', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO20', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'GPIO21', 'type' => 'digital', 'capabilities' => ['input', 'output']],
            ],
            self::RASPBERRY_PI_PICO => [
                ['pin' => 'GP0', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'uart_tx']],
                ['pin' => 'GP1', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'uart_rx']],
                ['pin' => 'GP2', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'i2c_sda']],
                ['pin' => 'GP3', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'i2c_scl']],
                ['pin' => 'GP4', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_miso']],
                ['pin' => 'GP5', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_cs']],
                ['pin' => 'GP6', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_clk']],
                ['pin' => 'GP7', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_mosi']],
                ['pin' => 'GP26', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'GP27', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'GP28', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
            ],
            self::ARDUINO => [
                ['pin' => 'D0', 'type' => 'digital', 'capabilities' => ['input', 'output', 'uart_rx']],
                ['pin' => 'D1', 'type' => 'digital', 'capabilities' => ['input', 'output', 'uart_tx']],
                ['pin' => 'D2', 'type' => 'digital', 'capabilities' => ['input', 'output', 'interrupt']],
                ['pin' => 'D3', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'interrupt']],
                ['pin' => 'D4', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'D5', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'D6', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'D7', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'D8', 'type' => 'digital', 'capabilities' => ['input', 'output']],
                ['pin' => 'D9', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm']],
                ['pin' => 'D10', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_cs']],
                ['pin' => 'D11', 'type' => 'digital', 'capabilities' => ['input', 'output', 'pwm', 'spi_mosi']],
                ['pin' => 'D12', 'type' => 'digital', 'capabilities' => ['input', 'output', 'spi_miso']],
                ['pin' => 'D13', 'type' => 'digital', 'capabilities' => ['input', 'output', 'spi_clk']],
                ['pin' => 'A0', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'A1', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'A2', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'A3', 'type' => 'analog', 'capabilities' => ['input', 'adc']],
                ['pin' => 'A4', 'type' => 'analog', 'capabilities' => ['input', 'adc', 'i2c_sda']],
                ['pin' => 'A5', 'type' => 'analog', 'capabilities' => ['input', 'adc', 'i2c_scl']],
            ],
            self::CUSTOM => [],
        };
    }
}
