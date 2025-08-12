<?php
/**
 * JeepNi CSV Export Generator
 * Generates CSV files for trips, users, and other data exports
 */

require_once __DIR__ . '/../config/firebase-admin.php';

class CSVGenerator {
    
    /**
     * Generate CSV content for trips data
     */
    public function generateTripsCSV($trips) {
        if (empty($trips)) {
            return "No trip data available\n";
        }
        
        // Get headers from first trip
        $headers = array_keys($trips[0]);
        
        // Start CSV content
        $csv = '';
        
        // Add UTF-8 BOM for proper Excel encoding
        $csv .= "\xEF\xBB\xBF";
        
        // Add headers
        $csv .= $this->formatCSVRow($headers);
        
        // Add data rows
        foreach ($trips as $trip) {
            $csv .= $this->formatCSVRow(array_values($trip));
        }
        
        return $csv;
    }
    
    /**
     * Generate CSV content for users data
     */
    public function generateUsersCSV($users) {
        if (empty($users)) {
            return "No user data available\n";
        }
        
        // Get headers from first user
        $headers = array_keys($users[0]);
        
        // Start CSV content
        $csv = '';
        
        // Add UTF-8 BOM
        $csv .= "\xEF\xBB\xBF";
        
        // Add headers
        $csv .= $this->formatCSVRow($headers);
        
        // Add data rows
        foreach ($users as $user) {
            $csv .= $this->formatCSVRow(array_values($user));
        }
        
        return $csv;
    }
    
    /**
     * Generate CSV content for analytics data
     */
    public function generateAnalyticsCSV($analytics) {
        $csv = '';
        
        // Add UTF-8 BOM
        $csv .= "\xEF\xBB\xBF";
        
        // Analytics Summary Section
        $csv .= "JeepNi Analytics Report\n";
        $csv .= "Generated on: " . date('Y-m-d H:i:s') . "\n";
        $csv .= "Date Range: " . ($analytics['dateRange'] ?? 'N/A') . " days\n\n";
        
        // Summary Statistics
        $csv .= "Summary Statistics\n";
        $csv .= "Metric,Value\n";
        
        if (isset($analytics['summary'])) {
            foreach ($analytics['summary'] as $key => $value) {
                $csv .= $this->escapeCSVValue(ucwords(str_replace('_', ' ', $key))) . ',';
                $csv .= $this->escapeCSVValue($value) . "\n";
            }
        }
        
        $csv .= "\n";
        
        // Trip Statistics
        if (isset($analytics['trips'])) {
            $csv .= "Trip Statistics\n";
            $csv .= "Metric,Value\n";
            
            foreach ($analytics['trips'] as $key => $value) {
                $csv .= $this->escapeCSVValue(ucwords(str_replace('_', ' ', $key))) . ',';
                $csv .= $this->escapeCSVValue($value) . "\n";
            }
            
            $csv .= "\n";
        }
        
        // User Statistics
        if (isset($analytics['users'])) {
            $csv .= "User Statistics\n";
            $csv .= "Metric,Value\n";
            
            foreach ($analytics['users'] as $key => $value) {
                $csv .= $this->escapeCSVValue(ucwords(str_replace('_', ' ', $key))) . ',';
                $csv .= $this->escapeCSVValue($value) . "\n";
            }
            
            $csv .= "\n";
        }
        
        // Route Statistics
        if (isset($analytics['routes']) && !empty($analytics['routes'])) {
            $csv .= "Route Statistics\n";
            $csv .= "Route,Trip Count,Completed Trips,Total Earnings,Average Duration\n";
            
            foreach ($analytics['routes'] as $route => $stats) {
                $avgDuration = isset($stats['averageDuration']) ? 
                    $this->formatDuration($stats['averageDuration']) : 'N/A';
                
                $csv .= $this->escapeCSVValue(ucfirst($route)) . ',';
                $csv .= $this->escapeCSVValue($stats['count']) . ',';
                $csv .= $this->escapeCSVValue($stats['completed']) . ',';
                $csv .= $this->escapeCSVValue(number_format($stats['totalEarnings'], 2)) . ',';
                $csv .= $this->escapeCSVValue($avgDuration) . "\n";
            }
            
            $csv .= "\n";
        }
        
        // Daily Statistics
        if (isset($analytics['daily']) && !empty($analytics['daily'])) {
            $csv .= "Daily Trip Distribution\n";
            $csv .= "Date,Trip Count\n";
            
            ksort($analytics['daily']); // Sort by date
            
            foreach ($analytics['daily'] as $date => $count) {
                $csv .= $this->escapeCSVValue($date) . ',';
                $csv .= $this->escapeCSVValue($count) . "\n";
            }
        }
        
        return $csv;
    }
    
    /**
     * Generate CSV for route-specific report
     */
    public function generateRouteReportCSV($routeReport) {
        $csv = '';
        
        // Add UTF-8 BOM
        $csv .= "\xEF\xBB\xBF";
        
        // Header
        $csv .= "JeepNi Route Report - " . $routeReport['routeName'] . "\n";
        $csv .= "Generated on: " . date('Y-m-d H:i:s') . "\n";
        $csv .= "Date Range: " . $routeReport['dateRange'] . " days\n\n";
        
        // Route Statistics
        $csv .= "Route Statistics\n";
        $csv .= "Metric,Value\n";
        
        foreach ($routeReport['statistics'] as $key => $value) {
            if ($key === 'peakHours') {
                $csv .= $this->escapeCSVValue('Peak Hours') . ',';
                $csv .= $this->escapeCSVValue(implode('; ', $value)) . "\n";
            } else {
                $displayKey = ucwords(str_replace('_', ' ', $key));
                $displayValue = is_numeric($value) ? number_format($value, 2) : $value;
                
                $csv .= $this->escapeCSVValue($displayKey) . ',';
                $csv .= $this->escapeCSVValue($displayValue) . "\n";
            }
        }
        
        $csv .= "\n";
        
        // Driver Performance
        if (!empty($routeReport['drivers'])) {
            $csv .= "Driver Performance\n";
            $csv .= "Driver Name,Total Trips,Completed Trips,Total Earnings\n";
            
            foreach ($routeReport['drivers'] as $driverId => $driverStats) {
                $csv .= $this->escapeCSVValue($driverStats['driverName']) . ',';
                $csv .= $this->escapeCSVValue($driverStats['trips']) . ',';
                $csv .= $this->escapeCSVValue($driverStats['completedTrips']) . ',';
                $csv .= $this->escapeCSVValue(number_format($driverStats['totalEarnings'], 2)) . "\n";
            }
            
            $csv .= "\n";
        }
        
        // Daily Distribution
        if (!empty($routeReport['dailyStats'])) {
            $csv .= "Daily Trip Distribution\n";
            $csv .= "Date,Trip Count\n";
            
            ksort($routeReport['dailyStats']);
            
            foreach ($routeReport['dailyStats'] as $date => $count) {
                $csv .= $this->escapeCSVValue($date) . ',';
                $csv .= $this->escapeCSVValue($count) . "\n";
            }
            
            $csv .= "\n";
        }
        
        // Hourly Distribution
        if (!empty($routeReport['hourlyStats'])) {
            $csv .= "Hourly Trip Distribution\n";
            $csv .= "Hour,Trip Count\n";
            
            for ($hour = 0; $hour < 24; $hour++) {
                $count = $routeReport['hourlyStats'][$hour] ?? 0;
                $timeRange = sprintf('%02d:00 - %02d:59', $hour, $hour);
                
                $csv .= $this->escapeCSVValue($timeRange) . ',';
                $csv .= $this->escapeCSVValue($count) . "\n";
            }
        }
        
        return $csv;
    }
    
    /**
     * Generate CSV for driver performance report
     */
    public function generateDriverPerformanceCSV($drivers) {
        if (empty($drivers)) {
            return "No driver data available\n";
        }
        
        $csv = '';
        
        // Add UTF-8 BOM
        $csv .= "\xEF\xBB\xBF";
        
        // Header
        $csv .= "JeepNi Driver Performance Report\n";
        $csv .= "Generated on: " . date('Y-m-d H:i:s') . "\n\n";
        
        // Driver Performance Data
        $csv .= "Driver Performance Summary\n";
        $csv .= "Driver ID,Driver Name,Total Trips,Completed Trips,Active Trips,Cancelled Trips,";
        $csv .= "Total Earnings,Average Earnings per Trip,Total Duration,Average Duration,";
        $csv .= "Completion Rate,Last Active,Status\n";
        
        foreach ($drivers as $driver) {
            $completionRate = $driver['totalTrips'] > 0 ? 
                ($driver['completedTrips'] / $driver['totalTrips']) * 100 : 0;
            
            $avgEarnings = $driver['completedTrips'] > 0 ? 
                $driver['totalEarnings'] / $driver['completedTrips'] : 0;
            
            $avgDuration = $driver['completedTrips'] > 0 ? 
                $driver['totalDuration'] / $driver['completedTrips'] : 0;
            
            $csv .= $this->escapeCSVValue($driver['driverId']) . ',';
            $csv .= $this->escapeCSVValue($driver['driverName']) . ',';
            $csv .= $this->escapeCSVValue($driver['totalTrips']) . ',';
            $csv .= $this->escapeCSVValue($driver['completedTrips']) . ',';
            $csv .= $this->escapeCSVValue($driver['activeTrips'] ?? 0) . ',';
            $csv .= $this->escapeCSVValue($driver['cancelledTrips'] ?? 0) . ',';
            $csv .= $this->escapeCSVValue(number_format($driver['totalEarnings'], 2)) . ',';
            $csv .= $this->escapeCSVValue(number_format($avgEarnings, 2)) . ',';
            $csv .= $this->escapeCSVValue($this->formatDuration($driver['totalDuration'])) . ',';
            $csv .= $this->escapeCSVValue($this->formatDuration($avgDuration)) . ',';
            $csv .= $this->escapeCSVValue(number_format($completionRate, 1) . '%') . ',';
            $csv .= $this->escapeCSVValue($driver['lastActive'] ?? 'N/A') . ',';
            $csv .= $this->escapeCSVValue($driver['status'] ?? 'Unknown') . "\n";
        }
        
        return $csv;
    }
    
    /**
     * Generate CSV for location tracking data
     */
    public function generateLocationTrackingCSV($locations) {
        if (empty($locations)) {
            return "No location data available\n";
        }
        
        $csv = '';
        
        // Add UTF-8 BOM
        $csv .= "\xEF\xBB\xBF";
        
        // Header
        $csv .= "JeepNi Location Tracking Export\n";
        $csv .= "Generated on: " . date('Y-m-d H:i:s') . "\n\n";
        
        // Location data
        $csv .= "User ID,User Name,User Type,Latitude,Longitude,Accuracy,";
        $csv .= "Route,Status,Timestamp,Formatted Time,Jeepney Number,Passengers Count\n";
        
        foreach ($locations as $userId => $location) {
            $csv .= $this->escapeCSVValue($userId) . ',';
            $csv .= $this->escapeCSVValue($location['userName'] ?? 'Unknown') . ',';
            $csv .= $this->escapeCSVValue($location['userType'] ?? 'Unknown') . ',';
            $csv .= $this->escapeCSVValue($location['latitude']) . ',';
            $csv .= $this->escapeCSVValue($location['longitude']) . ',';
            $csv .= $this->escapeCSVValue($location['accuracy'] ?? 0) . ',';
            $csv .= $this->escapeCSVValue($location['route'] ?? 'N/A') . ',';
            $csv .= $this->escapeCSVValue($location['status'] ?? 'N/A') . ',';
            $csv .= $this->escapeCSVValue($location['timestamp']) . ',';
            $csv .= $this->escapeCSVValue(FirebaseConfig::formatTimestamp($location['timestamp'])) . ',';
            $csv .= $this->escapeCSVValue($location['jeepneyNumber'] ?? 'N/A') . ',';
            $csv .= $this->escapeCSVValue($location['passengersCount'] ?? 0) . "\n";
        }
        
        return $csv;
    }
    
    /**
     * Format a CSV row with proper escaping
     */
    private function formatCSVRow($data) {
        $escaped = array_map([$this, 'escapeCSVValue'], $data);
        return implode(',', $escaped) . "\n";
    }
    
    /**
     * Escape CSV value properly
     */
    private function escapeCSVValue($value) {
        // Convert to string
        $value = (string)$value;
        
        // If the value contains comma, newline, or double quote, wrap in quotes
        if (strpos($value, ',') !== false || 
            strpos($value, "\n") !== false || 
            strpos($value, '"') !== false ||
            strpos($value, "\r") !== false) {
            
            // Escape double quotes by doubling them
            $value = str_replace('"', '""', $value);
            
            // Wrap in double quotes
            $value = '"' . $value . '"';
        }
        
        return $value;
    }
    
    /**
     * Format duration from milliseconds to HH:MM:SS
     */
    private function formatDuration($milliseconds) {
        if (!is_numeric($milliseconds) || $milliseconds <= 0) {
            return '00:00:00';
        }
        
        $seconds = floor($milliseconds / 1000);
        $minutes = floor($seconds / 60);
        $hours = floor($minutes / 60);
        
        $seconds = $seconds % 60;
        $minutes = $minutes % 60;
        
        return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    }
    
    /**
     * Create CSV download headers
     */
    public static function setDownloadHeaders($filename) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
    
    /**
     * Generate generic CSV from array data
     */
    public function generateGenericCSV($data, $title = '') {
        if (empty($data)) {
            return "No data available\n";
        }
        
        $csv = '';
        
        // Add UTF-8 BOM
        $csv .= "\xEF\xBB\xBF";
        
        // Add title if provided
        if (!empty($title)) {
            $csv .= $title . "\n";
            $csv .= "Generated on: " . date('Y-m-d H:i:s') . "\n\n";
        }
        
        // If data is associative array (key-value pairs)
        if (!is_numeric(array_keys($data)[0])) {
            $csv .= "Key,Value\n";
            foreach ($data as $key => $value) {
                $csv .= $this->escapeCSVValue($key) . ',';
                $csv .= $this->escapeCSVValue(is_array($value) ? json_encode($value) : $value) . "\n";
            }
        } else {
            // If data is indexed array of arrays/objects
            if (is_array($data[0]) || is_object($data[0])) {
                $firstRow = (array)$data[0];
                $headers = array_keys($firstRow);
                
                // Add headers
                $csv .= $this->formatCSVRow($headers);
                
                // Add data rows
                foreach ($data as $row) {
                    $rowArray = (array)$row;
                    $csv .= $this->formatCSVRow(array_values($rowArray));
                }
            } else {
                // Simple array of values
                $csv .= "Value\n";
                foreach ($data as $value) {
                    $csv .= $this->escapeCSVValue($value) . "\n";
                }
            }
        }
        
        return $csv;
    }
    
    /**
     * Validate CSV data before generation
     */
    public function validateData($data) {
        if (!is_array($data)) {
            throw new InvalidArgumentException('Data must be an array');
        }
        
        if (empty($data)) {
            throw new InvalidArgumentException('Data array cannot be empty');
        }
        
        return true;
    }
}

?>
