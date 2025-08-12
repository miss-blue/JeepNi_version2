<?php
/**
 * JeepNi Secure Predictions API
 * ML predictions with authentication, caching, and security
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../auth/secure-auth.php';

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    $auth = new SecureAuth();
    $db = getDB();

    // Authenticate user
    $token = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token = str_replace('Bearer ', '', $token);
    $user = $auth->validateSession($token);

    if (!$user) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Authentication required']);
        exit;
    }

    // Get prediction parameters
    $stop_name = $_GET['stop'] ?? '7 Eleven Bonuan';
    $prediction_type = $_GET['type'] ?? 'current';
    $date = $_GET['date'] ?? date('Y-m-d');

    // Check cache first
    if ($prediction_type === 'peak_hours') {
        $cached = $db->fetchAll("
            SELECT hour_of_day, predicted_passengers, confidence_score, 
                   is_peak_hour, prediction_message 
            FROM prediction_cache 
            WHERE stop_name = ? AND prediction_date = ?
            ORDER BY hour_of_day
        ", [$stop_name, $date]);

        if (count($cached) > 0) {
            echo json_encode([
                'success' => true,
                'type' => 'peak_hours',
                'predictions' => $cached,
                'stop_name' => $stop_name,
                'generated_at' => date('Y-m-d H:i:s'),
                'from_cache' => true
            ]);
            exit;
        }
    }

    // Generate new predictions if not cached
    $python_script = __DIR__ . '/../../prediction/peak_hours_prediction.py';
    $prediction_cmd = "cd " . dirname($python_script) . " && timeout 30 python3 -c \"
from peak_hours_prediction import PeakHoursPrediction
from datetime import datetime, timedelta
import json
import sys

try:
    predictor = PeakHoursPrediction()
    
    if '$prediction_type' == 'peak_hours':
        predictions = predictor.predict_peak_hours()
        result = {
            'success': True,
            'type': 'peak_hours',
            'predictions': predictions,
            'stop_name': '$stop_name',
            'generated_at': datetime.now().isoformat()
        }
    else:
        current_prediction = predictor.predict_jeepni_demand(datetime.now(), '$stop_name')
        result = {
            'success': True,
            'type': 'current',
            'prediction': current_prediction,
            'stop_name': '$stop_name',
            'generated_at': datetime.now().isoformat()
        }
    
    print(json.dumps(result))
    
except Exception as e:
    error_result = {
        'success': False,
        'error': str(e),
        'type': 'python_error'
    }
    print(json.dumps(error_result))
    sys.exit(1)
\"";

    $output = shell_exec($prediction_cmd);
    
    if (!$output) {
        throw new Exception('Prediction service unavailable');
    }

    $result = json_decode($output, true);
    
    if (!$result || !$result['success']) {
        throw new Exception($result['error'] ?? 'Prediction generation failed');
    }

    // Cache predictions if successful
    if ($prediction_type === 'peak_hours' && isset($result['predictions'])) {
        foreach ($result['predictions'] as $pred) {
            try {
                $db->query("
                    INSERT INTO prediction_cache 
                    (stop_name, prediction_date, hour_of_day, predicted_passengers, 
                     confidence_score, is_peak_hour, prediction_message, model_version)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON CONFLICT (stop_name, prediction_date, hour_of_day) 
                    DO UPDATE SET 
                        predicted_passengers = EXCLUDED.predicted_passengers,
                        confidence_score = EXCLUDED.confidence_score,
                        is_peak_hour = EXCLUDED.is_peak_hour,
                        prediction_message = EXCLUDED.prediction_message,
                        model_version = EXCLUDED.model_version
                ", [
                    $stop_name,
                    $date,
                    $pred['hour'],
                    $pred['predicted_passengers'],
                    $pred['confidence_score'],
                    $pred['is_peak'] ? 'true' : 'false',
                    $pred['message'],
                    'v1.0'
                ]);
            } catch (Exception $e) {
                // Continue even if caching fails
                error_log("Prediction caching error: " . $e->getMessage());
            }
        }
    }

    // Log API usage
    $db->query("
        INSERT INTO audit_logs (user_id, action, resource_type, new_values, ip_address)
        VALUES (?, 'prediction_request', 'predictions', ?, ?)
    ", [
        $user['id'],
        json_encode(['stop' => $stop_name, 'type' => $prediction_type]),
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);

    echo json_encode($result);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}
?>