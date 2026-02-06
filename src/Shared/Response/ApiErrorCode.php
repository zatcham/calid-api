<?php

declare(strict_types=1);

namespace App\Shared\Response;

enum ApiErrorCode: string
{
    // General errors
    case VALIDATION_ERROR = 'VALIDATION_ERROR';
    case NOT_FOUND = 'NOT_FOUND';
    case UNAUTHORIZED = 'UNAUTHORIZED';
    case FORBIDDEN = 'FORBIDDEN';
    case RATE_LIMITED = 'RATE_LIMITED';
    case INTERNAL_ERROR = 'INTERNAL_ERROR';
    case BAD_REQUEST = 'BAD_REQUEST';
    case CONFLICT = 'CONFLICT';
    case INVALID_INPUT = 'INVALID_INPUT';
    case RESOURCE_LOCKED = 'RESOURCE_LOCKED';
    case SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';

    // Authentication & Authorization
    case TOKEN_EXPIRED = 'TOKEN_EXPIRED';
    case TOKEN_INVALID = 'TOKEN_INVALID';
    case INSUFFICIENT_PERMISSIONS = 'INSUFFICIENT_PERMISSIONS';
    case ACCOUNT_DISABLED = 'ACCOUNT_DISABLED';
    case SESSION_EXPIRED = 'SESSION_EXPIRED';

    // Device errors
    case DEVICE_NOT_FOUND = 'DEVICE_NOT_FOUND';
    case DEVICE_OFFLINE = 'DEVICE_OFFLINE';
    case DEVICE_ALREADY_PROVISIONED = 'DEVICE_ALREADY_PROVISIONED';
    case DEVICE_FIRMWARE_ERROR = 'DEVICE_FIRMWARE_ERROR';
    case DEVICE_CONFIG_INVALID = 'DEVICE_CONFIG_INVALID';

    // Sensor errors
    case SENSOR_NOT_FOUND = 'SENSOR_NOT_FOUND';
    case SENSOR_DATA_CORRUPTED = 'SENSOR_DATA_CORRUPTED';
    case SENSOR_OFFLINE = 'SENSOR_OFFLINE';
    case SENSOR_CALIBRATION_REQUIRED = 'SENSOR_CALIBRATION_REQUIRED';

    // Alert errors
    case ALERT_CONDITION_INVALID = 'ALERT_CONDITION_INVALID';
    case ALERT_DSL_SYNTAX_ERROR = 'ALERT_DSL_SYNTAX_ERROR';
    case ALERT_THRESHOLD_INVALID = 'ALERT_THRESHOLD_INVALID';

    // Subscription/Payment errors
    case PAYMENT_FAILED = 'PAYMENT_FAILED';
    case SUBSCRIPTION_EXPIRED = 'SUBSCRIPTION_EXPIRED';
    case SUBSCRIPTION_LIMIT_REACHED = 'SUBSCRIPTION_LIMIT_REACHED';
    case PAYMENT_METHOD_REQUIRED = 'PAYMENT_METHOD_REQUIRED';

    // Data errors
    case DATA_INTEGRITY_ERROR = 'DATA_INTEGRITY_ERROR';
    case CHECKSUM_MISMATCH = 'CHECKSUM_MISMATCH';
    case PAYLOAD_TOO_LARGE = 'PAYLOAD_TOO_LARGE';
    case UNSUPPORTED_FORMAT = 'UNSUPPORTED_FORMAT';

    // External service errors
    case MQTT_CONNECTION_FAILED = 'MQTT_CONNECTION_FAILED';
    case INFLUXDB_ERROR = 'INFLUXDB_ERROR';
    case EXTERNAL_SERVICE_ERROR = 'EXTERNAL_SERVICE_ERROR';
    case WEBHOOK_DELIVERY_FAILED = 'WEBHOOK_DELIVERY_FAILED';

    public function getDefaultMessage(): string
    {
        return match($this) {
            self::VALIDATION_ERROR => 'Validation failed',
            self::NOT_FOUND => 'Resource not found',
            self::UNAUTHORIZED => 'Authentication required',
            self::FORBIDDEN => 'Access denied',
            self::RATE_LIMITED => 'Rate limit exceeded',
            self::INTERNAL_ERROR => 'An internal error occurred',
            self::BAD_REQUEST => 'Bad request',
            self::CONFLICT => 'Resource conflict',
            self::INVALID_INPUT => 'Invalid input provided',
            self::RESOURCE_LOCKED => 'Resource is locked',
            self::SERVICE_UNAVAILABLE => 'Service temporarily unavailable',
            self::TOKEN_EXPIRED => 'Authentication token has expired',
            self::TOKEN_INVALID => 'Authentication token is invalid',
            self::INSUFFICIENT_PERMISSIONS => 'Insufficient permissions for this action',
            self::ACCOUNT_DISABLED => 'Account has been disabled',
            self::SESSION_EXPIRED => 'Session has expired',
            self::DEVICE_NOT_FOUND => 'Device not found',
            self::DEVICE_OFFLINE => 'Device is offline',
            self::DEVICE_ALREADY_PROVISIONED => 'Device is already provisioned',
            self::DEVICE_FIRMWARE_ERROR => 'Device firmware error',
            self::DEVICE_CONFIG_INVALID => 'Device configuration is invalid',
            self::SENSOR_NOT_FOUND => 'Sensor not found',
            self::SENSOR_DATA_CORRUPTED => 'Sensor data is corrupted',
            self::SENSOR_OFFLINE => 'Sensor is offline',
            self::SENSOR_CALIBRATION_REQUIRED => 'Sensor calibration is required',
            self::ALERT_CONDITION_INVALID => 'Alert condition is invalid',
            self::ALERT_DSL_SYNTAX_ERROR => 'Alert DSL expression syntax error',
            self::ALERT_THRESHOLD_INVALID => 'Alert threshold is invalid',
            self::PAYMENT_FAILED => 'Payment processing failed',
            self::SUBSCRIPTION_EXPIRED => 'Subscription has expired',
            self::SUBSCRIPTION_LIMIT_REACHED => 'Subscription limit reached',
            self::PAYMENT_METHOD_REQUIRED => 'Payment method is required',
            self::DATA_INTEGRITY_ERROR => 'Data integrity check failed',
            self::CHECKSUM_MISMATCH => 'Checksum verification failed',
            self::PAYLOAD_TOO_LARGE => 'Request payload is too large',
            self::UNSUPPORTED_FORMAT => 'Unsupported data format',
            self::MQTT_CONNECTION_FAILED => 'MQTT connection failed',
            self::INFLUXDB_ERROR => 'Time series database error',
            self::EXTERNAL_SERVICE_ERROR => 'External service error',
            self::WEBHOOK_DELIVERY_FAILED => 'Webhook delivery failed',
        };
    }

    public function getDefaultHttpStatus(): int
    {
        return match($this) {
            self::VALIDATION_ERROR => 422,
            self::NOT_FOUND, self::DEVICE_NOT_FOUND, self::SENSOR_NOT_FOUND => 404,
            self::UNAUTHORIZED, self::TOKEN_EXPIRED, self::TOKEN_INVALID, self::SESSION_EXPIRED => 401,
            self::FORBIDDEN, self::INSUFFICIENT_PERMISSIONS, self::ACCOUNT_DISABLED => 403,
            self::RATE_LIMITED => 429,
            self::INTERNAL_ERROR, self::DATA_INTEGRITY_ERROR, self::INFLUXDB_ERROR => 500,
            self::BAD_REQUEST, self::INVALID_INPUT, self::DEVICE_CONFIG_INVALID,
            self::ALERT_CONDITION_INVALID, self::ALERT_DSL_SYNTAX_ERROR, self::ALERT_THRESHOLD_INVALID,
            self::CHECKSUM_MISMATCH, self::UNSUPPORTED_FORMAT => 400,
            self::CONFLICT, self::DEVICE_ALREADY_PROVISIONED => 409,
            self::RESOURCE_LOCKED => 423,
            self::SERVICE_UNAVAILABLE, self::DEVICE_OFFLINE, self::SENSOR_OFFLINE,
            self::MQTT_CONNECTION_FAILED, self::EXTERNAL_SERVICE_ERROR => 503,
            self::PAYMENT_FAILED, self::PAYMENT_METHOD_REQUIRED => 402,
            self::SUBSCRIPTION_EXPIRED, self::SUBSCRIPTION_LIMIT_REACHED => 403,
            self::SENSOR_DATA_CORRUPTED, self::DEVICE_FIRMWARE_ERROR => 500,
            self::SENSOR_CALIBRATION_REQUIRED => 424,
            self::PAYLOAD_TOO_LARGE => 413,
            self::WEBHOOK_DELIVERY_FAILED => 502,
        };
    }
}
