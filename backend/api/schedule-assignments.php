<?php
/**
 * JeepNi Driver-Jeepney Scheduling API
 * Manages driver-jeepney assignments with dispatch scheduling
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$schedules_file = __DIR__ . '/../../data/schedule-assignments.json';

// Ensure data directory exists
$data_dir = dirname($schedules_file);
if (!is_dir($data_dir)) {
    mkdir($data_dir, 0755, true);
}

// Initialize schedule file if it doesn't exist with real driver data
if (!file_exists($schedules_file)) {
    // Load real drivers from the database using the admin API
    $real_drivers = [];
    
    // Try to get drivers from admin-users.php API
    $admin_users_response = @file_get_contents('http://localhost:5000/backend/api/admin-users.php');
    if ($admin_users_response) {
        $admin_data = json_decode($admin_users_response, true);
        if ($admin_data && isset($admin_data['drivers']) && is_array($admin_data['drivers'])) {
            $real_drivers = $admin_data['drivers'];
        }
    }
    
    // Fallback to local file if API doesn't work
    if (empty($real_drivers)) {
        $users_file = __DIR__ . '/../../data/users.json';
        if (file_exists($users_file)) {
            $users_content = file_get_contents($users_file);
            $users_data = json_decode($users_content, true);
            
            if ($users_data && isset($users_data['users'])) {
                $real_drivers = array_filter($users_data['users'], function($user) {
                    return isset($user['role']) && $user['role'] === 'driver';
                });
            }
        }
    }
    
    $sample_schedules = [];
    
    // Create sample schedules using real drivers if available
    if (!empty($real_drivers)) {
        $sample_schedules = array_map(function($driver, $index) {
            $jeepney_prefixes = ['JNI-', 'DAG-', 'BON-'];
            $dispatch_times = ['06:00', '07:00', '08:00', '05:30', '09:00'];
            $return_times = ['18:00', '19:00', '20:00', '17:30', '21:00'];
            $statuses = ['scheduled', 'completed', 'scheduled'];
            
            return [
                'id' => uniqid(),
                'driver_id' => $driver['email'] ?? $driver['user_id'] ?? $driver['id'] ?? 'unknown',
                'driver_name' => $driver['full_name'] ?? $driver['name'] ?? 'Unknown Driver',
                'driver_code' => $driver['driver_code'] ?? '',
                'driver_phone' => $driver['contact_number'] ?? $driver['phone'] ?? '',
                'driver_route' => ucfirst($driver['route'] ?? 'Binloc'),
                'contact_details' => '',
                'jeepney_id' => $jeepney_prefixes[$index % 3] . str_pad($index + 1, 3, '0', STR_PAD_LEFT),
                'jeepney_route' => ucfirst($driver['route'] ?? 'Binloc'),
                'jeepney_capacity' => (string)(16 + ($index % 5)),
                'dispatch_date' => date('Y-m-d'),
                'dispatch_time' => $dispatch_times[$index % 5],
                'return_time' => $return_times[$index % 5],
                'status' => $statuses[$index % 3],
                'notes' => $index % 2 === 0 ? 'Regular shift assignment' : '',
                'created_at' => date('Y-m-d H:i:s')
            ];
        }, array_values($real_drivers), array_keys($real_drivers));
    }
    
    file_put_contents($schedules_file, json_encode($sample_schedules, JSON_PRETTY_PRINT));
}

function loadSchedules() {
    global $schedules_file;
    if (!file_exists($schedules_file)) {
        return [];
    }
    
    $content = file_get_contents($schedules_file);
    return json_decode($content, true) ?: [];
}

function saveSchedules($schedules) {
    global $schedules_file;
    return file_put_contents($schedules_file, json_encode($schedules, JSON_PRETTY_PRINT)) !== false;
}

try {
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            $schedules = loadSchedules();
            
            // Sort by dispatch date and time
            usort($schedules, function($a, $b) {
                $dateCompare = strcmp($a['dispatch_date'], $b['dispatch_date']);
                if ($dateCompare === 0) {
                    return strcmp($a['dispatch_time'], $b['dispatch_time']);
                }
                return $dateCompare;
            });
            
            echo json_encode([
                'success' => true,
                'schedules' => $schedules,
                'total' => count($schedules)
            ]);
            break;

        case 'POST':
            $schedules = loadSchedules();
            
            $new_schedule = [
                'id' => uniqid(),
                'driver_id' => $_POST['driver_id'] ?? '',
                'driver_name' => $_POST['driver_name'] ?? '',
                'driver_code' => $_POST['driver_code'] ?? '',
                'driver_phone' => $_POST['driver_phone'] ?? '',
                'driver_route' => $_POST['driver_route'] ?? '',
                'contact_details' => $_POST['contact_details'] ?? '',
                'jeepney_id' => $_POST['jeepney_id'] ?? '',
                'jeepney_route' => $_POST['jeepney_route'] ?? '',
                'jeepney_capacity' => $_POST['jeepney_capacity'] ?? '',
                'dispatch_date' => $_POST['dispatch_date'] ?? '',
                'dispatch_time' => $_POST['dispatch_time'] ?? '',
                'return_time' => $_POST['return_time'] ?? '',
                'status' => $_POST['status'] ?? 'scheduled',
                'notes' => $_POST['notes'] ?? '',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            // Validate required fields
            $required_fields = ['driver_id', 'driver_name', 'jeepney_id', 'jeepney_route', 'dispatch_date', 'dispatch_time'];
            foreach ($required_fields as $field) {
                if (empty($new_schedule[$field])) {
                    echo json_encode([
                        'success' => false,
                        'message' => "Required field missing: $field"
                    ]);
                    exit;
                }
            }
            
            $schedules[] = $new_schedule;
            
            if (saveSchedules($schedules)) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Schedule assignment created successfully',
                    'schedule_id' => $new_schedule['id']
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'Failed to save schedule assignment'
                ]);
            }
            break;

        case 'PUT':
            $input = [];
            parse_str(file_get_contents("php://input"), $input);
            $schedules = loadSchedules();
            
            $schedule_id = $input['id'] ?? '';
            if (empty($schedule_id)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Schedule ID is required'
                ]);
                exit;
            }
            
            $schedule_index = -1;
            foreach ($schedules as $index => $schedule) {
                if ($schedule['id'] === $schedule_id) {
                    $schedule_index = $index;
                    break;
                }
            }
            
            if ($schedule_index === -1) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Schedule assignment not found'
                ]);
                exit;
            }
            
            // Update the schedule
            $schedules[$schedule_index]['driver_id'] = isset($input['driver_id']) ? $input['driver_id'] : $schedules[$schedule_index]['driver_id'];
            $schedules[$schedule_index]['driver_name'] = isset($input['driver_name']) ? $input['driver_name'] : $schedules[$schedule_index]['driver_name'];
            $schedules[$schedule_index]['driver_code'] = isset($input['driver_code']) ? $input['driver_code'] : $schedules[$schedule_index]['driver_code'];
            $schedules[$schedule_index]['driver_phone'] = isset($input['driver_phone']) ? $input['driver_phone'] : $schedules[$schedule_index]['driver_phone'];
            $schedules[$schedule_index]['driver_route'] = isset($input['driver_route']) ? $input['driver_route'] : $schedules[$schedule_index]['driver_route'];
            $schedules[$schedule_index]['contact_details'] = isset($input['contact_details']) ? $input['contact_details'] : $schedules[$schedule_index]['contact_details'];
            $schedules[$schedule_index]['jeepney_id'] = isset($input['jeepney_id']) ? $input['jeepney_id'] : $schedules[$schedule_index]['jeepney_id'];
            $schedules[$schedule_index]['jeepney_route'] = isset($input['jeepney_route']) ? $input['jeepney_route'] : $schedules[$schedule_index]['jeepney_route'];
            $schedules[$schedule_index]['jeepney_capacity'] = isset($input['jeepney_capacity']) ? $input['jeepney_capacity'] : $schedules[$schedule_index]['jeepney_capacity'];
            $schedules[$schedule_index]['dispatch_date'] = isset($input['dispatch_date']) ? $input['dispatch_date'] : $schedules[$schedule_index]['dispatch_date'];
            $schedules[$schedule_index]['dispatch_time'] = isset($input['dispatch_time']) ? $input['dispatch_time'] : $schedules[$schedule_index]['dispatch_time'];
            $schedules[$schedule_index]['return_time'] = isset($input['return_time']) ? $input['return_time'] : $schedules[$schedule_index]['return_time'];
            $schedules[$schedule_index]['status'] = isset($input['status']) ? $input['status'] : $schedules[$schedule_index]['status'];
            $schedules[$schedule_index]['notes'] = isset($input['notes']) ? $input['notes'] : $schedules[$schedule_index]['notes'];
            $schedules[$schedule_index]['updated_at'] = date('Y-m-d H:i:s');
            
            if (saveSchedules($schedules)) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Schedule assignment updated successfully'
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'Failed to update schedule assignment'
                ]);
            }
            break;

        case 'DELETE':
            $schedule_id = $_GET['id'] ?? '';
            if (empty($schedule_id)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Schedule ID is required'
                ]);
                exit;
            }
            
            $schedules = loadSchedules();
            $schedules = array_filter($schedules, function($schedule) use ($schedule_id) {
                return $schedule['id'] !== $schedule_id;
            });
            
            if (saveSchedules(array_values($schedules))) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Schedule assignment deleted successfully'
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'Failed to delete schedule assignment'
                ]);
            }
            break;

        default:
            echo json_encode([
                'success' => false,
                'message' => 'Method not allowed'
            ]);
            break;
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}
?>