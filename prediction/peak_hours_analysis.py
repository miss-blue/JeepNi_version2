#!/usr/bin/env python3
"""
JeepNi Peak Hours Prediction System
Analyzes trip patterns to predict peak usage hours for jeepney routes
"""

import json
import sys
import os
import pandas as pd
import numpy as np
from datetime import datetime, timedelta
from collections import defaultdict
import warnings

# Suppress warnings for cleaner output
warnings.filterwarnings('ignore')

class PeakHoursAnalyzer:
    def __init__(self):
        self.data = None
        self.predictions = {}
        self.accuracy_score = 0.0
        
    def load_data(self, data_file):
        """Load trip data from JSON file"""
        try:
            if not os.path.exists(data_file):
                raise FileNotFoundError(f"Data file not found: {data_file}")
                
            with open(data_file, 'r') as f:
                self.data = json.load(f)
                
            if not self.data:
                raise ValueError("No data found in file")
                
            # Convert to DataFrame for easier analysis
            self.df = pd.DataFrame(self.data)
            
            # Convert timestamps to datetime
            self.df['startDateTime'] = pd.to_datetime(self.df['startTime'], unit='ms')
            self.df['endDateTime'] = pd.to_datetime(self.df['endTime'], unit='ms')
            
            # Extract time features
            self.df['hour'] = self.df['startDateTime'].dt.hour
            self.df['day_of_week'] = self.df['startDateTime'].dt.dayofweek
            self.df['date'] = self.df['startDateTime'].dt.date
            
            return True
            
        except Exception as e:
            self.send_error(f"Error loading data: {str(e)}")
            return False
    
    def analyze_hourly_patterns(self):
        """Analyze trip patterns by hour of day"""
        try:
            # Count trips by hour
            hourly_counts = self.df.groupby('hour').size()
            
            # Calculate average passengers by hour
            hourly_passengers = self.df.groupby('hour')['passengersCount'].mean()
            
            # Identify peak hours (top 25% of hours by trip count)
            threshold = hourly_counts.quantile(0.75)
            peak_hours = hourly_counts[hourly_counts >= threshold].index.tolist()
            
            # Format peak hours for display
            peak_hours_formatted = []
            for hour in peak_hours:
                start_time = f"{hour:02d}:00"
                end_time = f"{hour:02d}:59"
                peak_hours_formatted.append(f"{start_time} - {end_time}")
            
            return {
                'hourly_counts': hourly_counts.to_dict(),
                'hourly_passengers': hourly_passengers.to_dict(),
                'peak_hours': peak_hours,
                'peak_hours_formatted': peak_hours_formatted,
                'threshold': float(threshold)
            }
            
        except Exception as e:
            self.send_error(f"Error in hourly analysis: {str(e)}")
            return {}
    
    def analyze_route_patterns(self):
        """Analyze patterns by route"""
        try:
            route_analysis = {}
            
            for route in self.df['route'].unique():
                route_data = self.df[self.df['route'] == route]
                
                # Hourly patterns for this route
                route_hourly = route_data.groupby('hour').size()
                
                # Peak hours for this route
                route_threshold = route_hourly.quantile(0.75) if len(route_hourly) > 0 else 0
                route_peaks = route_hourly[route_hourly >= route_threshold].index.tolist()
                
                route_analysis[route] = {
                    'total_trips': len(route_data),
                    'hourly_distribution': route_hourly.to_dict(),
                    'peak_hours': route_peaks,
                    'avg_passengers': float(route_data['passengersCount'].mean()) if len(route_data) > 0 else 0,
                    'avg_duration': float(route_data['duration'].mean() / 1000 / 60) if len(route_data) > 0 else 0  # Convert to minutes
                }
            
            return route_analysis
            
        except Exception as e:
            self.send_error(f"Error in route analysis: {str(e)}")
            return {}
    
    def analyze_weekly_patterns(self):
        """Analyze patterns by day of week"""
        try:
            # Day of week patterns (0=Monday, 6=Sunday)
            daily_counts = self.df.groupby('day_of_week').size()
            
            # Map to readable names
            day_names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
            daily_patterns = {}
            
            for day_num, count in daily_counts.items():
                daily_patterns[day_names[day_num]] = int(count)
            
            # Find busiest days
            busiest_days = daily_counts.nlargest(3).index.tolist()
            busiest_day_names = [day_names[day] for day in busiest_days]
            
            return {
                'daily_patterns': daily_patterns,
                'busiest_days': busiest_day_names
            }
            
        except Exception as e:
            self.send_error(f"Error in weekly analysis: {str(e)}")
            return {}
    
    def predict_future_patterns(self):
        """Predict future peak hours based on historical data"""
        try:
            # Simple prediction based on historical averages
            hourly_analysis = self.analyze_hourly_patterns()
            route_analysis = self.analyze_route_patterns()
            weekly_analysis = self.analyze_weekly_patterns()
            
            # Calculate prediction confidence based on data consistency
            hourly_counts = list(hourly_analysis.get('hourly_counts', {}).values())
            if len(hourly_counts) > 0:
                # Higher confidence if data is more consistent
                std_dev = np.std(hourly_counts)
                mean_count = np.mean(hourly_counts)
                confidence = max(0.5, min(0.95, 1 - (std_dev / mean_count) if mean_count > 0 else 0.5))
            else:
                confidence = 0.5
            
            self.accuracy_score = confidence * 100
            
            # Generate predictions for next 7 days
            today = datetime.now()
            predictions = {}
            
            for i in range(7):
                future_date = today + timedelta(days=i)
                day_name = future_date.strftime('%A')
                
                predictions[future_date.strftime('%Y-%m-%d')] = {
                    'date': future_date.strftime('%Y-%m-%d'),
                    'day': day_name,
                    'predicted_peak_hours': hourly_analysis.get('peak_hours_formatted', []),
                    'confidence': round(confidence * 100, 1),
                    'expected_trips': self.estimate_daily_trips(day_name, weekly_analysis),
                    'recommendations': self.generate_recommendations(day_name, hourly_analysis)
                }
            
            return predictions
            
        except Exception as e:
            self.send_error(f"Error in prediction: {str(e)}")
            return {}
    
    def estimate_daily_trips(self, day_name, weekly_analysis):
        """Estimate number of trips for a given day"""
        try:
            daily_patterns = weekly_analysis.get('daily_patterns', {})
            if day_name in daily_patterns:
                return daily_patterns[day_name]
            else:
                # Return average if specific day not found
                return int(np.mean(list(daily_patterns.values()))) if daily_patterns else 0
        except:
            return 0
    
    def generate_recommendations(self, day_name, hourly_analysis):
        """Generate recommendations based on predictions"""
        try:
            peak_hours = hourly_analysis.get('peak_hours', [])
            
            recommendations = {
                'drivers': [],
                'passengers': []
            }
            
            if peak_hours:
                # Convert hours to readable format
                peak_times = []
                for hour in peak_hours:
                    peak_times.append(f"{hour:02d}:00-{hour:02d}:59")
                
                # Driver recommendations
                recommendations['drivers'] = [
                    f"Be ready during peak hours: {', '.join(peak_times)}",
                    "Consider starting trips 30 minutes before peak times",
                    "Monitor passenger demand closely during busy periods"
                ]
                
                # Passenger recommendations
                recommendations['passengers'] = [
                    f"Expect longer wait times during: {', '.join(peak_times)}",
                    "Consider traveling 1 hour earlier or later to avoid crowds",
                    "Share your location to help drivers find you faster"
                ]
            else:
                recommendations['drivers'] = ["Normal service patterns expected"]
                recommendations['passengers'] = ["Regular wait times expected"]
            
            return recommendations
            
        except Exception as e:
            return {
                'drivers': ["Unable to generate recommendations"],
                'passengers': ["Unable to generate recommendations"]
            }
    
    def generate_summary(self, predictions):
        """Generate human-readable summary"""
        try:
            if not predictions:
                return "No predictions available due to insufficient data."
            
            # Get overall patterns
            hourly_analysis = self.analyze_hourly_patterns()
            route_analysis = self.analyze_route_patterns()
            weekly_analysis = self.analyze_weekly_patterns()
            
            peak_hours = hourly_analysis.get('peak_hours_formatted', [])
            busiest_days = weekly_analysis.get('busiest_days', [])
            
            total_trips = len(self.df) if self.df is not None else 0
            avg_passengers = self.df['passengersCount'].mean() if self.df is not None and not self.df.empty else 0
            
            summary_parts = [
                f"Analysis of {total_trips} completed trips",
                f"Average passengers per trip: {avg_passengers:.1f}",
                f"Peak hours typically: {', '.join(peak_hours[:3]) if peak_hours else 'Variable'}",
                f"Busiest days: {', '.join(busiest_days[:3]) if busiest_days else 'Variable'}",
                f"Prediction accuracy: {self.accuracy_score:.1f}%"
            ]
            
            return ". ".join(summary_parts) + "."
            
        except Exception as e:
            return f"Summary generation failed: {str(e)}"
    
    def run_analysis(self, data_file):
        """Run complete analysis and return results"""
        try:
            # Load and validate data
            if not self.load_data(data_file):
                return self.send_error("Failed to load data")
            
            if len(self.df) < 10:
                return self.send_error("Insufficient data for reliable predictions (minimum 10 trips required)")
            
            # Perform analysis
            hourly_analysis = self.analyze_hourly_patterns()
            route_analysis = self.analyze_route_patterns()
            weekly_analysis = self.analyze_weekly_patterns()
            predictions = self.predict_future_patterns()
            
            # Generate summary
            summary = self.generate_summary(predictions)
            
            # Prepare results
            results = {
                'success': True,
                'data': {
                    'hourly_patterns': hourly_analysis,
                    'route_patterns': route_analysis,
                    'weekly_patterns': weekly_analysis,
                    'predictions': predictions
                },
                'summary': summary,
                'peakHours': hourly_analysis.get('peak_hours_formatted', []),
                'recommendations': {
                    'drivers': "Focus on peak hours: " + ", ".join(hourly_analysis.get('peak_hours_formatted', [])[:3]),
                    'passengers': "Avoid peak hours for shorter wait times: " + ", ".join(hourly_analysis.get('peak_hours_formatted', [])[:3])
                },
                'accuracy': self.accuracy_score,
                'dataPoints': len(self.df),
                'analysisDate': datetime.now().isoformat()
            }
            
            return results
            
        except Exception as e:
            return self.send_error(f"Analysis failed: {str(e)}")
    
    def send_error(self, message):
        """Send error response"""
        return {
            'success': False,
            'error': message,
            'timestamp': datetime.now().isoformat()
        }

def main():
    """Main execution function"""
    try:
        # Default data file path
        default_data_file = os.path.join(os.path.dirname(__file__), 'data', 'trips_data.json')
        
        # Get data file from command line argument or use default
        data_file = sys.argv[1] if len(sys.argv) > 1 else default_data_file
        
        # Initialize analyzer
        analyzer = PeakHoursAnalyzer()
        
        # Run analysis
        results = analyzer.run_analysis(data_file)
        
        # Output results as JSON
        print(json.dumps(results, indent=2, default=str))
        
    except Exception as e:
        error_result = {
            'success': False,
            'error': f"Script execution failed: {str(e)}",
            'timestamp': datetime.now().isoformat()
        }
        print(json.dumps(error_result, indent=2))

if __name__ == "__main__":
    main()
