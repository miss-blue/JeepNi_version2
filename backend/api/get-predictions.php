<?php
/**
 * JeepNi Predictions API Endpoint
 * Integrates Python ML prediction system with admin dashboard
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Get prediction parameters
    $stop_name = $_GET['stop'] ?? '7 Eleven Bonuan';
    $hours_ahead = intval($_GET['hours'] ?? 24);
    $prediction_type = $_GET['type'] ?? 'current'; // 'current' or 'peak_hours'
    
    // Execute Python prediction script
    $python_script = __DIR__ . '/../../prediction/peak_hours_prediction.py';
    $prediction_cmd = "cd " . dirname($python_script) . " && python3 -c \"
from peak_hours_prediction import PeakHoursPrediction
from datetime import datetime, timedelta
import json

try:
    predictor = PeakHoursPrediction()
    
    if '$prediction_type' == 'peak_hours':
        # Get peak hours for next day
        predictions = predictor.predict_peak_hours()
        result = {
            'success': True,
            'type': 'peak_hours',
            'predictions': predictions,
            'generated_at': datetime.now().isoformat()
        }
    else:
        # Get current prediction for specific stop
        current_prediction = predictor.predict_jeepni_demand(datetime.now(), '$stop_name')
        
        # Also get predictions for next few hours
        hourly_predictions = []
        for i in range(1, $hours_ahead + 1):
            future_time = datetime.now() + timedelta(hours=i)
            pred = predictor.predict_jeepni_demand(future_time, '$stop_name')
            hourly_predictions.append(pred)
        
        result = {
            'success': True,
            'type': 'current_and_hourly',
            'current_prediction': current_prediction,
            'hourly_predictions': hourly_predictions,
            'stop_name': '$stop_name',
            'generated_at': datetime.now().isoformat()
        }
    
    print(json.dumps(result))
    
except Exception as e:
    error_result = {
        'success': False,
        'error': str(e),
        'message': 'Failed to generate predictions'
    }
    print(json.dumps(error_result))
\"";

    // Execute command and capture output
    $output = shell_exec($prediction_cmd . " 2>&1");
    
    if ($output === null) {
        throw new Exception('Failed to execute prediction script');
    }
    
    // Try to decode JSON output
    $prediction_data = json_decode(trim($output), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        // If JSON decode fails, return raw output for debugging
        echo json_encode([
            'success' => false,
            'error' => 'Invalid JSON response from prediction script',
            'raw_output' => $output,
            'json_error' => json_last_error_msg()
        ]);
        exit();
    }
    
    // Return the prediction data
    echo json_encode($prediction_data);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'message' => 'Server error occurred while generating predictions'
    ]);
}
?>