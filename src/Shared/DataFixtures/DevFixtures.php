<?php

namespace App\Shared\DataFixtures;

use App\Alerts\Entity\AlertCondition;
use App\Alerts\Entity\SensorAlert;
use App\Device\Entity\Device;
use App\Device\Entity\DevicePin;
use App\Device\Enum\DeviceType;
use App\Device\Enum\SensorType;
use App\Sensor\Entity\Sensor;
use App\Sensor\Entity\SensorTags;
use App\Subscription\Entity\Subscription;
use App\Subscription\Entity\SubscriptionDiscount;
use App\Subscription\Enum\SubscriptionStatus;
use App\Subscription\Enum\SubscriptionTier;
use App\User\Entity\Notification;
use App\User\Entity\User;
use App\User\Entity\UserAddress;
use App\User\Entity\UserSettings;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Development fixtures - creates a comprehensive test dataset.
 * 
 * Run with: php bin/console doctrine:fixtures:load --group=dev
 */
class DevFixtures extends Fixture implements FixtureGroupInterface
{
    private ObjectManager $manager;
    
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {}

    public static function getGroups(): array
    {
        return ['dev'];
    }

    public function load(ObjectManager $manager): void
    {
        $this->manager = $manager;
        
        // 1. Create Users
        $users = $this->createUsers();
        
        // 2. Create User Settings & Addresses
        $this->createUserSettings($users);
        $this->createUserAddresses($users);
        
        // 3. Create Sensor Tags
        $tags = $this->createSensorTags($users['user']);
        
        // 4. Create Sensors
        $sensors = $this->createSensors($users, $tags);
        
        // 5. Create Devices & Pins
        $this->createDevices($users, $sensors);
        
        // 6. Create Alert Conditions & Alerts
        $this->createAlertConditions($users, $sensors);
        
        // 7. Create Subscriptions & Discounts
        $this->createSubscriptions($users);
        $this->createDiscounts($users['admin']);
        
        // 8. Create Notifications
        $this->createNotifications($users);
        
        $manager->flush();
    }

    private function createUsers(): array
    {
        $usersData = [
            'admin' => [
                'email' => 'admin@example.com',
                'password' => 'password123',
                'firstName' => 'Admin',
                'lastName' => 'User',
                'roles' => ['ROLE_ADMIN'],
                'verified' => true,
            ],
            'user' => [
                'email' => 'user@example.com',
                'password' => 'password123',
                'firstName' => 'John',
                'lastName' => 'Doe',
                'roles' => ['ROLE_USER'],
                'verified' => true,
            ],
            '2fa' => [
                'email' => '2fa@example.com',
                'password' => 'password123',
                'firstName' => 'Security',
                'lastName' => 'User',
                'roles' => ['ROLE_USER'],
                'verified' => true,
                'twoFactorEnabled' => true,
            ],
            'premium' => [
                'email' => 'premium@example.com',
                'password' => 'password123',
                'firstName' => 'Premium',
                'lastName' => 'Customer',
                'roles' => ['ROLE_USER'],
                'verified' => true,
            ],
            'unverified' => [
                'email' => 'unverified@example.com',
                'password' => 'password123',
                'firstName' => 'New',
                'lastName' => 'User',
                'roles' => ['ROLE_USER'],
                'verified' => false,
            ],
        ];

        $users = [];
        foreach ($usersData as $key => $userData) {
            $user = new User();
            $user->setEmail($userData['email']);
            $user->setPassword($this->passwordHasher->hashPassword($user, $userData['password']));
            $user->setFirstName($userData['firstName']);
            $user->setLastName($userData['lastName']);
            $user->setRoles($userData['roles']);
            $user->setVerified($userData['verified']);
            
            if (isset($userData['twoFactorEnabled'])) {
                $user->setTwoFactorEnabled($userData['twoFactorEnabled']);
            }

            $this->manager->persist($user);
            $this->addReference('user-' . $key, $user);
            $users[$key] = $user;
        }

        return $users;
    }

    private function createUserSettings(array $users): void
    {
        foreach ($users as $key => $user) {
            $settings = new UserSettings();
            $settings->setUser($user);
            $settings->setDarkMode($key === 'premium');
            $settings->setNotifyAlertsByEmail(true);
            $settings->setNotifyAlertsByPush($key !== 'unverified');
            $settings->setNotifyBySms(false);
            $settings->setUnits($key === 'admin' ? 'imperial' : 'metric');
            $settings->setGetStartedShown($key !== 'unverified');
            
            $this->manager->persist($settings);
        }
    }

    private function createUserAddresses(array $users): void
    {
        $addressData = [
            'user' => [
                'addressLine' => '123 Main Street',
                'city' => 'London',
                'county' => 'Greater London',
                'postCode' => 'SW1A 1AA',
                'country' => 'United Kingdom',
            ],
            'premium' => [
                'addressLine' => '456 Tech Park',
                'city' => 'Manchester',
                'county' => 'Greater Manchester',
                'postCode' => 'M1 1AA',
                'country' => 'United Kingdom',
                'companyName' => 'Tech Corp Ltd',
                'vatNumber' => 'GB123456789',
            ],
        ];

        foreach ($addressData as $key => $data) {
            if (!isset($users[$key])) continue;
            
            $address = new UserAddress();
            $address->setAddressLine($data['addressLine']);
            $address->setCity($data['city']);
            if (!empty($data['county'])) {
                $address->setCounty($data['county']);
            }
            $address->setPostCode($data['postCode']);
            $address->setCountry($data['country']);
            if (!empty($data['companyName'])) {
                $address->setCompanyName($data['companyName']);
            }
            if (!empty($data['vatNumber'])) {
                $address->setVatNumber($data['vatNumber']);
            }
            
            $users[$key]->setAddress($address);
            $this->manager->persist($address);
        }
    }

    private function createSensorTags(User $user): array
    {
        $tagsData = [
            ['name' => 'Indoor', 'uniqueId' => 'tag-indoor'],
            ['name' => 'Outdoor', 'uniqueId' => 'tag-outdoor'],
            ['name' => 'Greenhouse', 'uniqueId' => 'tag-greenhouse'],
            ['name' => 'Living Room', 'uniqueId' => 'tag-living-room'],
            ['name' => 'Bedroom', 'uniqueId' => 'tag-bedroom'],
            ['name' => 'Kitchen', 'uniqueId' => 'tag-kitchen'],
            ['name' => 'Critical', 'uniqueId' => 'tag-critical'],
        ];

        $tags = [];
        foreach ($tagsData as $data) {
            $tag = new SensorTags();
            $tag->setName($data['name']);
            $tag->setUniqueId($data['uniqueId']);
            $tag->setCreatedAt(new \DateTimeImmutable());
            $tag->setUser($user);
            
            $this->manager->persist($tag);
            $tags[$data['uniqueId']] = $tag;
        }

        return $tags;
    }

    private function createSensors(array $users, array $tags): array
    {
        $sensorsData = [
            // User sensors
            [
                'user' => 'user',
                'name' => 'Living Room Temperature',
                'uniqueId' => 'SENS-LR-001',
                'dataTypes' => ['temperature', 'humidity'],
                'status' => 'online',
                'location' => 'Living Room',
                'tags' => ['tag-indoor', 'tag-living-room'],
                'shownOnAverage' => true,
            ],
            [
                'user' => 'user',
                'name' => 'Bedroom Climate',
                'uniqueId' => 'SENS-BR-001',
                'dataTypes' => ['temperature', 'humidity', 'pressure'],
                'status' => 'online',
                'location' => 'Master Bedroom',
                'tags' => ['tag-indoor', 'tag-bedroom'],
                'shownOnAverage' => true,
            ],
            [
                'user' => 'user',
                'name' => 'Kitchen Environment',
                'uniqueId' => 'SENS-KT-001',
                'dataTypes' => ['temperature', 'humidity', 'co2'],
                'status' => 'offline',
                'location' => 'Kitchen',
                'tags' => ['tag-indoor', 'tag-kitchen'],
            ],
            [
                'user' => 'user',
                'name' => 'Garden Weather',
                'uniqueId' => 'SENS-GD-001',
                'dataTypes' => ['temperature', 'humidity', 'light', 'uv'],
                'status' => 'online',
                'location' => 'Back Garden',
                'tags' => ['tag-outdoor'],
                'shownOnAverage' => true,
            ],
            [
                'user' => 'user',
                'name' => 'Garage Monitor',
                'uniqueId' => 'SENS-GR-001',
                'dataTypes' => ['temperature', 'motion'],
                'status' => 'error',
                'location' => 'Garage',
                'protected' => true,
            ],
            // Premium user sensors
            [
                'user' => 'premium',
                'name' => 'Greenhouse Main',
                'uniqueId' => 'SENS-GH-001',
                'dataTypes' => ['temperature', 'humidity', 'soil_moisture', 'light'],
                'status' => 'online',
                'location' => 'Greenhouse - Center',
                'tags' => ['tag-greenhouse', 'tag-critical'],
                'shownOnAverage' => true,
            ],
            [
                'user' => 'premium',
                'name' => 'Greenhouse Soil',
                'uniqueId' => 'SENS-GH-002',
                'dataTypes' => ['soil_moisture', 'soil_ph', 'soil_temperature'],
                'status' => 'online',
                'location' => 'Greenhouse - Soil Bed A',
                'tags' => ['tag-greenhouse'],
            ],
            [
                'user' => 'premium',
                'name' => 'Outdoor Weather Station',
                'uniqueId' => 'SENS-WS-001',
                'dataTypes' => ['temperature', 'humidity', 'pressure', 'wind_speed', 'wind_direction', 'rainfall'],
                'status' => 'online',
                'location' => 'Rooftop',
                'tags' => ['tag-outdoor'],
                'shownOnAverage' => true,
                'isPublic' => true,
            ],
            // Admin sensors
            [
                'user' => 'admin',
                'name' => 'Server Room',
                'uniqueId' => 'SENS-SR-001',
                'dataTypes' => ['temperature', 'humidity'],
                'status' => 'online',
                'location' => 'Data Center',
                'tags' => ['tag-critical'],
                'shownOnAverage' => true,
            ],
        ];

        $sensors = [];
        foreach ($sensorsData as $data) {
            $sensor = new Sensor();
            $sensor->setUser($users[$data['user']]);
            $sensor->setName($data['name']);
            $sensor->setUniqueId($data['uniqueId']);
            $sensor->setDataTypes($data['dataTypes']);
            $sensor->setStatus($data['status']);
            $sensor->setLocation($data['location'] ?? null);
            $sensor->setProtected($data['protected'] ?? false);
            $sensor->setShownOnAverage($data['shownOnAverage'] ?? false);
            $sensor->setIsPublic($data['isPublic'] ?? false);
            $sensor->setApiKey(bin2hex(random_bytes(16)));
            
            if (isset($data['tags'])) {
                foreach ($data['tags'] as $tagId) {
                    if (isset($tags[$tagId])) {
                        $sensor->addTag($tags[$tagId]);
                    }
                }
            }
            
            $this->manager->persist($sensor);
            $sensors[$data['uniqueId']] = $sensor;
            $this->addReference('sensor-' . $data['uniqueId'], $sensor);
        }

        return $sensors;
    }

    private function createDevices(array $users, array $sensors): void
    {
        $devicesData = [
            [
                'user' => 'user',
                'name' => 'Living Room ESP32',
                'hardwareId' => 'AA:BB:CC:DD:EE:01',
                'deviceType' => DeviceType::ESP32,
                'status' => Device::STATUS_ONLINE,
                'firmwareVersion' => '1.2.3',
                'ipAddress' => '192.168.1.101',
                'wifiSsid' => 'HomeNetwork',
                'wifiRssi' => -45,
                'reportingInterval' => 60,
                'linkedSensor' => 'SENS-LR-001',
                'pinConfig' => [
                    ['pin' => 'GPIO4', 'sensorType' => SensorType::DHT22, 'label' => 'Temp/Humidity'],
                ],
            ],
            [
                'user' => 'user',
                'name' => 'Bedroom Climate Monitor',
                'hardwareId' => 'AA:BB:CC:DD:EE:02',
                'deviceType' => DeviceType::ESP32,
                'status' => Device::STATUS_ONLINE,
                'firmwareVersion' => '1.2.3',
                'ipAddress' => '192.168.1.102',
                'wifiSsid' => 'HomeNetwork',
                'wifiRssi' => -52,
                'linkedSensor' => 'SENS-BR-001',
                'pinConfig' => [
                    ['pin' => 'GPIO21', 'sensorType' => SensorType::BME280, 'label' => 'Climate Sensor'],
                ],
            ],
            [
                'user' => 'user',
                'name' => 'Garden Weather Station',
                'hardwareId' => 'AA:BB:CC:DD:EE:03',
                'deviceType' => DeviceType::ESP8266,
                'status' => Device::STATUS_ONLINE,
                'firmwareVersion' => '1.1.0',
                'ipAddress' => '192.168.1.103',
                'wifiSsid' => 'HomeNetwork',
                'wifiRssi' => -68,
                'linkedSensor' => 'SENS-GD-001',
            ],
            [
                'user' => 'premium',
                'name' => 'Greenhouse Controller',
                'hardwareId' => 'AA:BB:CC:DD:EE:10',
                'deviceType' => DeviceType::ESP32,
                'status' => Device::STATUS_ONLINE,
                'firmwareVersion' => '2.0.0',
                'ipAddress' => '192.168.1.150',
                'wifiSsid' => 'GreenhouseNet',
                'wifiRssi' => -35,
                'reportingInterval' => 30,
                'linkedSensor' => 'SENS-GH-001',
                'pinConfig' => [
                    ['pin' => 'GPIO4', 'sensorType' => SensorType::DHT22, 'label' => 'Air Temp/Humidity'],
                    ['pin' => 'GPIO32', 'sensorType' => SensorType::SOIL_MOISTURE, 'label' => 'Soil Moisture'],
                    ['pin' => 'GPIO33', 'sensorType' => SensorType::LDR, 'label' => 'Light Level'],
                ],
            ],
            [
                'user' => 'premium',
                'name' => 'Weather Station Pi',
                'hardwareId' => 'AA:BB:CC:DD:EE:20',
                'deviceType' => DeviceType::RASPBERRY_PI,
                'status' => Device::STATUS_ONLINE,
                'firmwareVersion' => '3.1.0',
                'ipAddress' => '192.168.1.200',
                'wifiSsid' => 'GreenhouseNet',
                'wifiRssi' => -40,
                'reportingInterval' => 60,
                'linkedSensor' => 'SENS-WS-001',
            ],
            [
                'user' => 'admin',
                'name' => 'Server Room Monitor',
                'hardwareId' => 'AA:BB:CC:DD:EE:99',
                'deviceType' => DeviceType::RASPBERRY_PI_PICO,
                'status' => Device::STATUS_ONLINE,
                'firmwareVersion' => '1.0.0',
                'linkedSensor' => 'SENS-SR-001',
            ],
        ];

        foreach ($devicesData as $data) {
            $device = new Device();
            $device->setUser($users[$data['user']]);
            $device->setName($data['name']);
            $device->setHardwareId($data['hardwareId']);
            $device->setDeviceType($data['deviceType']);
            $device->setStatus($data['status']);
            $device->setFirmwareVersion($data['firmwareVersion'] ?? null);
            $device->setIpAddress($data['ipAddress'] ?? null);
            $device->setWifiSsid($data['wifiSsid'] ?? null);
            $device->setWifiRssi($data['wifiRssi'] ?? null);
            $device->setReportingInterval($data['reportingInterval'] ?? 60);
            $device->setMqttClientId('device-' . str_replace(':', '', strtolower($data['hardwareId'])));
            $device->regenerateApiKey();
            
            if ($data['status'] === Device::STATUS_ONLINE) {
                $device->setLastSeenAt(new \DateTimeImmutable('-' . rand(1, 30) . ' minutes'));
            }
            
            // Create default pins based on device type
            foreach ($data['deviceType']->getDefaultPins() as $pinData) {
                $pin = new DevicePin();
                $pin->setDevice($device);
                $pin->setPinIdentifier($pinData['pin']);
                $pin->setPinType($pinData['type']);
                $pin->setCapabilities($pinData['capabilities']);
                $pin->setEnabled(true);
                $device->addPin($pin);
            }
            
            // Configure specific pins with sensors
            if (isset($data['pinConfig'])) {
                foreach ($data['pinConfig'] as $pinConfig) {
                    foreach ($device->getPins() as $pin) {
                        if ($pin->getPinIdentifier() === $pinConfig['pin']) {
                            $pin->setSensorType($pinConfig['sensorType']);
                            $pin->setLabel($pinConfig['label']);
                            if (isset($sensors[$data['linkedSensor']])) {
                                $pin->setSensor($sensors[$data['linkedSensor']]);
                            }
                            break;
                        }
                    }
                }
            }
            
            $this->manager->persist($device);
        }
    }

    private function createAlertConditions(array $users, array $sensors): void
    {
        $alertsData = [
            [
                'user' => 'user',
                'sensors' => ['SENS-LR-001', 'SENS-BR-001'],
                'condition' => 'greater_than',
                'threshold' => 28.0,
                'dataType' => 'temperature',
                'enabled' => true,
            ],
            [
                'user' => 'user',
                'sensors' => ['SENS-LR-001', 'SENS-BR-001'],
                'condition' => 'less_than',
                'threshold' => 16.0,
                'dataType' => 'temperature',
                'enabled' => true,
            ],
            [
                'user' => 'user',
                'sensors' => ['SENS-LR-001'],
                'condition' => 'greater_than',
                'threshold' => 70.0,
                'dataType' => 'humidity',
                'enabled' => true,
            ],
            [
                'user' => 'premium',
                'sensors' => ['SENS-GH-001', 'SENS-GH-002'],
                'condition' => 'less_than',
                'threshold' => 30.0,
                'dataType' => 'soil_moisture',
                'enabled' => true,
                'dslExpression' => 'soil_moisture < 30 FOR 5 minutes',
            ],
            [
                'user' => 'premium',
                'sensors' => ['SENS-GH-001'],
                'condition' => 'greater_than',
                'threshold' => 35.0,
                'dataType' => 'temperature',
                'enabled' => true,
                'dslExpression' => 'temperature > 35 AND humidity < 40',
            ],
            [
                'user' => 'admin',
                'sensors' => ['SENS-SR-001'],
                'condition' => 'greater_than',
                'threshold' => 30.0,
                'dataType' => 'temperature',
                'enabled' => true,
            ],
        ];

        foreach ($alertsData as $data) {
            $condition = new AlertCondition();
            $condition->setUser($users[$data['user']]);
            $condition->setCondition($data['condition']);
            $condition->setThreshold($data['threshold']);
            $condition->setDataType($data['dataType']);
            $condition->setEnabled($data['enabled']);
            $condition->setDslExpression($data['dslExpression'] ?? null);
            
            foreach ($data['sensors'] as $sensorId) {
                if (isset($sensors[$sensorId])) {
                    $condition->addSensor($sensors[$sensorId]);
                }
            }
            
            $this->manager->persist($condition);
            
            // Create some historical alerts
            if (rand(0, 1) === 1) {
                $this->createSensorAlert($condition, $sensors[$data['sensors'][0]]);
            }
        }
    }

    private function createSensorAlert(AlertCondition $condition, Sensor $sensor): void
    {
        $alert = new SensorAlert();
        $alert->setSensor($sensor);
        $alert->setAlertCondition($condition);
        $alert->setMessage(sprintf(
            'Alert: %s %s %.1f on sensor %s',
            $condition->getDataType(),
            $condition->getCondition() === 'greater_than' ? 'exceeded' : 'dropped below',
            $condition->getThreshold(),
            $sensor->getName()
        ));
        $alert->setCreatedAt(new \DateTimeImmutable('-' . rand(1, 72) . ' hours'));
        
        $this->manager->persist($alert);
    }

    private function createSubscriptions(array $users): void
    {
        $subscriptionsData = [
            [
                'user' => 'user',
                'tier' => SubscriptionTier::BASIC,
                'status' => SubscriptionStatus::ACTIVE,
                'amount' => 9.99,
            ],
            [
                'user' => 'premium',
                'tier' => SubscriptionTier::PREMIUM,
                'status' => SubscriptionStatus::ACTIVE,
                'amount' => 49.99,
            ],
            [
                'user' => 'admin',
                'tier' => SubscriptionTier::ENTERPRISE,
                'status' => SubscriptionStatus::ACTIVE,
                'amount' => 0.00,
                'metadata' => ['internal' => true, 'note' => 'Staff account'],
            ],
            [
                'user' => '2fa',
                'tier' => SubscriptionTier::BASIC,
                'status' => SubscriptionStatus::TRIAL,
                'amount' => 0.00,
                'metadata' => ['trial_days' => 14],
            ],
        ];

        foreach ($subscriptionsData as $data) {
            $subscription = new Subscription();
            $subscription->setUser($users[$data['user']]);
            $subscription->setTier($data['tier']);
            $subscription->setStatus($data['status']);
            $subscription->setAmount($data['amount']);
            $subscription->setCurrency('GBP');
            $subscription->setStartsAt(new \DateTimeImmutable('-30 days'));
            
            if ($data['status'] === SubscriptionStatus::ACTIVE) {
                $subscription->setNextBilledAt(new \DateTimeImmutable('+30 days'));
            } elseif ($data['status'] === SubscriptionStatus::TRIAL) {
                $subscription->setEndsAt(new \DateTimeImmutable('+14 days'));
            }
            
            if (isset($data['metadata'])) {
                $subscription->setMetadata($data['metadata']);
            }
            
            $this->manager->persist($subscription);
        }
    }

    private function createDiscounts(User $admin): void
    {
        $discountsData = [
            [
                'code' => 'WELCOME20',
                'type' => 'percentage',
                'value' => 20.0,
                'maxUsages' => 100,
                'validUntil' => '+90 days',
            ],
            [
                'code' => 'SUMMER2026',
                'type' => 'percentage',
                'value' => 15.0,
                'maxUsages' => 50,
                'validUntil' => '+60 days',
            ],
            [
                'code' => 'FLAT5OFF',
                'type' => 'fixed',
                'value' => 5.0,
                'maxUsages' => null,
                'validUntil' => '+30 days',
            ],
        ];

        foreach ($discountsData as $data) {
            $discount = new SubscriptionDiscount();
            $discount->setCode($data['code']);
            $discount->setType($data['type']);
            $discount->setValue($data['value']);
            $discount->setMaxUsages($data['maxUsages']);
            $discount->setValidFrom(new \DateTimeImmutable());
            $discount->setValidUntil(new \DateTimeImmutable($data['validUntil']));
            $discount->setCreatedBy($admin);
            
            $this->manager->persist($discount);
        }
    }

    private function createNotifications(array $users): void
    {
        $notificationsData = [
            [
                'user' => 'user',
                'message' => 'Welcome to Calid! Your account has been created successfully.',
                'severity' => 'info',
                'icon' => 'fa fa-check-circle',
                'read' => true,
                'daysAgo' => 30,
            ],
            [
                'user' => 'user',
                'message' => 'Temperature alert: Living Room exceeded 28°C',
                'severity' => 'warning',
                'icon' => 'fa fa-thermometer-full',
                'read' => true,
                'daysAgo' => 5,
            ],
            [
                'user' => 'user',
                'message' => 'Sensor "Kitchen Environment" went offline',
                'severity' => 'error',
                'icon' => 'fa fa-exclamation-triangle',
                'read' => false,
                'daysAgo' => 1,
            ],
            [
                'user' => 'user',
                'message' => 'Your subscription will renew in 7 days',
                'severity' => 'info',
                'icon' => 'fa fa-credit-card',
                'read' => false,
                'daysAgo' => 0,
            ],
            [
                'user' => 'premium',
                'message' => 'Greenhouse soil moisture dropped below 30%',
                'severity' => 'warning',
                'icon' => 'fa fa-tint',
                'read' => false,
                'daysAgo' => 0,
            ],
            [
                'user' => 'premium',
                'message' => 'New firmware v2.0.1 available for your devices',
                'severity' => 'info',
                'icon' => 'fa fa-download',
                'read' => false,
                'daysAgo' => 2,
            ],
            [
                'user' => 'admin',
                'message' => 'System maintenance completed successfully',
                'severity' => 'success',
                'icon' => 'fa fa-wrench',
                'read' => true,
                'daysAgo' => 7,
                'global' => true,
            ],
        ];

        foreach ($notificationsData as $data) {
            $notification = new Notification();
            $notification->setUser($users[$data['user']]);
            $notification->setMessage($data['message']);
            $notification->setSeverity($data['severity']);
            $notification->setIcon($data['icon']);
            $notification->setRead($data['read']);
            $notification->setGlobal($data['global'] ?? false);
            $notification->setCreatedAt(new \DateTimeImmutable('-' . $data['daysAgo'] . ' days'));
            
            $this->manager->persist($notification);
        }
    }
}
