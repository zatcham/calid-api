# Calid API

## What is Calid?

Calid (pronounced "cal-lid", from the Latin word for "hot") is a web-based sensor monitoring system.
Using low-cost ESP8266/32-based sensors, you can monitor temperature, humidity, and more from anywhere in the world.
You can even set alerts to notify you when a sensor or location goes out of set value ranges.

Calid strives on being lightweight whilst still being feature-rich and providing the user with a good experience,
hence being built as an SPA.

Initially, Calid started out as a project to help me learn PHP and C, but has further evolved into me rewriting the original code
using Vue.js and Symfony, helping me learn those frameworks along the way.

## How it works

Calid is built of two components, the Vue frontend (TODO: LINK) and the Symfony backend (this repo).
The frontend is a complex Vue app using Axios to fetch the data from the backend via REST APIs.
There is also an Arduino agent that can be flashed to an ESP8266/32-based sensor that is used to send the data to the backend.

Most data is stored in a MySQL (or MariaDB) database, however the sensor data is stored in an InfluxDB database.
This can either be self-hosted or you can use their cloud service.

## Compatibility

### ESP Boards
- ESP8266
- ESP32

### Sensors
- DHT11
- DHT22
- DS18B20
- BME280
- BMP280
- BH1750
- TSL2561
- TSL2591
- TSL4531

## Requirements

- PHP 8.3+
- Composer
- MySQL or MariaDB
- InfluxDB (self-hosted or cloud)
- A running instance of the Calid frontend
- An ESP-based sensor running the Calid agent

## Getting started

1. Clone this repository.
2. Run `composer install` to install dependencies.
3. Copy `.env.example` to `.env` and configure your environment variables.
4. Generate JWT keys with `php bin/console lexik:jwt:generate-keypair`.
5. Run migrations with `php bin/console doctrine:migrations:migrate`.
6. Start the API server.
7. Point your frontend to this API URL.

## Configuration

The `.env` file is used to configure the API.

#### Parameters:

- `DATABASE_URL` - Database connection URL (required)
- `INFLUXDB_URL` - InfluxDB URL (required)
- `INFLUXDB_TOKEN` - InfluxDB token (required)
- `INFLUXDB_BUCKET` - InfluxDB bucket (required)
- `INFLUXDB_ORG` - InfluxDB org (required)
- `JWT_PASSPHRASE` - JWT key passphrase (required)
- `VUE_APP_URL` - Frontend URL used in auth flows (required)

## Features

- REST API for sensors, devices, auth, alerts, subscriptions, and notifications
- JWT authentication and refresh tokens
- MQTT and HTTP M2M ingestion support
- InfluxDB-backed sensor telemetry
- User-configurable alerting and notification channels

