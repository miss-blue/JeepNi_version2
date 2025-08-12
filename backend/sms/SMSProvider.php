<?php
/**
 * JeepNi SMS Provider System
 * Multi-carrier SMS integration for Philippine networks
 * Supports Globe, Smart, and Twilio with intelligent routing
 */

require_once __DIR__ . '/../config/database.php';

class SMSProvider {
    private $db;
    private $config;
    
    // Philippine network prefixes
    private $globePrefixes = ['0905', '0906', '0915', '0916', '0917', '0926', '0927', '0935', '0936', '0937', '0994', '0995', '0996', '0997'];
    private $smartPrefixes = ['0908', '0909', '0910', '0912', '0918', '0919', '0920', '0921', '0928', '0929', '0930', '0938', '0939', '0946', '0947', '0948', '0949', '0950', '0951', '0998', '0999'];
    private $sunPrefixes = ['0922', '0923', '0924', '0925', '0931', '0932', '0933', '0934', '0940', '0941', '0942', '0943'];
    
    public function __construct() {
        $this->db = getDB();
        $this->loadConfig();
    }
    
    private function loadConfig() {
        $this->config = [
            'globe' => [
                'api_url' => 'https://devapi.globelabs.com.ph/smsmessaging/v1/outbound',
                'app_id' => $_ENV['GLOBE_APP_ID'] ?? getenv('GLOBE_APP_ID'),
                'app_secret' => $_ENV['GLOBE_APP_SECRET'] ?? getenv('GLOBE_APP_SECRET'),
                'short_code' => $_ENV['GLOBE_SHORT_CODE'] ?? getenv('GLOBE_SHORT_CODE') ?? '21581234'
            ],
            'smart' => [
                'api_url' => 'https://api.smart.com.ph/messaging/v1/outbound',
                'app_id' => $_ENV['SMART_APP_ID'] ?? getenv('SMART_APP_ID'),
                'app_secret' => $_ENV['SMART_APP_SECRET'] ?? getenv('SMART_APP_SECRET'),
                'short_code' => $_ENV['SMART_SHORT_CODE'] ?? getenv('SMART_SHORT_CODE') ?? '29290123'
            ],
            'semaphore' => [
                'api_url' => 'https://semaphore.co/api/v4/messages',
                'api_key' => $_ENV['SEMAPHORE_API_KEY'] ?? getenv('SEMAPHORE_API_KEY'),
                'sender_name' => 'JeepNi'
            ],
            'twilio' => [
                'account_sid' => $_ENV['TWILIO_ACCOUNT_SID'] ?? getenv('TWILIO_ACCOUNT_SID'),
                'auth_token' => $_ENV['TWILIO_AUTH_TOKEN'] ?? getenv('TWILIO_AUTH_TOKEN'),
                'phone_number' => $_ENV['TWILIO_PHONE_NUMBER'] ?? getenv('TWILIO_PHONE_NUMBER')
            ]
        ];
    }
    
    /**
     * Send SMS with intelligent carrier routing
     */
    public function sendSMS($phoneNumber, $message, $options = []) {
        try {
            // Normalize phone number
            $normalizedNumber = $this->normalizePhoneNumber($phoneNumber);
            
            // Detect carrier
            $carrier = $this->detectCarrier($normalizedNumber);
            
            // Log SMS attempt
            $smsId = $this->logSMSAttempt($normalizedNumber, $message, $carrier);
            
            // Send via appropriate carrier
            $result = $this->sendViaCarrier($carrier, $normalizedNumber, $message, $options);
            
            // Update SMS log with result
            $this->updateSMSResult($smsId, $result);
            
            return [
                'success' => $result['success'],
                'message_id' => $smsId,
                'carrier' => $carrier,
                'response' => $result
            ];
            
        } catch (Exception $e) {
            error_log("SMS sending failed: " . $e->getMessage());
            
            // Try fallback provider (Semaphore or Twilio)
            return $this->sendViaFallback($phoneNumber, $message, $e->getMessage());
        }
    }
    
    /**
     * Normalize Philippine phone numbers
     */
    public function normalizePhoneNumber($phoneNumber) {
        // Remove all non-numeric characters except +
        $cleaned = preg_replace('/[^0-9+]/', '', $phoneNumber);
        
        // Remove + if present for processing
        $cleaned = str_replace('+', '', $cleaned);
        
        // Convert to standard format
        if (strlen($cleaned) == 10 && substr($cleaned, 0, 1) == '9') {
            // 9XXXXXXXXX -> +639XXXXXXXXX
            $cleaned = '63' . $cleaned;
        } elseif (strlen($cleaned) == 11 && substr($cleaned, 0, 2) == '09') {
            // 09XXXXXXXXX -> +639XXXXXXXXX
            $cleaned = '63' . substr($cleaned, 1);
        } elseif (strlen($cleaned) == 12 && substr($cleaned, 0, 2) == '63') {
            // 639XXXXXXXXX -> +639XXXXXXXXX
            // Already in correct format, keep as is
        }
        
        return '+' . $cleaned;
    }
    
    /**
     * Detect carrier based on phone number prefix
     */
    public function detectCarrier($phoneNumber) {
        // Normalize first
        $normalized = $this->normalizePhoneNumber($phoneNumber);
        
        // Extract prefix (first 4 digits after +63)
        if (substr($normalized, 0, 3) !== '+63' || strlen($normalized) !== 13) {
            return 'semaphore'; // Default to multi-carrier
        }
        
        $prefix = substr($normalized, 3, 4);
        
        if (in_array($prefix, $this->globePrefixes)) {
            return 'globe';
        } elseif (in_array($prefix, $this->smartPrefixes)) {
            return 'smart';
        } elseif (in_array($prefix, $this->sunPrefixes)) {
            return 'smart'; // Sun is now part of Smart
        } else {
            // Unknown carrier, use Semaphore (multi-carrier)
            return 'semaphore';
        }
    }
    
    /**
     * Send SMS via specific carrier
     */
    private function sendViaCarrier($carrier, $phoneNumber, $message, $options = []) {
        switch ($carrier) {
            case 'globe':
                return $this->sendGlobeSMS($phoneNumber, $message, $options);
            case 'smart':
                return $this->sendSmartSMS($phoneNumber, $message, $options);
            case 'semaphore':
                return $this->sendSemaphoreSMS($phoneNumber, $message, $options);
            case 'twilio':
                return $this->sendTwilioSMS($phoneNumber, $message, $options);
            default:
                return $this->sendSemaphoreSMS($phoneNumber, $message, $options);
        }
    }
    
    /**
     * Globe Labs SMS API
     */
    private function sendGlobeSMS($phoneNumber, $message, $options = []) {
        if (empty($this->config['globe']['app_id']) || empty($this->config['globe']['app_secret'])) {
            throw new Exception("Globe API credentials not configured");
        }
        
        $url = $this->config['globe']['api_url'] . '/' . $this->config['globe']['short_code'] . '/requests';
        
        $data = [
            'outboundSMSMessageRequest' => [
                'clientCorrelator' => uniqid('jeepni_'),
                'senderAddress' => $this->config['globe']['short_code'],
                'outboundSMSTextMessage' => [
                    'message' => $message
                ],
                'address' => [$phoneNumber]
            ]
        ];
        
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->config['globe']['app_secret']
        ];
        
        return $this->sendHTTPRequest($url, $data, $headers);
    }
    
    /**
     * Smart Communications SMS API
     */
    private function sendSmartSMS($phoneNumber, $message, $options = []) {
        if (empty($this->config['smart']['app_id']) || empty($this->config['smart']['app_secret'])) {
            throw new Exception("Smart API credentials not configured");
        }
        
        $url = $this->config['smart']['api_url'];
        
        $data = [
            'app_id' => $this->config['smart']['app_id'],
            'app_secret' => $this->config['smart']['app_secret'],
            'to' => $phoneNumber,
            'message' => $message,
            'from' => $this->config['smart']['short_code']
        ];
        
        $headers = [
            'Content-Type: application/json'
        ];
        
        return $this->sendHTTPRequest($url, $data, $headers);
    }
    
    /**
     * Semaphore SMS Gateway (Multi-carrier)
     */
    private function sendSemaphoreSMS($phoneNumber, $message, $options = []) {
        if (empty($this->config['semaphore']['api_key'])) {
            throw new Exception("Semaphore API key not configured");
        }
        
        $url = $this->config['semaphore']['api_url'];
        
        $data = [
            'apikey' => $this->config['semaphore']['api_key'],
            'number' => $phoneNumber,
            'message' => $message,
            'sendername' => $this->config['semaphore']['sender_name']
        ];
        
        $headers = [
            'Content-Type: application/json'
        ];
        
        return $this->sendHTTPRequest($url, $data, $headers);
    }
    
    /**
     * Twilio SMS (International fallback)
     */
    private function sendTwilioSMS($phoneNumber, $message, $options = []) {
        if (empty($this->config['twilio']['account_sid']) || empty($this->config['twilio']['auth_token'])) {
            throw new Exception("Twilio credentials not configured");
        }
        
        $url = "https://api.twilio.com/2010-04-01/Accounts/" . $this->config['twilio']['account_sid'] . "/Messages.json";
        
        $data = [
            'From' => $this->config['twilio']['phone_number'],
            'To' => $phoneNumber,
            'Body' => $message
        ];
        
        $headers = [
            'Authorization: Basic ' . base64_encode($this->config['twilio']['account_sid'] . ':' . $this->config['twilio']['auth_token']),
            'Content-Type: application/x-www-form-urlencoded'
        ];
        
        return $this->sendHTTPRequest($url, $data, $headers, 'POST', true);
    }
    
    /**
     * Send HTTP request to SMS API
     */
    private function sendHTTPRequest($url, $data, $headers, $method = 'POST', $formData = false) {
        $ch = curl_init();
        
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => false, // For development only
            CURLOPT_CUSTOMREQUEST => $method
        ]);
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            
            if ($formData) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception("CURL Error: " . $error);
        }
        
        $responseData = json_decode($response, true);
        
        return [
            'success' => $httpCode >= 200 && $httpCode < 300,
            'http_code' => $httpCode,
            'response' => $responseData,
            'raw_response' => $response
        ];
    }
    
    /**
     * Fallback SMS sending
     */
    private function sendViaFallback($phoneNumber, $message, $originalError) {
        try {
            // Try Semaphore first (multi-carrier)
            if (!empty($this->config['semaphore']['api_key'])) {
                $result = $this->sendSemaphoreSMS($phoneNumber, $message);
                if ($result['success']) {
                    return [
                        'success' => true,
                        'carrier' => 'semaphore_fallback',
                        'original_error' => $originalError,
                        'response' => $result
                    ];
                }
            }
            
            // Try Twilio as last resort
            if (!empty($this->config['twilio']['account_sid'])) {
                $result = $this->sendTwilioSMS($phoneNumber, $message);
                if ($result['success']) {
                    return [
                        'success' => true,
                        'carrier' => 'twilio_fallback',
                        'original_error' => $originalError,
                        'response' => $result
                    ];
                }
            }
            
            return [
                'success' => false,
                'error' => 'All SMS providers failed',
                'original_error' => $originalError
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'original_error' => $originalError
            ];
        }
    }
    
    /**
     * Log SMS attempt to database
     */
    private function logSMSAttempt($phoneNumber, $message, $carrier) {
        try {
            $sql = "INSERT INTO sms_logs (phone_number, message, carrier, status, created_at) 
                    VALUES (?, ?, ?, 'pending', CURRENT_TIMESTAMP) RETURNING id";
            
            $stmt = $this->db->getConnection()->prepare($sql);
            $stmt->execute([$phoneNumber, $message, $carrier]);
            $result = $stmt->fetch();
            
            return $result['id'];
            
        } catch (Exception $e) {
            error_log("SMS logging failed: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Update SMS result in database
     */
    private function updateSMSResult($smsId, $result) {
        if (!$smsId) return;
        
        try {
            $sql = "UPDATE sms_logs SET 
                    status = ?, 
                    response = ?, 
                    sent_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?";
            
            $status = $result['success'] ? 'sent' : 'failed';
            $response = json_encode($result);
            
            $stmt = $this->db->getConnection()->prepare($sql);
            $stmt->execute([$status, $response, $smsId]);
            
        } catch (Exception $e) {
            error_log("SMS result update failed: " . $e->getMessage());
        }
    }
    
    /**
     * Get SMS delivery status
     */
    public function getSMSStatus($messageId) {
        try {
            $sql = "SELECT * FROM sms_logs WHERE id = ?";
            $stmt = $this->db->getConnection()->prepare($sql);
            $stmt->execute([$messageId]);
            
            return $stmt->fetch();
            
        } catch (Exception $e) {
            error_log("SMS status check failed: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Send bulk SMS
     */
    public function sendBulkSMS($recipients, $message, $options = []) {
        $results = [];
        $batchSize = $options['batch_size'] ?? 100;
        $delay = $options['delay'] ?? 1; // seconds between batches
        
        $batches = array_chunk($recipients, $batchSize);
        
        foreach ($batches as $batch) {
            foreach ($batch as $phoneNumber) {
                $results[] = $this->sendSMS($phoneNumber, $message, $options);
            }
            
            if (count($batches) > 1) {
                sleep($delay);
            }
        }
        
        return $results;
    }
    
    /**
     * Validate Philippine phone number
     */
    public function validatePhoneNumber($phoneNumber) {
        $normalized = $this->normalizePhoneNumber($phoneNumber);
        
        // Check if it's a valid Philippine number format
        if (!preg_match('/^\+639\d{9}$/', $normalized)) {
            return false;
        }
        
        // Get prefix and check against known carriers (first 3 digits after +63)
        $prefix = substr($normalized, 3, 3);
        
        // Define comprehensive list of Philippine prefixes (3 digits)
        $validPrefixes = [
            // Globe prefixes
            '905', '906', '915', '916', '917', '926', '927', '935', '936', '937', '994', '999',
            // Smart prefixes  
            '907', '908', '909', '910', '912', '918', '919', '920', '921', '928', '929', '939', '946', '947', '989', '992', '998',
            // Sun/TNT prefixes
            '922', '923', '924', '925', '930', '931', '932', '933', '934', '940', '941', '942', '943', '944', '973', '974'
        ];
        
        return in_array($prefix, $validPrefixes);
    }
}
?>