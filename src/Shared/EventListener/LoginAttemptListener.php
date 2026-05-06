<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Auth\Entity\RefreshToken;
use App\User\Entity\LoginAttempt;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Psr\Log\LoggerInterface as Logger;
use Random\RandomException;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

final class LoginAttemptListener
{

    private EntityManagerInterface $entityManager;
    private MailerInterface $mailer;
    private UrlGeneratorInterface $urlGenerator;
    private Logger $logger;
    private array $allowList;
    private bool $enabled;
    private bool $allowPrivateNetworks;
    private int $userAgentSimilarityThreshold;

    public function __construct(
        EntityManagerInterface $entityManager,
        MailerInterface $mailer,
        UrlGeneratorInterface $urlGenerator,
        Logger $logger,
        ParameterBagInterface $params
    ) {
        $this->entityManager = $entityManager;
        $this->mailer = $mailer;
        $this->urlGenerator = $urlGenerator;
        $this->logger = $logger;

        // Config options
        $this->enabled = $params->has('login_monitoring.enabled') ? $params->get('login_monitoring.enabled') : true;
        $this->allowPrivateNetworks = $params->has('login_monitoring.allow_private_networks') ? $params->get('login_monitoring.allow_private_networks') : true;
        $this->userAgentSimilarityThreshold = $params->has('login_monitoring.user_agent_threshold') ? $params->get('login_monitoring.user_agent_threshold') : 30;

        // Build allow list based on configuration
        $this->allowList = ['localhost'];

        if ($this->allowPrivateNetworks) {
            $this->allowList = array_merge($this->allowList, [
                '::1/128',
                '127.0.0.1/8',
                '192.168.0.0/16',
                '172.16.0.0/12',
                '10.0.0.0/8',
            ]);
        }

        // Add custom proxy IPs from config if present
        if ($params->has('login_monitoring.proxy_ips')) {
            $proxyIps = $params->get('login_monitoring.proxy_ips');
            if (is_array($proxyIps)) {
                $this->allowList = array_merge($this->allowList, $proxyIps);
            }
        }
    }

    /**
     * Listen to login success event from Lexik JWT
     * @param AuthenticationSuccessEvent $event
     * @throws RandomException
     */
    #[AsEventListener(event: 'lexik_jwt_authentication.on_authentication_success')]
    public function onLexikJwtAuthenticationOnAuthenticationSuccess(AuthenticationSuccessEvent $event): void
    {
        if (!$this->enabled) {
            return;
        }

        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }

        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

        $loginAttempt = new LoginAttempt();
        $loginAttempt->setUserAgent($userAgent);
        $loginAttempt->setIpAddress($ipAddress);
        $loginAttempt->setUser($user);
        $loginAttempt->setIpDetails($this->fetchIpDetails($ipAddress));
        $loginAttempt->setSuccessful(true);
        $loginAttempt->setTimestamp(new \DateTime());
        $loginAttempt->setUniqueId($this->generateUniqueId());

        // Calculate the similarity score
        // If the IP address is localhost, set the similarity score to 2.0
        if ($ipAddress === '::1' || $ipAddress === '127.0.0.1') {
            $loginAttempt->setVerified(true);
            $similarityScore = 2.0;
        } else if ($this->isIpAllowed($ipAddress)) {
            $loginAttempt->setVerified(true);
            $similarityScore = 2.0;
        } else {
            $similarityScore = $this->calculateSimilarityScore($loginAttempt);
        }
        if ($this->isProxyOrVpn($ipAddress)) {
            $similarityScore = min($similarityScore, 0.2);
        }
        $loginAttempt->setSimilarityScore($similarityScore);

        if ($this->isSuspiciousAttempt($similarityScore) && !$this->findRecentVerifiedAttempt($user, $ipAddress, $userAgent)) {
            $loginAttempt->setVerified(false);
            $this->logger->debug('Suspicious login attempt, sending user approval email.');
            try {
                $this->sendApprovalEmail($loginAttempt);
            } catch (TransportExceptionInterface $e) {
                $newData = [
                    'status' => 'error',
                    'message' => 'Failed to send approval email. Please try again later.'
                ];
                $this->logger->error('Failed to send approval email: ' . $e->getMessage());
                $event->setData($newData);
                $event->stopPropagation();
            }

            $newData = [ // Prevents auto login
                'status' => 'error',
                'message' => 'Your login attempt is under verification. Please check your email for approval.'
            ]; // still returns 200, cant seem to override

            $event->setData($newData);
            $event->stopPropagation();
        } else {
            // Get the last RefreshToken for the user's email address
            $refreshToken = $this->entityManager->getRepository(RefreshToken::class)->findOneBy(
                ['username' => $user->getEmail()],
                ['valid' => 'DESC']
            );

            if ($refreshToken) {
                $loginAttempt->setRefreshToken($refreshToken);
            }
            $loginAttempt->setVerified(true);
        }

        $this->entityManager->persist($loginAttempt);
        $this->entityManager->flush();
    }


    /**
     * Listen to login failure event from Symfony
     * @param LoginFailureEvent $event
     * @throws RandomException
     */
    #[AsEventListener(event: 'Symfony\Component\Security\Http\Event\LoginFailureEvent')]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if (!$this->enabled) {
            return;
        }

        if ($event->getPassport() === null || $event->getPassport()->getUser() === null) {
            return; // Check if the passport is null, otherwise frontend has error when refreshing token
        }

        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

        $loginAttempt = new LoginAttempt();
        $loginAttempt->setUserAgent($userAgent);
        $loginAttempt->setIpAddress($ipAddress);
        $loginAttempt->setUser($event->getPassport()->getUser());
        $loginAttempt->setIpDetails($this->fetchIpDetails($ipAddress));
        $loginAttempt->setSuccessful(false);
        $loginAttempt->setTimestamp(new \DateTime());
        $loginAttempt->setUniqueId($this->generateUniqueId());

        $similarityScore = $this->calculateSimilarityScore($loginAttempt);
        $loginAttempt->setSimilarityScore($similarityScore);

        if ($this->isSuspiciousAttempt($similarityScore)) {
            $loginAttempt->setVerified(false);
            $this->logger->debug('Suspicious login attempt on failure, sending user notification email.');
            try {
                $this->sendFailureNotificationEmail($loginAttempt);
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('Failed to send notification email: ' . $e->getMessage());
            }
        }

        $this->entityManager->persist($loginAttempt);
        $this->entityManager->flush();
    }

    /**
     * Fetch IP details using ipinfo.io API
     * @param string $ipAddress
     * @return array
     */
    private function fetchIpDetails(string $ipAddress): array
    {
        if ($this->isIpAllowed($ipAddress)) {
            return ['location' => 'allowed_list'];
        }

        if (empty($ipAddress) || $ipAddress === 'unknown') {
            return ['location' => 'unknown'];
        }

        $url = 'https://ipinfo.io/' . $ipAddress . '?token=' . $_ENV['IPINFO_API_KEY'];
        $response = file_get_contents($url);
        return json_decode($response, true);
    }

    public function isIpAllowed(string $ipOrHostname): bool
    {
        // Resolve hostname to IP address if necessary
        if (filter_var($ipOrHostname, FILTER_VALIDATE_IP) === false) {
            if ($ipOrHostname === 'localhost') {
                return true;
            }
            $ipOrHostname = gethostbyname($ipOrHostname);
        }

        foreach ($this->allowList as $cidr) {
            if ($this->cidrMatch($ipOrHostname, $cidr)) {
                return true;
            }
        }
        return false;
    }

    private function cidrMatch(string $ip, string $cidr): bool
    {
        $parts = explode('/', $cidr);
        if (count($parts) !== 2) {
            return false; // Invalid CIDR notation
        }

        list($subnet, $mask) = $parts;
        $mask = (int) $mask;

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if ($mask < 0 || $mask > 32) {
                return false; // Invalid mask for IPv4
            }
            $ip = ip2long($ip);
            $subnet = ip2long($subnet);
            $mask = ~((1 << (32 - $mask)) - 1);
            return ($ip & $mask) === ($subnet & $mask);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            if ($mask < 0 || $mask > 128) {
                return false; // Invalid mask for IPv6
            }
            $ip = inet_pton($ip);
            $subnet = inet_pton($subnet);
            $mask = str_repeat(chr(0xff), $mask / 8) . str_repeat(chr(0), 16 - $mask / 8);
            return ($ip & $mask) === ($subnet & $mask);
        }

        return false;
    }

    /**
     * Check if the login attempt is suspicious based on threshold and similarity score
     * @param float $similarityScore
     * @return bool
     */
    private function isSuspiciousAttempt(float $similarityScore) : bool {
        $threshold = 0.6; // similarity threshold
        return $similarityScore < $threshold; // If the similarity score is less than threshold, it is suspicious
    }

    private function isProxyOrVpn(string $ipAddress): bool
    {
        if ($ipAddress === '' || $ipAddress === 'unknown' || $this->isIpAllowed($ipAddress)) {
            return false;
        }

        $details = $this->fetchIpDetails($ipAddress);

        $privacy = $details['privacy'] ?? null;
        if (is_array($privacy)) {
            foreach (['vpn', 'proxy', 'tor', 'relay', 'hosting'] as $flag) {
                if (($privacy[$flag] ?? false) === true) {
                    return true;
                }
            }
        }

        foreach (['org', 'hostname'] as $field) {
            $value = strtolower((string) ($details[$field] ?? ''));
            if ($value !== '' && (str_contains($value, 'vpn') || str_contains($value, 'proxy') || str_contains($value, 'tor'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Calculate similarity score between new attempt and a previous attempt
     * @param LoginAttempt $newAttempt
     * @param LoginAttempt $previousAttempt
     * @return float
     */
    private function calculateSimilarity(LoginAttempt $newAttempt, LoginAttempt $previousAttempt): float
    {
        $score = 0;
        $maxScore = 10; // Using 10 as base for easier percentage calculation

        // User Agent - Important but not as critical as IP
        // Weight: 2/10
        if ($this->isSimilarUserAgent($newAttempt->getUserAgent(), $previousAttempt->getUserAgent())) {
            $score += 2;
        }

        // IP Address - Most critical identifier
        // Weight: 3/10
        if ($newAttempt->getIpAddress() === $previousAttempt->getIpAddress()) {
            $score += 3;
        }

        // Location details
        $newDetails = $newAttempt->getIpDetails();
        $previousDetails = $previousAttempt->getIpDetails();

        if (!isset($newDetails['city']) || !isset($previousDetails['city'])) {
            return 0.0;
        }

        // Geographic hierarchy - progressively weighted
        // Total weight: 2/10
        if ($newDetails['country'] === $previousDetails['country']) {
            $score += 0.8;
            if ($newDetails['region'] === $previousDetails['region']) {
                $score += 0.6;
                if ($newDetails['city'] === $previousDetails['city']) {
                    $score += 0.6;
                }
            }
        }

        // ISP/Organization - moderately important
        // Weight: 1.5/10
        if ($newDetails['org'] === $previousDetails['org']) {
            $score += 1.5;
        }

        // Physical distance - moderately important
        // Weight: 1.5/10
        $distance = $this->calculateHaversineDistance($newDetails['loc'], $previousDetails['loc']);
        if ($distance < 50) { // threshold distance in kilometers
            $score += 1.5;
        }

        return $score / $maxScore;
    }

    /**
     * Calculates total similarity score between new attempt and previous attempts
     * @param LoginAttempt $newAttempt
     * @return float
     */
    private function calculateSimilarityScore(LoginAttempt $newAttempt): float
    {
        $score = 0; // base

        $user = $newAttempt->getUser();
        if ($user === null) {
            return $score;
        }
        $previousAttempts = $user->getLoginAttempts();

        foreach ($previousAttempts as $attempt) {
            if ($attempt->getUniqueId() === $newAttempt->getUniqueId()) {
                continue; // Skip comparing with itself
            }
//            if ($attempt->getIpAddress() !== $newAttempt->getIpAddress()) {
//                continue;
//            }
            if ($this->isIpAllowed($attempt->getIpAddress())) {
                continue; // No need to check allowed IPs
            }
            if (isset($attempt->getIpDetails()['location']) && $attempt->getIpDetails()['location'] === 'localhost') {
                continue; // No need to check localhost IPs
            }
            if (!isset($attempt->getIpDetails()['city'])) {
                continue; // Most likely an error if not set
            }
            if (!$attempt->isVerified() && !$attempt->isSuccessful()) {
                continue; // Don't compare with unverified or unsuccesful attempts
            }
            $score = max($score, $this->calculateSimilarity($newAttempt, $attempt));
        }

        return $score;
    }

    /**
     * Check if user agent strings are similar using Levenshtein distance and component matching
     * @param string $userAgent1
     * @param string $userAgent2
     * @return bool
     */
    private function isSimilarUserAgent(string $userAgent1, string $userAgent2): bool
    {
        // Exact match
        if ($userAgent1 === $userAgent2) {
            return true;
        }

        // Extract and compare browser/OS components for better similarity detection
        $components1 = $this->extractUserAgentComponents($userAgent1);
        $components2 = $this->extractUserAgentComponents($userAgent2);

        // If we can extract components, compare them
        if (!empty($components1) && !empty($components2)) {
            $matchCount = 0;
            $totalComponents = count($components1);

            foreach ($components1 as $key => $value) {
                if (isset($components2[$key]) && $components2[$key] === $value) {
                    $matchCount++;
                }
            }

            // If browser and OS match, consider them similar
            if ($matchCount >= 2) {
                return true;
            }
        }

        // Fall back to Levenshtein distance with configurable threshold
        return $this->calculateLevenshteinDistance($userAgent1, $userAgent2) < $this->userAgentSimilarityThreshold;
    }

    /**
     * Extract key components from user agent string
     * @param string $userAgent
     * @return array
     */
    private function extractUserAgentComponents(string $userAgent): array
    {
        $components = [];

        // Detect browser
        if (preg_match('/Chrome\/(\d+)/', $userAgent, $matches)) {
            $components['browser'] = 'Chrome';
            $components['browser_major'] = $matches[1];
        } elseif (preg_match('/Firefox\/(\d+)/', $userAgent, $matches)) {
            $components['browser'] = 'Firefox';
            $components['browser_major'] = $matches[1];
        } elseif (preg_match('/Safari\/(\d+)/', $userAgent, $matches) && !str_contains($userAgent, 'Chrome')) {
            $components['browser'] = 'Safari';
            $components['browser_major'] = $matches[1];
        } elseif (preg_match('/Edge\/(\d+)/', $userAgent, $matches)) {
            $components['browser'] = 'Edge';
            $components['browser_major'] = $matches[1];
        }

        // Detect OS
        if (str_contains($userAgent, 'Windows')) {
            $components['os'] = 'Windows';
        } elseif (str_contains($userAgent, 'Mac OS')) {
            $components['os'] = 'MacOS';
        } elseif (str_contains($userAgent, 'Linux')) {
            $components['os'] = 'Linux';
        } elseif (str_contains($userAgent, 'Android')) {
            $components['os'] = 'Android';
        } elseif (str_contains($userAgent, 'iOS') || str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad')) {
            $components['os'] = 'iOS';
        }

        // Detect if mobile
        $components['mobile'] = preg_match('/Mobile|Android|iPhone|iPad/', $userAgent) ? true : false;

        return $components;
    }

    /**
     * Calculate Levenshtein distance between two strings
     * @param string $str1
     * @param string $str2
     * @return int
     */
    private function calculateLevenshteinDistance(string $str1, string $str2): int
    {
        $len1 = strlen($str1);
        $len2 = strlen($str2);

        // matrix for levenstein
        $matrix = [];
        // initalise matrix
        for ($i = 0; $i <= $len1; $i++) {
            $matrix[$i][0] = $i;
        }
        for ($j = 0; $j <= $len2; $j++) {
            $matrix[0][$j] = $j;
        }

        // Fill matrix
        for ($i = 1; $i <= $len1; $i++) {
            for ($j = 1; $j <= $len2; $j++) {
                $cost = ($str1[$i - 1] === $str2[$j - 1]) ? 0 : 1;

                $matrix[$i][$j] = min(
                    $matrix[$i - 1][$j] + 1,          // deletion
                    $matrix[$i][$j - 1] + 1,          // insertion
                    $matrix[$i - 1][$j - 1] + $cost   // substitution
                );
            }
        }
//        $this->logger->debug('Levenshtein distance: ' . $matrix[$len1][$len2] . ' for ' . $str1 . ' and ' . $str2);
        return $matrix[$len1][$len2];
    }

    /**
     * Calculate Haversine distance between two locations
     * @param string $loc1
     * @param string $loc2
     * @return float
     */
    private function calculateHaversineDistance(string $loc1, string $loc2): float
    {
        list($lat1, $lon1) = explode(',', $loc1); // Get lat longs from strings
        list($lat2, $lon2) = explode(',', $loc2);

        $earthRadius = 6371; // radius of earth in km

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

//        $this->logger->alert('Haversine distance: ' . $earthRadius * $c . ' for ' . $loc1 . ' and ' . $loc2);
        return $earthRadius * $c; // return distance between the 2 points in km
    }

    private function findRecentVerifiedAttempt(User $user, string $userAgent, string $ipAddress): ?LoginAttempt
    {
        $attempt = $this->entityManager->getRepository(LoginAttempt::class)->findRecentVerifiedAttempt($user, $ipAddress, $userAgent);
        if ($attempt) {
            $this->logger->alert('Found recent verified attempt for user: ' . $user->getEmail());
            return $attempt;
        }

        $this->logger->alert('No recent verified attempt found for user: ' . $user->getEmail());
        return null;
    }

    public function getRecommendedAction(float $score): array
    {
        return match(true) {
            $score >= 0.8 => [
                'action' => 'allow',
                'measures' => ['log_login']
            ],
            $score >= 0.6 => [
                'action' => 'allow',
                'measures' => ['log_login', 'send_notification']
            ],
            $score >= 0.4 => [
                'action' => 'challenge',
                'measures' => ['require_2fa', 'send_notification', 'log_suspicious']
            ],
            default => [
                'action' => 'block',
                'measures' => ['require_identity_verification', 'log_suspicious', 'alert_admin']
            ]
        };
    }

    /**
     * Send user an email to approve the login attempt
     * @param LoginAttempt $loginAttempt
     * @throws TransportExceptionInterface
     */
    private function sendApprovalEmail(LoginAttempt $loginAttempt): void
    {
        $user = $loginAttempt->getUser();
        if ($user === null) {
            $this->logger->error('User not found for login attempt: ' . $loginAttempt->getUniqueId());
            return;
        }
        $approvalUrl = $_ENV['VUE_APP_URL'] . '/login/approval/?verify=' . $loginAttempt->getUniqueId();

        $email = (new TemplatedEmail())
            ->from('calid@zmit.uk')
            ->to($user->getEmail())
            ->subject('Approve Your Login Attempt')
            ->htmlTemplate('email/login_approval.html.twig')
            ->context([
                'user' => $user,
                'approvalUrl' => $approvalUrl,
                'ipAddress' => $loginAttempt->getIpAddress(),
                'ipDetails' => $loginAttempt->getIpDetails(),
                'userAgent' => $loginAttempt->getUserAgent(),
                'timestamp' => $loginAttempt->getTimestamp(),
            ]);

        $this->mailer->send($email);
    }

    /**
     * Send user an email notification about failed login attempt
     * @param LoginAttempt $loginAttempt
     * @throws TransportExceptionInterface
     */
    private function sendFailureNotificationEmail(LoginAttempt $loginAttempt): void
    {
        $user = $loginAttempt->getUser();
        if ($user === null) {
            $this->logger->error('User not found for login attempt: ' . $loginAttempt->getUniqueId());
            return;
        }
        $accountUrl = $_ENV['VUE_APP_URL'] . '/account';

        $email = (new TemplatedEmail())
            ->from('calid@zmit.uk')
            ->to($user->getEmail())
            ->subject('Failed Login Attempt Notification')
            ->htmlTemplate('email/login_failure_notification.html.twig')
            ->context([
                'user' => $user,
                'accountUrl' => $accountUrl,
                'ipAddress' => $loginAttempt->getIpAddress(),
                'ipDetails' => $loginAttempt->getIpDetails(),
                'userAgent' => $loginAttempt->getUserAgent(),
                'timestamp' => $loginAttempt->getTimestamp(),
            ]);

        $this->mailer->send($email);
    }

    /**
     * Generate a unique id for the login attempt URL
     * @return String
     * @throws \Random\RandomException
     */
    private function generateUniqueId() : String {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $length = 12;
        $randomId = '';
        for ($i = 0; $i < $length; $i++) {
            $randomId .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return $randomId;
    }


}
