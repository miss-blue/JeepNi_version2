<?php
/**
 * JeepNi PDF Report Generator
 * Generates PDF reports for trips, users, and analytics using TCPDF
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../config/firebase-admin.php';

class PDFGenerator {
    private $tcpdf;
    
    public function __construct() {
        // Initialize TCPDF with custom settings
        $this->tcpdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $this->tcpdf->setCreator('JeepNi Transport System');
        $this->tcpdf->setAuthor('JeepNi Admin');
        $this->tcpdf->setTitle('JeepNi Report');
        
        // Set margins
        $this->tcpdf->setMargins(15, 20, 15);
        $this->tcpdf->setHeaderMargin(10);
        $this->tcpdf->setFooterMargin(10);
        
        // Set auto page breaks
        $this->tcpdf->setAutoPageBreak(TRUE, 20);
        
        // Set font
        $this->tcpdf->setFont('helvetica', '', 10);
        
        // Remove default header/footer
        $this->tcpdf->setPrintHeader(false);
        $this->tcpdf->setPrintFooter(false);
    }
    
    /**
     * Generate trips report PDF
     */
    public function generateTripsReport($trips, $filters, $filename) {
        try {
            $this->tcpdf->AddPage();
            
            // Add custom header
            $this->addReportHeader('Trip Logs Report', $filters);
            
            // Add summary statistics
            $this->addTripsSummary($trips);
            
            // Add trips table
            $this->addTripsTable($trips);
            
            // Add footer
            $this->addReportFooter();
            
            // Save to temporary file
            $tempPath = sys_get_temp_dir() . '/' . $filename . '.pdf';
            $this->tcpdf->Output($tempPath, 'F');
            
            return $tempPath;
            
        } catch (Exception $e) {
            error_log("PDF generation error: " . $e->getMessage());
            throw new Exception("Failed to generate PDF report: " . $e->getMessage());
        }
    }
    
    /**
     * Generate users report PDF
     */
    public function generateUsersReport($users, $userType, $filename) {
        try {
            $this->tcpdf->AddPage();
            
            // Add custom header
            $filters = ['userType' => $userType];
            $this->addReportHeader('Users Report', $filters);
            
            // Add user statistics
            $this->addUsersSummary($users, $userType);
            
            // Add users table
            $this->addUsersTable($users);
            
            // Add footer
            $this->addReportFooter();
            
            // Save to temporary file
            $tempPath = sys_get_temp_dir() . '/' . $filename . '.pdf';
            $this->tcpdf->Output($tempPath, 'F');
            
            return $tempPath;
            
        } catch (Exception $e) {
            error_log("PDF generation error: " . $e->getMessage());
            throw new Exception("Failed to generate PDF report: " . $e->getMessage());
        }
    }
    
    /**
     * Generate analytics report PDF
     */
    public function generateAnalyticsReport($analytics, $filename) {
        try {
            $this->tcpdf->AddPage();
            
            // Add custom header
            $this->addReportHeader('Analytics Report', []);
            
            // Add analytics sections
            $this->addAnalyticsSummary($analytics);
            $this->addAnalyticsCharts($analytics);
            
            // Add footer
            $this->addReportFooter();
            
            // Save to temporary file
            $tempPath = sys_get_temp_dir() . '/' . $filename . '.pdf';
            $this->tcpdf->Output($tempPath, 'F');
            
            return $tempPath;
            
        } catch (Exception $e) {
            error_log("PDF generation error: " . $e->getMessage());
            throw new Exception("Failed to generate PDF report: " . $e->getMessage());
        }
    }
    
    /**
     * Add report header with JeepNi branding
     */
    private function addReportHeader($title, $filters) {
        // JeepNi Logo and Title
        $this->tcpdf->SetFont('helvetica', 'B', 20);
        $this->tcpdf->SetTextColor(65, 105, 225); // JeepNi Blue
        $this->tcpdf->Cell(0, 15, 'JeepNi Transport System', 0, 1, 'C');
        
        $this->tcpdf->SetFont('helvetica', '', 12);
        $this->tcpdf->SetTextColor(108, 117, 125); // Gray
        $this->tcpdf->Cell(0, 8, 'Bonuan, Dagupan City', 0, 1, 'C');
        
        $this->tcpdf->Ln(5);
        
        // Report Title
        $this->tcpdf->SetFont('helvetica', 'B', 16);
        $this->tcpdf->SetTextColor(33, 37, 41); // Dark
        $this->tcpdf->Cell(0, 10, $title, 0, 1, 'C');
        
        // Generation Date
        $this->tcpdf->SetFont('helvetica', '', 10);
        $this->tcpdf->SetTextColor(108, 117, 125);
        $this->tcpdf->Cell(0, 6, 'Generated on: ' . date('F j, Y g:i A'), 0, 1, 'C');
        
        // Filters (if any)
        if (!empty($filters)) {
            $this->tcpdf->Ln(3);
            $this->tcpdf->SetFont('helvetica', 'B', 10);
            $this->tcpdf->Cell(0, 6, 'Filters Applied:', 0, 1, 'L');
            $this->tcpdf->SetFont('helvetica', '', 9);
            
            foreach ($filters as $key => $value) {
                if (!empty($value)) {
                    $this->tcpdf->Cell(0, 5, '• ' . ucfirst($key) . ': ' . $value, 0, 1, 'L');
                }
            }
        }
        
        $this->tcpdf->Ln(8);
        
        // Add separator line
        $this->tcpdf->SetDrawColor(220, 220, 220);
        $this->tcpdf->Line(15, $this->tcpdf->GetY(), 195, $this->tcpdf->GetY());
        $this->tcpdf->Ln(5);
    }
    
    /**
     * Add trips summary section
     */
    private function addTripsSummary($trips) {
        $this->tcpdf->SetFont('helvetica', 'B', 12);
        $this->tcpdf->SetTextColor(33, 37, 41);
        $this->tcpdf->Cell(0, 8, 'Summary Statistics', 0, 1, 'L');
        
        $totalTrips = count($trips);
        $completedTrips = count(array_filter($trips, function($trip) {
            return $trip['Status'] === 'Completed';
        }));
        $totalEarnings = array_sum(array_column($trips, 'Total Earnings'));
        
        $this->tcpdf->SetFont('helvetica', '', 10);
        $this->tcpdf->SetTextColor(73, 80, 87);
        
        // Create summary boxes
        $boxWidth = 45;
        $boxHeight = 20;
        
        // Total Trips
        $this->tcpdf->SetFillColor(65, 105, 225, 20);
        $this->tcpdf->Rect($this->tcpdf->GetX(), $this->tcpdf->GetY(), $boxWidth, $boxHeight, 'F');
        $this->tcpdf->SetFont('helvetica', 'B', 14);
        $this->tcpdf->Cell($boxWidth, 10, $totalTrips, 0, 0, 'C');
        $this->tcpdf->SetXY($this->tcpdf->GetX() - $boxWidth, $this->tcpdf->GetY() + 10);
        $this->tcpdf->SetFont('helvetica', '', 8);
        $this->tcpdf->Cell($boxWidth, 5, 'Total Trips', 0, 0, 'C');
        
        // Completed Trips
        $this->tcpdf->SetXY($this->tcpdf->GetX() + 5, $this->tcpdf->GetY() - 10);
        $this->tcpdf->SetFillColor(40, 167, 69, 20);
        $this->tcpdf->Rect($this->tcpdf->GetX(), $this->tcpdf->GetY(), $boxWidth, $boxHeight, 'F');
        $this->tcpdf->SetFont('helvetica', 'B', 14);
        $this->tcpdf->Cell($boxWidth, 10, $completedTrips, 0, 0, 'C');
        $this->tcpdf->SetXY($this->tcpdf->GetX() - $boxWidth, $this->tcpdf->GetY() + 10);
        $this->tcpdf->SetFont('helvetica', '', 8);
        $this->tcpdf->Cell($boxWidth, 5, 'Completed', 0, 0, 'C');
        
        // Total Earnings
        $this->tcpdf->SetXY($this->tcpdf->GetX() + 5, $this->tcpdf->GetY() - 10);
        $this->tcpdf->SetFillColor(255, 193, 7, 20);
        $this->tcpdf->Rect($this->tcpdf->GetX(), $this->tcpdf->GetY(), $boxWidth, $boxHeight, 'F');
        $this->tcpdf->SetFont('helvetica', 'B', 12);
        $this->tcpdf->Cell($boxWidth, 10, '₱' . number_format($totalEarnings, 2), 0, 0, 'C');
        $this->tcpdf->SetXY($this->tcpdf->GetX() - $boxWidth, $this->tcpdf->GetY() + 10);
        $this->tcpdf->SetFont('helvetica', '', 8);
        $this->tcpdf->Cell($boxWidth, 5, 'Total Earnings', 0, 0, 'C');
        
        // Completion Rate
        $completionRate = $totalTrips > 0 ? ($completedTrips / $totalTrips) * 100 : 0;
        $this->tcpdf->SetXY($this->tcpdf->GetX() + 5, $this->tcpdf->GetY() - 10);
        $this->tcpdf->SetFillColor(220, 53, 69, 20);
        $this->tcpdf->Rect($this->tcpdf->GetX(), $this->tcpdf->GetY(), $boxWidth, $boxHeight, 'F');
        $this->tcpdf->SetFont('helvetica', 'B', 14);
        $this->tcpdf->Cell($boxWidth, 10, number_format($completionRate, 1) . '%', 0, 0, 'C');
        $this->tcpdf->SetXY($this->tcpdf->GetX() - $boxWidth, $this->tcpdf->GetY() + 10);
        $this->tcpdf->SetFont('helvetica', '', 8);
        $this->tcpdf->Cell($boxWidth, 5, 'Completion Rate', 0, 1, 'C');
        
        $this->tcpdf->Ln(10);
    }
    
    /**
     * Add trips table
     */
    private function addTripsTable($trips) {
        $this->tcpdf->SetFont('helvetica', 'B', 12);
        $this->tcpdf->SetTextColor(33, 37, 41);
        $this->tcpdf->Cell(0, 8, 'Trip Details', 0, 1, 'L');
        $this->tcpdf->Ln(2);
        
        // Table headers with route color coding
        $headers = ['Trip ID', 'Driver', 'Route', 'Start Time', 'Duration', 'Status', 'Earnings'];
        $widths = [25, 30, 25, 35, 20, 20, 25];
        
        $this->tcpdf->SetFillColor(248, 249, 250);
        $this->tcpdf->SetTextColor(33, 37, 41);
        $this->tcpdf->SetFont('helvetica', 'B', 9);
        
        for ($i = 0; $i < count($headers); $i++) {
            $this->tcpdf->Cell($widths[$i], 8, $headers[$i], 1, 0, 'C', true);
        }
        $this->tcpdf->Ln();
        
        // Table data
        $this->tcpdf->SetFont('helvetica', '', 8);
        $fill = false;
        
        foreach (array_slice($trips, 0, 50) as $trip) { // Limit to 50 trips for PDF
            $this->tcpdf->SetFillColor($fill ? 248 : 255, $fill ? 249 : 255, $fill ? 250 : 255);
            $this->tcpdf->SetTextColor(73, 80, 87);
            
            $this->tcpdf->Cell($widths[0], 6, $trip['Trip ID'], 1, 0, 'C', $fill);
            $this->tcpdf->Cell($widths[1], 6, substr($trip['Driver Name'], 0, 15), 1, 0, 'L', $fill);
            
            // Route with color indicator
            $routeColor = $this->getRouteColor($trip['Route']);
            $this->tcpdf->SetTextColor($routeColor['r'], $routeColor['g'], $routeColor['b']);
            $this->tcpdf->Cell($widths[2], 6, $trip['Route'], 1, 0, 'C', $fill);
            $this->tcpdf->SetTextColor(73, 80, 87);
            
            $this->tcpdf->Cell($widths[3], 6, substr($trip['Start Time'], 0, 16), 1, 0, 'C', $fill);
            $this->tcpdf->Cell($widths[4], 6, $trip['Duration'], 1, 0, 'C', $fill);
            
            // Status with color
            $statusColor = $this->getStatusColor($trip['Status']);
            $this->tcpdf->SetTextColor($statusColor['r'], $statusColor['g'], $statusColor['b']);
            $this->tcpdf->Cell($widths[5], 6, $trip['Status'], 1, 0, 'C', $fill);
            $this->tcpdf->SetTextColor(73, 80, 87);
            
            $this->tcpdf->Cell($widths[6], 6, '₱' . number_format($trip['Total Earnings'], 2), 1, 0, 'R', $fill);
            
            $this->tcpdf->Ln();
            $fill = !$fill;
            
            // Add new page if needed
            if ($this->tcpdf->GetY() > 260) {
                $this->tcpdf->AddPage();
            }
        }
        
        $this->tcpdf->Ln(5);
    }
    
    /**
     * Add users summary section
     */
    private function addUsersSummary($users, $userType) {
        $this->tcpdf->SetFont('helvetica', 'B', 12);
        $this->tcpdf->SetTextColor(33, 37, 41);
        $this->tcpdf->Cell(0, 8, 'User Statistics', 0, 1, 'L');
        
        $totalUsers = count($users);
        $onlineUsers = count(array_filter($users, function($user) {
            return $user['Is Online'] === 'Yes';
        }));
        $verifiedUsers = count(array_filter($users, function($user) {
            return $user['Is Verified'] === 'Yes';
        }));
        
        $this->tcpdf->SetFont('helvetica', '', 10);
        
        // Summary boxes
        $boxWidth = 60;
        $boxHeight = 20;
        
        // Total Users
        $this->tcpdf->SetFillColor(65, 105, 225, 20);
        $this->tcpdf->Rect($this->tcpdf->GetX(), $this->tcpdf->GetY(), $boxWidth, $boxHeight, 'F');
        $this->tcpdf->SetFont('helvetica', 'B', 16);
        $this->tcpdf->Cell($boxWidth, 12, $totalUsers, 0, 0, 'C');
        $this->tcpdf->SetXY($this->tcpdf->GetX() - $boxWidth, $this->tcpdf->GetY() + 12);
        $this->tcpdf->SetFont('helvetica', '', 9);
        $this->tcpdf->Cell($boxWidth, 8, 'Total ' . ucfirst($userType), 0, 0, 'C');
        
        // Online Users
        $this->tcpdf->SetXY($this->tcpdf->GetX() + 10, $this->tcpdf->GetY() - 12);
        $this->tcpdf->SetFillColor(40, 167, 69, 20);
        $this->tcpdf->Rect($this->tcpdf->GetX(), $this->tcpdf->GetY(), $boxWidth, $boxHeight, 'F');
        $this->tcpdf->SetFont('helvetica', 'B', 16);
        $this->tcpdf->Cell($boxWidth, 12, $onlineUsers, 0, 0, 'C');
        $this->tcpdf->SetXY($this->tcpdf->GetX() - $boxWidth, $this->tcpdf->GetY() + 12);
        $this->tcpdf->SetFont('helvetica', '', 9);
        $this->tcpdf->Cell($boxWidth, 8, 'Currently Online', 0, 0, 'C');
        
        // Verified Users
        $this->tcpdf->SetXY($this->tcpdf->GetX() + 10, $this->tcpdf->GetY() - 12);
        $this->tcpdf->SetFillColor(255, 193, 7, 20);
        $this->tcpdf->Rect($this->tcpdf->GetX(), $this->tcpdf->GetY(), $boxWidth, $boxHeight, 'F');
        $this->tcpdf->SetFont('helvetica', 'B', 16);
        $this->tcpdf->Cell($boxWidth, 12, $verifiedUsers, 0, 0, 'C');
        $this->tcpdf->SetXY($this->tcpdf->GetX() - $boxWidth, $this->tcpdf->GetY() + 12);
        $this->tcpdf->SetFont('helvetica', '', 9);
        $this->tcpdf->Cell($boxWidth, 8, 'Verified Users', 0, 1, 'C');
        
        $this->tcpdf->Ln(15);
    }
    
    /**
     * Add users table
     */
    private function addUsersTable($users) {
        $this->tcpdf->SetFont('helvetica', 'B', 12);
        $this->tcpdf->SetTextColor(33, 37, 41);
        $this->tcpdf->Cell(0, 8, 'User Details', 0, 1, 'L');
        $this->tcpdf->Ln(2);
        
        // Table headers
        $headers = ['User ID', 'Name', 'Email', 'Contact', 'Role', 'Status', 'Online'];
        $widths = [25, 35, 45, 30, 20, 20, 15];
        
        $this->tcpdf->SetFillColor(248, 249, 250);
        $this->tcpdf->SetTextColor(33, 37, 41);
        $this->tcpdf->SetFont('helvetica', 'B', 9);
        
        for ($i = 0; $i < count($headers); $i++) {
            $this->tcpdf->Cell($widths[$i], 8, $headers[$i], 1, 0, 'C', true);
        }
        $this->tcpdf->Ln();
        
        // Table data
        $this->tcpdf->SetFont('helvetica', '', 8);
        $fill = false;
        
        foreach (array_slice($users, 0, 40) as $user) { // Limit for PDF
            $this->tcpdf->SetFillColor($fill ? 248 : 255, $fill ? 249 : 255, $fill ? 250 : 255);
            $this->tcpdf->SetTextColor(73, 80, 87);
            
            $this->tcpdf->Cell($widths[0], 6, $user['User ID'], 1, 0, 'C', $fill);
            $this->tcpdf->Cell($widths[1], 6, substr($user['Full Name'], 0, 20), 1, 0, 'L', $fill);
            $this->tcpdf->Cell($widths[2], 6, substr($user['Email'], 0, 25), 1, 0, 'L', $fill);
            $this->tcpdf->Cell($widths[3], 6, $user['Contact Number'], 1, 0, 'C', $fill);
            
            // Role with color
            $roleColor = $user['Role'] === 'Driver' ? [255, 140, 0] : [65, 105, 225];
            $this->tcpdf->SetTextColor($roleColor[0], $roleColor[1], $roleColor[2]);
            $this->tcpdf->Cell($widths[4], 6, $user['Role'], 1, 0, 'C', $fill);
            $this->tcpdf->SetTextColor(73, 80, 87);
            
            // Status
            $statusColor = $user['Status'] === 'Active' ? [40, 167, 69] : [220, 53, 69];
            $this->tcpdf->SetTextColor($statusColor[0], $statusColor[1], $statusColor[2]);
            $this->tcpdf->Cell($widths[5], 6, $user['Status'], 1, 0, 'C', $fill);
            $this->tcpdf->SetTextColor(73, 80, 87);
            
            // Online status
            $onlineColor = $user['Is Online'] === 'Yes' ? [40, 167, 69] : [108, 117, 125];
            $this->tcpdf->SetTextColor($onlineColor[0], $onlineColor[1], $onlineColor[2]);
            $this->tcpdf->Cell($widths[6], 6, $user['Is Online'], 1, 0, 'C', $fill);
            
            $this->tcpdf->Ln();
            $fill = !$fill;
            
            // Add new page if needed
            if ($this->tcpdf->GetY() > 260) {
                $this->tcpdf->AddPage();
            }
        }
        
        $this->tcpdf->Ln(5);
    }
    
    /**
     * Add analytics summary
     */
    private function addAnalyticsSummary($analytics) {
        $this->tcpdf->SetFont('helvetica', 'B', 14);
        $this->tcpdf->SetTextColor(33, 37, 41);
        $this->tcpdf->Cell(0, 10, 'Analytics Overview', 0, 1, 'L');
        
        $summary = $analytics['summary'];
        
        // Key metrics in grid layout
        $metrics = [
            ['Total Trips', $summary['totalTrips'], [65, 105, 225]],
            ['Total Users', $summary['totalUsers'], [40, 167, 69]],
            ['Total Earnings', '₱' . number_format($summary['totalEarnings'], 2), [255, 193, 7]],
            ['Completion Rate', number_format($summary['completionRate'], 1) . '%', [220, 53, 69]]
        ];
        
        $boxWidth = 45;
        $boxHeight = 25;
        $startX = 15;
        $startY = $this->tcpdf->GetY();
        
        for ($i = 0; $i < count($metrics); $i++) {
            $x = $startX + ($i % 2) * ($boxWidth + 5);
            $y = $startY + floor($i / 2) * ($boxHeight + 5);
            
            $this->tcpdf->SetXY($x, $y);
            $this->tcpdf->SetFillColor($metrics[$i][2][0], $metrics[$i][2][1], $metrics[$i][2][2], 20);
            $this->tcpdf->Rect($x, $y, $boxWidth, $boxHeight, 'F');
            
            // Value
            $this->tcpdf->SetFont('helvetica', 'B', 16);
            $this->tcpdf->SetTextColor($metrics[$i][2][0], $metrics[$i][2][1], $metrics[$i][2][2]);
            $this->tcpdf->Cell($boxWidth, 15, $metrics[$i][1], 0, 0, 'C');
            
            // Label
            $this->tcpdf->SetXY($x, $y + 15);
            $this->tcpdf->SetFont('helvetica', '', 9);
            $this->tcpdf->SetTextColor(73, 80, 87);
            $this->tcpdf->Cell($boxWidth, 10, $metrics[$i][0], 0, 0, 'C');
        }
        
        $this->tcpdf->SetXY(15, $startY + ($boxHeight + 5) * 2 + 10);
    }
    
    /**
     * Add analytics charts (text-based representation)
     */
    private function addAnalyticsCharts($analytics) {
        $this->tcpdf->Ln(5);
        
        // Route distribution
        if (!empty($analytics['routes'])) {
            $this->tcpdf->SetFont('helvetica', 'B', 12);
            $this->tcpdf->SetTextColor(33, 37, 41);
            $this->tcpdf->Cell(0, 8, 'Route Distribution', 0, 1, 'L');
            
            $this->tcpdf->SetFont('helvetica', '', 10);
            foreach ($analytics['routes'] as $route => $stats) {
                $routeColor = $this->getRouteColor($route);
                $this->tcpdf->SetTextColor($routeColor['r'], $routeColor['g'], $routeColor['b']);
                $this->tcpdf->Cell(30, 6, ucfirst($route) . ':', 0, 0, 'L');
                $this->tcpdf->SetTextColor(73, 80, 87);
                $this->tcpdf->Cell(0, 6, $stats['count'] . ' trips (' . number_format($stats['totalEarnings'], 2) . ' PHP)', 0, 1, 'L');
            }
            
            $this->tcpdf->Ln(5);
        }
    }
    
    /**
     * Add report footer
     */
    private function addReportFooter() {
        $this->tcpdf->SetY(-30);
        
        // Add separator line
        $this->tcpdf->SetDrawColor(220, 220, 220);
        $this->tcpdf->Line(15, $this->tcpdf->GetY(), 195, $this->tcpdf->GetY());
        $this->tcpdf->Ln(3);
        
        $this->tcpdf->SetFont('helvetica', '', 8);
        $this->tcpdf->SetTextColor(108, 117, 125);
        
        // Footer content
        $this->tcpdf->Cell(0, 4, 'JeepNi Transport Coordination System - Bonuan, Dagupan City', 0, 1, 'C');
        $this->tcpdf->Cell(0, 4, 'This report contains confidential information. Handle with care.', 0, 1, 'C');
        $this->tcpdf->Cell(0, 4, 'Page ' . $this->tcpdf->getAliasNumPage() . ' of ' . $this->tcpdf->getAliasNbPages(), 0, 1, 'C');
    }
    
    /**
     * Get route color for display
     */
    private function getRouteColor($route) {
        $routes = FirebaseConfig::getRoutes();
        $colorHex = $routes[strtolower($route)]['color'] ?? '#6C757D';
        
        // Convert hex to RGB
        $r = hexdec(substr($colorHex, 1, 2));
        $g = hexdec(substr($colorHex, 3, 2));
        $b = hexdec(substr($colorHex, 5, 2));
        
        return ['r' => $r, 'g' => $g, 'b' => $b];
    }
    
    /**
     * Get status color for display
     */
    private function getStatusColor($status) {
        switch (strtolower($status)) {
            case 'completed':
                return ['r' => 40, 'g' => 167, 'b' => 69];
            case 'active':
                return ['r' => 65, 'g' => 105, 'b' => 225];
            case 'cancelled':
                return ['r' => 220, 'g' => 53, 'b' => 69];
            default:
                return ['r' => 108, 'g' => 117, 'b' => 125];
        }
    }
}

?>
