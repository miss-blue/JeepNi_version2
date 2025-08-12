<?php
/**
 * JeepNi Reports API
 * Handles report generation, trip logs export, and analytics
 */

require_once __DIR__ . '/../config/firebase-admin.php';
require_once __DIR__ . '/../utils/pdf-generator.php';
require_once __DIR__ . '/../utils/csv-generator.php';

header('Content-Type: application/json');

try {
    $firebase = FirebaseConfig::getInstance();
    $database = $firebase->getDatabase();
    
    $method = $_SERVER['REQUEST_METHOD'];
    $data = FirebaseConfig::getRequestData();
    
    switch ($method) {
        case 'POST':
            handlePostRequest($firebase, $data);
            break;
        case 'GET':
            handleGetRequest($firebase);
            break;
        default:
            FirebaseConfig::sendError('Method not allowed', 405);
    }
    
} catch (Exception $e) {
    error_log("Reports API error: " . $e->getMessage());
    FirebaseConfig::sendError('Internal server error: ' . $e->getMessage(), 500);
}

function handlePostRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'export_trips':
            exportTrips($firebase, $data);
            break;
        case 'generate_analytics_report':
            generateAnalyticsReport($firebase, $data);
            break;
        case 'export_users':
            exportUsers($firebase, $data);
            break;
        case 'generate_route_report':
            generateRouteReport($firebase, $data);
            break;
        case 'export_driver_performance':
            exportDriverPerformance($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleGetRequest($firebase) {
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_analytics_data':
            getAnalyticsData($firebase);
            break;
        case 'get_route_statistics':
            getRouteStatistics($firebase);
            break;
        case 'get_driver_statistics':
            getDriverStatistics($firebase);
            break;
        case 'get_usage_statistics':
            getUsageStatistics($firebase);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

/**
 * Export trips data
 */
function exportTrips($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $format = $data['format'] ?? 'csv';
        $filters = $data['filters'] ?? [];
        
        $database = $firebase->getDatabase();
        $tripsSnapshot = $database->getReference('trips')->getSnapshot();
        
        $trips = [];
        if ($tripsSnapshot->exists()) {
            foreach ($tripsSnapshot->getValue() as $tripId => $tripData) {
                // Apply filters
                if (!empty($filters['dateFrom'])) {
                    $fromTime = strtotime($filters['dateFrom']) * 1000;
                    if ($tripData['startTime'] < $fromTime) continue;
                }
                
                if (!empty($filters['dateTo'])) {
                    $toTime = (strtotime($filters['dateTo']) + 86400) * 1000;
                    if ($tripData['startTime'] > $toTime) continue;
                }
                
                if (!empty($filters['route']) && $tripData['route'] !== $filters['route']) {
                    continue;
                }
                
                if (!empty($filters['driverId']) && $tripData['driverId'] !== $filters['driverId']) {
                    continue;
                }
                
                if (!empty($filters['status']) && $tripData['status'] !== $filters['status']) {
                    continue;
                }
                
                // Prepare trip data for export
                $exportTrip = [
                    'Trip ID' => substr($tripId, 0, 8) . '...',
                    'Driver Name' => $tripData['driverName'] ?? 'Unknown',
                    'Jeepney Number' => $tripData['jeepneyNumber'] ?? 'N/A',
                    'Route' => $tripData['routeName'] ?? $tripData['route'],
                    'Start Time' => FirebaseConfig::formatTimestamp($tripData['startTime']),
                    'End Time' => $tripData['endTime'] ? FirebaseConfig::formatTimestamp($tripData['endTime']) : 'Ongoing',
                    'Duration' => $tripData['duration'] ? formatDuration($tripData['duration']) : 'N/A',
                    'Status' => ucfirst($tripData['status']),
                    'Passengers Count' => $tripData['passengersCount'] ?? 0,
                    'Fare per Passenger' => $tripData['fare'] ?? 12.0,
                    'Total Earnings' => ($tripData['passengersCount'] ?? 0) * ($tripData['fare'] ?? 12.0)
                ];
                
                $trips[] = $exportTrip;
            }
        }
        
        // Sort by start time (newest first)
        usort($trips, function($a, $b) {
            return strcmp($b['Start Time'], $a['Start Time']);
        });
        
        $filename = 'jeepni_trips_' . date('Y-m-d_H-i-s');
        
        if ($format === 'pdf') {
            // Generate PDF
            $pdfGenerator = new PDFGenerator();
            $pdfPath = $pdfGenerator->generateTripsReport($trips, $filters, $filename);
            
            // Send PDF file
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
            header('Content-Length: ' . filesize($pdfPath));
            readfile($pdfPath);
            
            // Clean up temp file
            unlink($pdfPath);
            
        } else {
            // Generate CSV
            $csvGenerator = new CSVGenerator();
            $csvContent = $csvGenerator->generateTripsCSV($trips);
            
            // Send CSV file
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            echo $csvContent;
        }
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'export_trips', [
            'format' => $format,
            'recordCount' => count($trips),
            'filters' => $filters
        ]);
        
        exit();
        
    } catch (Exception $e) {
        error_log("Export trips error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to export trips data');
    }
}

/**
 * Generate analytics report
 */
function generateAnalyticsReport($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $reportType = $data['reportType'] ?? 'summary';
        $dateRange = $data['dateRange'] ?? 30; // days
        
        $cutoffTime = (time() - ($dateRange * 24 * 60 * 60)) * 1000;
        
        // Collect data
        $analytics = [
            'summary' => [],
            'trips' => [],
            'users' => [],
            'routes' => [],
            'generated' => time() * 1000,
            'dateRange' => $dateRange
        ];
        
        // Trip analytics
        $tripsSnapshot = $database->getReference('trips')->getSnapshot();
        if ($tripsSnapshot->exists()) {
            $totalTrips = 0;
            $completedTrips = 0;
            $activeTrips = 0;
            $cancelledTrips = 0;
            $totalDuration = 0;
            $totalEarnings = 0;
            $routeStats = [];
            $dailyStats = [];
            
            foreach ($tripsSnapshot->getValue() as $tripData) {
                if ($tripData['startTime'] < $cutoffTime) continue;
                
                $totalTrips++;
                
                switch ($tripData['status']) {
                    case 'completed':
                        $completedTrips++;
                        if ($tripData['duration']) {
                            $totalDuration += $tripData['duration'];
                        }
                        $totalEarnings += ($tripData['passengersCount'] ?? 0) * ($tripData['fare'] ?? 12.0);
                        break;
                    case 'active':
                        $activeTrips++;
                        break;
                    case 'cancelled':
                        $cancelledTrips++;
                        break;
                }
                
                // Route statistics
                $route = $tripData['route'];
                if (!isset($routeStats[$route])) {
                    $routeStats[$route] = [
                        'count' => 0,
                        'completed' => 0,
                        'totalEarnings' => 0,
                        'totalDuration' => 0
                    ];
                }
                $routeStats[$route]['count']++;
                if ($tripData['status'] === 'completed') {
                    $routeStats[$route]['completed']++;
                    $routeStats[$route]['totalEarnings'] += ($tripData['passengersCount'] ?? 0) * ($tripData['fare'] ?? 12.0);
                    if ($tripData['duration']) {
                        $routeStats[$route]['totalDuration'] += $tripData['duration'];
                    }
                }
                
                // Daily statistics
                $date = date('Y-m-d', $tripData['startTime'] / 1000);
                if (!isset($dailyStats[$date])) {
                    $dailyStats[$date] = 0;
                }
                $dailyStats[$date]++;
            }
            
            $analytics['trips'] = [
                'total' => $totalTrips,
                'completed' => $completedTrips,
                'active' => $activeTrips,
                'cancelled' => $cancelledTrips,
                'averageDuration' => $completedTrips > 0 ? $totalDuration / $completedTrips : 0,
                'totalEarnings' => $totalEarnings,
                'averageEarningsPerTrip' => $completedTrips > 0 ? $totalEarnings / $completedTrips : 0
            ];
            
            $analytics['routes'] = $routeStats;
            $analytics['daily'] = $dailyStats;
        }
        
        // User analytics
        $usersSnapshot = $database->getReference('users')->getSnapshot();
        if ($usersSnapshot->exists()) {
            $totalUsers = 0;
            $activeUsers = 0;
            $drivers = 0;
            $passengers = 0;
            $onlineUsers = 0;
            
            foreach ($usersSnapshot->getValue() as $userData) {
                $totalUsers++;
                
                if ($userData['lastActive'] > $cutoffTime) {
                    $activeUsers++;
                }
                
                if ($userData['isOnline'] ?? false) {
                    $onlineUsers++;
                }
                
                if ($userData['role'] === 'driver') {
                    $drivers++;
                } elseif ($userData['role'] === 'passenger') {
                    $passengers++;
                }
            }
            
            $analytics['users'] = [
                'total' => $totalUsers,
                'active' => $activeUsers,
                'online' => $onlineUsers,
                'drivers' => $drivers,
                'passengers' => $passengers
            ];
        }
        
        // Generate summary
        $analytics['summary'] = [
            'totalTrips' => $analytics['trips']['total'] ?? 0,
            'totalUsers' => $analytics['users']['total'] ?? 0,
            'totalEarnings' => $analytics['trips']['totalEarnings'] ?? 0,
            'averageTripsPerDay' => count($analytics['daily']) > 0 ? 
                array_sum($analytics['daily']) / count($analytics['daily']) : 0,
            'mostPopularRoute' => !empty($routeStats) ? 
                array_keys($routeStats, max($routeStats))[0] : 'N/A',
            'completionRate' => $analytics['trips']['total'] > 0 ? 
                ($analytics['trips']['completed'] / $analytics['trips']['total']) * 100 : 0
        ];
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'generate_analytics_report', [
            'reportType' => $reportType,
            'dateRange' => $dateRange
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'analytics' => $analytics,
            'message' => 'Analytics report generated successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Generate analytics report error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to generate analytics report');
    }
}

/**
 * Export users data
 */
function exportUsers($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $format = $data['format'] ?? 'csv';
        $userType = $data['userType'] ?? 'all'; // all, drivers, passengers
        
        $database = $firebase->getDatabase();
        $usersSnapshot = $database->getReference('users')->getSnapshot();
        
        $users = [];
        if ($usersSnapshot->exists()) {
            foreach ($usersSnapshot->getValue() as $userId => $userData) {
                // Filter by user type
                if ($userType !== 'all' && $userData['role'] !== $userType) {
                    continue;
                }
                
                $exportUser = [
                    'User ID' => substr($userId, 0, 8) . '...',
                    'Full Name' => $userData['fullName'],
                    'Email' => $userData['email'],
                    'Contact Number' => $userData['contactNumber'],
                    'Role' => ucfirst($userData['role']),
                    'Status' => ucfirst($userData['status'] ?? 'active'),
                    'Registration Date' => FirebaseConfig::formatTimestamp($userData['createdAt']),
                    'Last Active' => FirebaseConfig::formatTimestamp($userData['lastActive']),
                    'Is Online' => ($userData['isOnline'] ?? false) ? 'Yes' : 'No',
                    'Is Verified' => ($userData['isVerified'] ?? false) ? 'Yes' : 'No'
                ];
                
                // Add driver-specific fields
                if ($userData['role'] === 'driver') {
                    $exportUser['Jeepney Number'] = $userData['jeepneyNumber'] ?? 'N/A';
                    $exportUser['Assigned Route'] = $userData['routeAssigned'] ?? 'N/A';
                    $exportUser['Is On Duty'] = ($userData['isOnDuty'] ?? false) ? 'Yes' : 'No';
                    $exportUser['Total Trips'] = $userData['totalTrips'] ?? 0;
                }
                
                $users[] = $exportUser;
            }
        }
        
        $filename = 'jeepni_users_' . ($userType !== 'all' ? $userType . '_' : '') . date('Y-m-d_H-i-s');
        
        if ($format === 'pdf') {
            // Generate PDF
            $pdfGenerator = new PDFGenerator();
            $pdfPath = $pdfGenerator->generateUsersReport($users, $userType, $filename);
            
            // Send PDF file
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
            header('Content-Length: ' . filesize($pdfPath));
            readfile($pdfPath);
            
            // Clean up temp file
            unlink($pdfPath);
            
        } else {
            // Generate CSV
            $csvGenerator = new CSVGenerator();
            $csvContent = $csvGenerator->generateUsersCSV($users);
            
            // Send CSV file
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            echo $csvContent;
        }
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'export_users', [
            'format' => $format,
            'userType' => $userType,
            'recordCount' => count($users)
        ]);
        
        exit();
        
    } catch (Exception $e) {
        error_log("Export users error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to export users data');
    }
}

/**
 * Generate route report
 */
function generateRouteReport($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $route = $data['route'] ?? '';
        $dateRange = $data['dateRange'] ?? 30; // days
        
        if (empty($route)) {
            FirebaseConfig::sendError('Route is required');
        }
        
        $cutoffTime = (time() - ($dateRange * 24 * 60 * 60)) * 1000;
        
        // Collect route data
        $routeReport = [
            'route' => $route,
            'routeName' => FirebaseConfig::getRoutes()[$route]['displayName'] ?? $route,
            'dateRange' => $dateRange,
            'generated' => time() * 1000,
            'statistics' => [
                'totalTrips' => 0,
                'completedTrips' => 0,
                'averageDuration' => 0,
                'totalDuration' => 0,
                'totalEarnings' => 0,
                'averagePassengers' => 0,
                'peakHours' => [],
                'activeDrivers' => 0
            ],
            'drivers' => [],
            'dailyStats' => [],
            'hourlyStats' => []
        ];
        
        // Get trips for this route
        $tripsSnapshot = $database->getReference('trips')->getSnapshot();
        $tripDurations = [];
        $passengerCounts = [];
        $hourlyData = array_fill(0, 24, 0);
        $driverTrips = [];
        
        if ($tripsSnapshot->exists()) {
            foreach ($tripsSnapshot->getValue() as $tripData) {
                if ($tripData['route'] !== $route || $tripData['startTime'] < $cutoffTime) {
                    continue;
                }
                
                $routeReport['statistics']['totalTrips']++;
                
                if ($tripData['status'] === 'completed') {
                    $routeReport['statistics']['completedTrips']++;
                    
                    if ($tripData['duration']) {
                        $tripDurations[] = $tripData['duration'];
                        $routeReport['statistics']['totalDuration'] += $tripData['duration'];
                    }
                    
                    $passengers = $tripData['passengersCount'] ?? 0;
                    $passengerCounts[] = $passengers;
                    $routeReport['statistics']['totalEarnings'] += $passengers * ($tripData['fare'] ?? 12.0);
                }
                
                // Hourly statistics
                $hour = date('G', $tripData['startTime'] / 1000);
                $hourlyData[$hour]++;
                
                // Daily statistics
                $date = date('Y-m-d', $tripData['startTime'] / 1000);
                if (!isset($routeReport['dailyStats'][$date])) {
                    $routeReport['dailyStats'][$date] = 0;
                }
                $routeReport['dailyStats'][$date]++;
                
                // Driver statistics
                $driverId = $tripData['driverId'];
                if (!isset($driverTrips[$driverId])) {
                    $driverTrips[$driverId] = [
                        'driverName' => $tripData['driverName'],
                        'trips' => 0,
                        'completedTrips' => 0,
                        'totalEarnings' => 0
                    ];
                }
                $driverTrips[$driverId]['trips']++;
                
                if ($tripData['status'] === 'completed') {
                    $driverTrips[$driverId]['completedTrips']++;
                    $driverTrips[$driverId]['totalEarnings'] += 
                        ($tripData['passengersCount'] ?? 0) * ($tripData['fare'] ?? 12.0);
                }
            }
        }
        
        // Calculate averages
        if (!empty($tripDurations)) {
            $routeReport['statistics']['averageDuration'] = array_sum($tripDurations) / count($tripDurations);
        }
        
        if (!empty($passengerCounts)) {
            $routeReport['statistics']['averagePassengers'] = array_sum($passengerCounts) / count($passengerCounts);
        }
        
        // Find peak hours (top 3 hours with most trips)
        arsort($hourlyData);
        $peakHours = array_slice(array_keys($hourlyData), 0, 3);
        $routeReport['statistics']['peakHours'] = array_map(function($hour) {
            return sprintf('%02d:00 - %02d:59', $hour, $hour);
        }, $peakHours);
        
        $routeReport['statistics']['activeDrivers'] = count($driverTrips);
        $routeReport['drivers'] = $driverTrips;
        $routeReport['hourlyStats'] = $hourlyData;
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'generate_route_report', [
            'route' => $route,
            'dateRange' => $dateRange
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'routeReport' => $routeReport,
            'message' => 'Route report generated successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Generate route report error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to generate route report');
    }
}

/**
 * Get analytics data
 */
function getAnalyticsData($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $days = intval($_GET['days'] ?? 7);
        
        $cutoffTime = (time() - ($days * 24 * 60 * 60)) * 1000;
        
        $analytics = [
            'totalTrips' => 0,
            'completedTrips' => 0,
            'activeTrips' => 0,
            'totalUsers' => 0,
            'onlineUsers' => 0,
            'totalEarnings' => 0,
            'dailyTrips' => [],
            'routeDistribution' => [],
            'hourlyPattern' => array_fill(0, 24, 0)
        ];
        
        // Trip analytics
        $tripsSnapshot = $database->getReference('trips')->getSnapshot();
        if ($tripsSnapshot->exists()) {
            foreach ($tripsSnapshot->getValue() as $tripData) {
                if ($tripData['startTime'] >= $cutoffTime) {
                    $analytics['totalTrips']++;
                    
                    if ($tripData['status'] === 'completed') {
                        $analytics['completedTrips']++;
                        $analytics['totalEarnings'] += 
                            ($tripData['passengersCount'] ?? 0) * ($tripData['fare'] ?? 12.0);
                    } elseif ($tripData['status'] === 'active') {
                        $analytics['activeTrips']++;
                    }
                    
                    // Daily distribution
                    $date = date('Y-m-d', $tripData['startTime'] / 1000);
                    if (!isset($analytics['dailyTrips'][$date])) {
                        $analytics['dailyTrips'][$date] = 0;
                    }
                    $analytics['dailyTrips'][$date]++;
                    
                    // Route distribution
                    $route = $tripData['route'];
                    if (!isset($analytics['routeDistribution'][$route])) {
                        $analytics['routeDistribution'][$route] = 0;
                    }
                    $analytics['routeDistribution'][$route]++;
                    
                    // Hourly pattern
                    $hour = date('G', $tripData['startTime'] / 1000);
                    $analytics['hourlyPattern'][$hour]++;
                }
            }
        }
        
        // User analytics
        $usersSnapshot = $database->getReference('users')->getSnapshot();
        if ($usersSnapshot->exists()) {
            foreach ($usersSnapshot->getValue() as $userData) {
                $analytics['totalUsers']++;
                if ($userData['isOnline'] ?? false) {
                    $analytics['onlineUsers']++;
                }
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'analytics' => $analytics,
            'period' => $days . ' days'
        ]);
        
    } catch (Exception $e) {
        error_log("Get analytics data error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get analytics data');
    }
}

/**
 * Format duration from milliseconds
 */
function formatDuration($milliseconds) {
    $seconds = floor($milliseconds / 1000);
    $minutes = floor($seconds / 60);
    $hours = floor($minutes / 60);
    
    $seconds = $seconds % 60;
    $minutes = $minutes % 60;
    
    return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
}

?>
