#!/usr/bin/env python3
"""
JeepNi Data Processor
Handles data preprocessing and feature engineering for peak hours prediction
"""

import json
import pandas as pd
import numpy as np
from datetime import datetime, timedelta
from collections import defaultdict
import logging

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

class JeepniDataProcessor:
    def __init__(self):
        self.raw_data = None
        self.processed_data = None
        self.features = None
        
    def load_raw_data(self, data_source):
        """Load raw data from various sources"""
        try:
            if isinstance(data_source, str):
                # Load from file
                with open(data_source, 'r') as f:
                    self.raw_data = json.load(f)
            elif isinstance(data_source, list):
                # Data already in memory
                self.raw_data = data_source
            else:
                raise ValueError("Data source must be file path or list of trip records")
                
            logger.info(f"Loaded {len(self.raw_data)} raw trip records")
            return True
            
        except Exception as e:
            logger.error(f"Error loading raw data: {str(e)}")
            return False
    
    def validate_data(self):
        """Validate raw data structure and content"""
        try:
            if not self.raw_data:
                raise ValueError("No raw data to validate")
            
            required_fields = ['tripId', 'startTime', 'endTime', 'route', 'duration']
            validation_errors = []
            valid_records = []
            
            for i, record in enumerate(self.raw_data):
                record_errors = []
                
                # Check required fields
                for field in required_fields:
                    if field not in record or record[field] is None:
                        record_errors.append(f"Missing {field}")
                
                # Validate data types and ranges
                if 'startTime' in record and record['startTime']:
                    try:
                        start_time = int(record['startTime'])
                        if start_time <= 0:
                            record_errors.append("Invalid startTime")
                    except (ValueError, TypeError):
                        record_errors.append("startTime must be numeric")
                
                if 'endTime' in record and record['endTime']:
                    try:
                        end_time = int(record['endTime'])
                        if end_time <= 0:
                            record_errors.append("Invalid endTime")
                    except (ValueError, TypeError):
                        record_errors.append("endTime must be numeric")
                
                if 'duration' in record and record['duration']:
                    try:
                        duration = int(record['duration'])
                        if duration <= 0:
                            record_errors.append("Invalid duration")
                    except (ValueError, TypeError):
                        record_errors.append("duration must be numeric")
                
                # Validate passengers count
                if 'passengersCount' in record:
                    try:
                        passengers = int(record['passengersCount'])
                        if passengers < 0 or passengers > 30:  # Reasonable jeepney capacity
                            record_errors.append("Invalid passengersCount")
                    except (ValueError, TypeError):
                        record['passengersCount'] = 0  # Default to 0 if invalid
                
                if record_errors:
                    validation_errors.append({
                        'record_index': i,
                        'tripId': record.get('tripId', 'unknown'),
                        'errors': record_errors
                    })
                else:
                    valid_records.append(record)
            
            self.raw_data = valid_records
            
            logger.info(f"Validation complete: {len(valid_records)} valid records, {len(validation_errors)} errors")
            
            if validation_errors:
                logger.warning(f"Data validation found {len(validation_errors)} invalid records")
                # Log first few errors for debugging
                for error in validation_errors[:5]:
                    logger.warning(f"Record {error['record_index']}: {', '.join(error['errors'])}")
            
            return len(valid_records) > 0
            
        except Exception as e:
            logger.error(f"Data validation failed: {str(e)}")
            return False
    
    def clean_data(self):
        """Clean and standardize data"""
        try:
            if not self.raw_data:
                raise ValueError("No data to clean")
            
            cleaned_data = []
            
            for record in self.raw_data:
                cleaned_record = record.copy()
                
                # Ensure numeric fields are properly typed
                numeric_fields = ['startTime', 'endTime', 'duration', 'passengersCount']
                for field in numeric_fields:
                    if field in cleaned_record and cleaned_record[field] is not None:
                        try:
                            cleaned_record[field] = int(cleaned_record[field])
                        except (ValueError, TypeError):
                            if field == 'passengersCount':
                                cleaned_record[field] = 0  # Default passengers
                            else:
                                continue  # Skip record if critical field is invalid
                
                # Standardize route names
                if 'route' in cleaned_record:
                    cleaned_record['route'] = cleaned_record['route'].lower().strip()
                
                # Add default values for missing optional fields
                if 'passengersCount' not in cleaned_record:
                    cleaned_record['passengersCount'] = 0
                
                if 'fare' not in cleaned_record:
                    cleaned_record['fare'] = 12.0  # Default PHP jeepney fare
                
                # Calculate earnings if not present
                if 'totalEarnings' not in cleaned_record:
                    cleaned_record['totalEarnings'] = cleaned_record.get('passengersCount', 0) * cleaned_record.get('fare', 12.0)
                
                cleaned_data.append(cleaned_record)
            
            self.raw_data = cleaned_data
            logger.info(f"Data cleaning complete: {len(cleaned_data)} clean records")
            return True
            
        except Exception as e:
            logger.error(f"Data cleaning failed: {str(e)}")
            return False
    
    def extract_features(self):
        """Extract features for analysis"""
        try:
            if not self.raw_data:
                raise ValueError("No data for feature extraction")
            
            # Convert to DataFrame
            df = pd.DataFrame(self.raw_data)
            
            # Convert timestamps to datetime
            df['startDateTime'] = pd.to_datetime(df['startTime'], unit='ms')
            df['endDateTime'] = pd.to_datetime(df['endTime'], unit='ms')
            
            # Extract time-based features
            df['hour'] = df['startDateTime'].dt.hour
            df['day_of_week'] = df['startDateTime'].dt.dayofweek  # 0=Monday
            df['day_of_month'] = df['startDateTime'].dt.day
            df['month'] = df['startDateTime'].dt.month
            df['year'] = df['startDateTime'].dt.year
            df['is_weekend'] = df['day_of_week'].isin([5, 6])  # Saturday, Sunday
            
            # Time periods
            df['time_period'] = df['hour'].apply(self.categorize_time_period)
            
            # Duration in minutes
            df['duration_minutes'] = df['duration'] / (1000 * 60)
            
            # Passenger density (passengers per minute)
            df['passenger_density'] = df.apply(
                lambda row: row['passengersCount'] / max(row['duration_minutes'], 1), 
                axis=1
            )
            
            # Route efficiency metrics
            df['earnings_per_minute'] = df.apply(
                lambda row: row['totalEarnings'] / max(row['duration_minutes'], 1),
                axis=1
            )
            
            # Peak hour indicators
            df['is_morning_peak'] = df['hour'].isin([7, 8, 9])
            df['is_evening_peak'] = df['hour'].isin([17, 18, 19])
            df['is_peak_hour'] = df['is_morning_peak'] | df['is_evening_peak']
            
            # Working hours indicator
            df['is_working_hours'] = df['hour'].between(6, 22)
            
            # School hours indicator (for student passengers)
            df['is_school_hours'] = df['hour'].between(7, 17) & ~df['is_weekend']
            
            # Weather proxy (rainy season in Philippines: June-November)
            df['is_rainy_season'] = df['month'].isin([6, 7, 8, 9, 10, 11])
            
            self.processed_data = df
            logger.info(f"Feature extraction complete: {len(df.columns)} features extracted")
            return True
            
        except Exception as e:
            logger.error(f"Feature extraction failed: {str(e)}")
            return False
    
    def categorize_time_period(self, hour):
        """Categorize hour into time periods"""
        if 5 <= hour < 12:
            return 'morning'
        elif 12 <= hour < 18:
            return 'afternoon'
        elif 18 <= hour < 22:
            return 'evening'
        else:
            return 'night'
    
    def generate_aggregated_features(self):
        """Generate aggregated features for pattern analysis"""
        try:
            if self.processed_data is None:
                raise ValueError("No processed data available")
            
            df = self.processed_data
            
            # Hourly aggregations
            hourly_stats = {
                'trips_per_hour': df.groupby('hour').size().to_dict(),
                'avg_passengers_per_hour': df.groupby('hour')['passengersCount'].mean().to_dict(),
                'avg_duration_per_hour': df.groupby('hour')['duration_minutes'].mean().to_dict(),
                'total_earnings_per_hour': df.groupby('hour')['totalEarnings'].sum().to_dict()
            }
            
            # Daily aggregations
            daily_stats = {
                'trips_per_day': df.groupby('day_of_week').size().to_dict(),
                'avg_passengers_per_day': df.groupby('day_of_week')['passengersCount'].mean().to_dict(),
                'weekend_vs_weekday': {
                    'weekend_trips': df[df['is_weekend']].shape[0],
                    'weekday_trips': df[~df['is_weekend']].shape[0]
                }
            }
            
            # Route aggregations
            route_stats = {}
            for route in df['route'].unique():
                route_data = df[df['route'] == route]
                route_stats[route] = {
                    'total_trips': len(route_data),
                    'avg_passengers': float(route_data['passengersCount'].mean()),
                    'avg_duration': float(route_data['duration_minutes'].mean()),
                    'total_earnings': float(route_data['totalEarnings'].sum()),
                    'peak_hours': route_data.groupby('hour').size().nlargest(3).index.tolist()
                }
            
            # Time period stats
            period_stats = {
                'morning_trips': df[df['time_period'] == 'morning'].shape[0],
                'afternoon_trips': df[df['time_period'] == 'afternoon'].shape[0],
                'evening_trips': df[df['time_period'] == 'evening'].shape[0],
                'night_trips': df[df['time_period'] == 'night'].shape[0]
            }
            
            self.features = {
                'hourly': hourly_stats,
                'daily': daily_stats,
                'routes': route_stats,
                'time_periods': period_stats,
                'overall': {
                    'total_trips': len(df),
                    'avg_trip_duration': float(df['duration_minutes'].mean()),
                    'avg_passengers_per_trip': float(df['passengersCount'].mean()),
                    'total_earnings': float(df['totalEarnings'].sum()),
                    'busiest_hour': int(df.groupby('hour').size().idxmax()),
                    'busiest_day': int(df.groupby('day_of_week').size().idxmax()),
                    'busiest_route': df.groupby('route').size().idxmax()
                }
            }
            
            logger.info("Aggregated features generated successfully")
            return True
            
        except Exception as e:
            logger.error(f"Aggregated feature generation failed: {str(e)}")
            return False
    
    def detect_anomalies(self):
        """Detect anomalous patterns in the data"""
        try:
            if self.processed_data is None:
                raise ValueError("No processed data available")
            
            df = self.processed_data
            anomalies = []
            
            # Detect trips with unusually long duration
            duration_threshold = df['duration_minutes'].quantile(0.95)
            long_trips = df[df['duration_minutes'] > duration_threshold]
            if not long_trips.empty:
                anomalies.append({
                    'type': 'long_duration',
                    'count': len(long_trips),
                    'threshold': float(duration_threshold),
                    'description': f"Found {len(long_trips)} trips with unusually long duration"
                })
            
            # Detect trips with unusually high passenger count
            passenger_threshold = df['passengersCount'].quantile(0.95)
            crowded_trips = df[df['passengersCount'] > passenger_threshold]
            if not crowded_trips.empty:
                anomalies.append({
                    'type': 'high_passenger_count',
                    'count': len(crowded_trips),
                    'threshold': float(passenger_threshold),
                    'description': f"Found {len(crowded_trips)} trips with unusually high passenger count"
                })
            
            # Detect unusual time patterns
            night_trips = df[df['hour'].isin([0, 1, 2, 3, 4, 5])]
            if not night_trips.empty:
                anomalies.append({
                    'type': 'late_night_trips',
                    'count': len(night_trips),
                    'description': f"Found {len(night_trips)} trips during late night hours (12AM-5AM)"
                })
            
            # Check for data gaps
            df_sorted = df.sort_values('startDateTime')
            df_sorted['time_gap'] = df_sorted['startDateTime'].diff()
            large_gaps = df_sorted[df_sorted['time_gap'] > timedelta(days=1)]
            if not large_gaps.empty:
                anomalies.append({
                    'type': 'data_gaps',
                    'count': len(large_gaps),
                    'description': f"Found {len(large_gaps)} significant gaps in data"
                })
            
            logger.info(f"Anomaly detection complete: {len(anomalies)} anomaly types found")
            return anomalies
            
        except Exception as e:
            logger.error(f"Anomaly detection failed: {str(e)}")
            return []
    
    def export_processed_data(self, output_file):
        """Export processed data to file"""
        try:
            if self.processed_data is None:
                raise ValueError("No processed data to export")
            
            # Convert DataFrame to JSON-serializable format
            export_data = self.processed_data.copy()
            
            # Convert datetime columns to timestamps
            datetime_columns = ['startDateTime', 'endDateTime']
            for col in datetime_columns:
                if col in export_data.columns:
                    export_data[col] = export_data[col].astype(str)
            
            # Convert to records format
            records = export_data.to_dict('records')
            
            # Save to file
            with open(output_file, 'w') as f:
                json.dump({
                    'processed_data': records,
                    'features': self.features,
                    'metadata': {
                        'total_records': len(records),
                        'processing_date': datetime.now().isoformat(),
                        'feature_count': len(export_data.columns)
                    }
                }, f, indent=2, default=str)
            
            logger.info(f"Processed data exported to {output_file}")
            return True
            
        except Exception as e:
            logger.error(f"Data export failed: {str(e)}")
            return False
    
    def process_pipeline(self, data_source, output_file=None):
        """Complete processing pipeline"""
        try:
            logger.info("Starting data processing pipeline...")
            
            # Step 1: Load raw data
            if not self.load_raw_data(data_source):
                raise Exception("Failed to load raw data")
            
            # Step 2: Validate data
            if not self.validate_data():
                raise Exception("Data validation failed")
            
            # Step 3: Clean data
            if not self.clean_data():
                raise Exception("Data cleaning failed")
            
            # Step 4: Extract features
            if not self.extract_features():
                raise Exception("Feature extraction failed")
            
            # Step 5: Generate aggregated features
            if not self.generate_aggregated_features():
                raise Exception("Aggregated feature generation failed")
            
            # Step 6: Detect anomalies
            anomalies = self.detect_anomalies()
            
            # Step 7: Export if requested
            if output_file:
                if not self.export_processed_data(output_file):
                    logger.warning("Failed to export processed data")
            
            logger.info("Data processing pipeline completed successfully")
            
            return {
                'success': True,
                'processed_records': len(self.processed_data),
                'features': self.features,
                'anomalies': anomalies,
                'message': "Data processing completed successfully"
            }
            
        except Exception as e:
            logger.error(f"Processing pipeline failed: {str(e)}")
            return {
                'success': False,
                'error': str(e),
                'message': "Data processing failed"
            }

def main():
    """Main execution for standalone use"""
    import sys
    
    if len(sys.argv) < 2:
        print("Usage: python data_processor.py <input_file> [output_file]")
        sys.exit(1)
    
    input_file = sys.argv[1]
    output_file = sys.argv[2] if len(sys.argv) > 2 else None
    
    processor = JeepniDataProcessor()
    result = processor.process_pipeline(input_file, output_file)
    
    print(json.dumps(result, indent=2, default=str))

if __name__ == "__main__":
    main()
