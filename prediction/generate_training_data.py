#!/usr/bin/env python3
"""
JeepNi Training Data Generator
Generates comprehensive 60,000-row dataset for realistic passenger predictions
Based on actual JeepNi stop patterns and passenger behavior in Bonuan, Dagupan City
"""

import pandas as pd
import numpy as np
from datetime import datetime, timedelta
import random
import json

# Set random seed for reproducibility
np.random.seed(42)
random.seed(42)

class JeepNiDataGenerator:
    def __init__(self):
        # All 26 JeepNi stops with realistic passenger patterns
        self.stops_data = {
            "Saint Gabriel The Archangel Parish": {
                "coords": (16.0754843, 120.3546182), 
                "type": "religious",
                "base_demand": 8, "peak_multiplier": 2.5,
                "peak_hours": [6, 7, 17, 18], "special_hours": [9, 10]  # Sunday mass hours
            },
            "Alip, Boquig Waiting Shed": {
                "coords": (16.073742, 120.351614), 
                "type": "student",
                "base_demand": 12, "peak_multiplier": 3.0,
                "peak_hours": [6, 7, 15, 16, 17], "special_hours": []
            },
            "Bonuan Boquig, Baranggay Hall": {
                "coords": (16.076286, 120.3557308), 
                "type": "government",
                "base_demand": 10, "peak_multiplier": 2.0,
                "peak_hours": [8, 9, 16, 17], "special_hours": [10, 11]
            },
            "Sagor, Longos": {
                "coords": (16.066106, 120.353298), 
                "type": "mixed",
                "base_demand": 15, "peak_multiplier": 2.2,
                "peak_hours": [6, 7, 8, 17, 18], "special_hours": []
            },
            "Centro, Longos": {
                "coords": (16.070591, 120.359635), 
                "type": "mixed",
                "base_demand": 14, "peak_multiplier": 2.3,
                "peak_hours": [6, 7, 8, 17, 18], "special_hours": []
            },
            "Don Leon Francisco Maramba Elementary School, Longos": {
                "coords": (16.0710835, 120.3591833), 
                "type": "student",
                "base_demand": 18, "peak_multiplier": 3.5,
                "peak_hours": [6, 7, 15, 16, 17], "special_hours": []
            },
            "Bonuan Boquig - Biazon Waiting Shed": {
                "coords": (16.0756322, 120.3656381), 
                "type": "student",
                "base_demand": 13, "peak_multiplier": 2.8,
                "peak_hours": [6, 7, 15, 16, 17], "special_hours": []
            },
            "Bonuan Buquig National Highschool": {
                "coords": (16.078721, 120.360024), 
                "type": "student",
                "base_demand": 25, "peak_multiplier": 4.0,
                "peak_hours": [6, 7, 15, 16, 17], "special_hours": []
            },
            "7 Eleven Bonuan": {
                "coords": (16.075331, 120.342945), 
                "type": "commercial",
                "base_demand": 20, "peak_multiplier": 2.5,
                "peak_hours": [7, 8, 12, 13, 17, 18], "special_hours": [19, 20, 21]
            },
            "North Central, Don Marcelo Elementary School": {
                "coords": (16.073780, 120.340295), 
                "type": "student",
                "base_demand": 16, "peak_multiplier": 3.2,
                "peak_hours": [6, 7, 15, 16, 17], "special_hours": []
            },
            "MCDo Bonuan": {
                "coords": (16.0716342, 120.3342172), 
                "type": "commercial",
                "base_demand": 18, "peak_multiplier": 2.8,
                "peak_hours": [12, 13, 18, 19, 20], "special_hours": [21, 22]
            },
            "Nepo Mall": {
                "coords": (16.0511218, 120.3408555), 
                "type": "commercial",
                "base_demand": 30, "peak_multiplier": 3.0,
                "peak_hours": [10, 11, 12, 13, 17, 18, 19], "special_hours": [20, 21]
            },
            "Universidad De Dagupan": {
                "coords": (16.0511218, 120.3408555), 
                "type": "university",
                "base_demand": 35, "peak_multiplier": 3.5,
                "peak_hours": [6, 7, 8, 16, 17, 18], "special_hours": [19, 20]
            },
            "Junction": {
                "coords": (16.046392, 120.343012), 
                "type": "transport_hub",
                "base_demand": 40, "peak_multiplier": 2.8,
                "peak_hours": [6, 7, 8, 17, 18, 19], "special_hours": []
            },
            "Region 1 Medical Center": {
                "coords": (16.048645, 120.341774), 
                "type": "medical",
                "base_demand": 22, "peak_multiplier": 2.0,
                "peak_hours": [8, 9, 10, 14, 15], "special_hours": [11, 12]
            },
            "Phinma-University of Pangasinan": {
                "coords": (16.046392, 120.343012), 
                "type": "university",
                "base_demand": 32, "peak_multiplier": 3.2,
                "peak_hours": [6, 7, 8, 16, 17, 18], "special_hours": [19, 20]
            },
            "CSI City Mall": {
                "coords": (16.043989, 120.335708), 
                "type": "commercial",
                "base_demand": 28, "peak_multiplier": 3.0,
                "peak_hours": [10, 11, 12, 13, 17, 18, 19], "special_hours": [20, 21]
            },
            "Hererro-Perez Waiting Shed": {
                "coords": (16.042155, 120.342460), 
                "type": "student",
                "base_demand": 20, "peak_multiplier": 2.8,
                "peak_hours": [6, 7, 16, 17, 18], "special_hours": []
            },
            "Victory, Five Star": {
                "coords": (16.042842, 120.344109), 
                "type": "transport_hub",
                "base_demand": 25, "peak_multiplier": 2.5,
                "peak_hours": [5, 6, 7, 17, 18, 19], "special_hours": []
            },
            "SM Center Dagupan": {
                "coords": (16.0444626, 120.3425649), 
                "type": "commercial",
                "base_demand": 45, "peak_multiplier": 3.2,
                "peak_hours": [10, 11, 12, 13, 17, 18, 19], "special_hours": [20, 21]
            },
            "DBP": {
                "coords": (16.043786, 120.344272), 
                "type": "financial",
                "base_demand": 15, "peak_multiplier": 2.5,
                "peak_hours": [8, 9, 16, 17, 18], "special_hours": []
            },
            "Tondaligan Centro": {
                "coords": (16.084194, 120.348134), 
                "type": "recreational",
                "base_demand": 12, "peak_multiplier": 3.0,
                "peak_hours": [9, 10, 15, 16, 17], "special_hours": [11, 12, 13, 14]
            },
            "Region 1 MC Annex": {
                "coords": (16.090689, 120.3622115), 
                "type": "medical",
                "base_demand": 18, "peak_multiplier": 2.2,
                "peak_hours": [8, 9, 10, 14, 15], "special_hours": [11, 12]
            },
            "Bliss Waiting Shed, Binloc": {
                "coords": (16.0935083, 120.3675867), 
                "type": "residential",
                "base_demand": 16, "peak_multiplier": 2.5,
                "peak_hours": [6, 7, 17, 18], "special_hours": []
            },
            "Leisure Coast Resort": {
                "coords": (16.0959466, 120.3724469), 
                "type": "recreational",
                "base_demand": 8, "peak_multiplier": 4.0,
                "peak_hours": [9, 10, 15, 16], "special_hours": [11, 12, 13, 14]
            },
            "Binloc Barangay Hall": {
                "coords": (16.1002609, 120.3778482), 
                "type": "government",
                "base_demand": 12, "peak_multiplier": 2.0,
                "peak_hours": [8, 9, 16, 17], "special_hours": []
            }
        }
        
        # Philippine holidays for 2024-2025
        self.holidays = [
            "2024-01-01", "2024-04-09", "2024-05-01", "2024-06-12", "2024-08-26",
            "2024-11-30", "2024-12-25", "2024-12-30", "2024-12-31",
            "2025-01-01", "2025-04-18", "2025-05-01", "2025-06-12", "2025-08-25",
            "2025-11-30", "2025-12-25", "2025-12-30", "2025-12-31"
        ]
    
    def generate_dataset(self, num_records=60000):
        """Generate comprehensive dataset with realistic passenger patterns"""
        print(f"Generating {num_records:,} records for JeepNi prediction training...")
        
        data = []
        stops = list(self.stops_data.keys())
        
        # Generate date range (2 years of hourly data across all stops)
        start_date = datetime(2024, 1, 1)
        hours_per_stop = num_records // len(stops)
        
        for stop_name in stops:
            stop_info = self.stops_data[stop_name]
            
            for i in range(hours_per_stop):
                # Generate random datetime within 2-year range
                random_hours = random.randint(0, 365 * 24 * 2)
                dt = start_date + timedelta(hours=random_hours)
                
                # Extract time features
                hour_of_day = dt.hour
                day_of_week = dt.weekday()
                is_weekend = 1 if day_of_week >= 5 else 0
                is_public_holiday = 1 if dt.strftime('%Y-%m-%d') in self.holidays else 0
                is_school_dismissal = 1 if hour_of_day in [15, 16, 17] and not is_weekend and not is_public_holiday else 0
                
                # High tide simulation (every 6 hours with some randomness)
                is_hightide = 1 if (hour_of_day + random.randint(-1, 1)) % 6 == 0 else 0
                
                # Cyclical encoding
                hour_sin = np.sin(2 * np.pi * hour_of_day / 24)
                hour_cos = np.cos(2 * np.pi * hour_of_day / 24)
                day_of_week_sin = np.sin(2 * np.pi * day_of_week / 7)
                day_of_week_cos = np.cos(2 * np.pi * day_of_week / 7)
                
                # Calculate base passenger count
                base_count = stop_info["base_demand"]
                
                # Apply peak hour multipliers
                if hour_of_day in stop_info["peak_hours"]:
                    base_count *= stop_info["peak_multiplier"]
                elif hour_of_day in stop_info.get("special_hours", []):
                    base_count *= (stop_info["peak_multiplier"] * 0.7)
                
                # Apply modifiers
                if is_weekend:
                    if stop_info["type"] in ["commercial", "recreational"]:
                        base_count *= 1.3  # More demand on weekends
                    else:
                        base_count *= 0.6  # Less demand for work/school
                
                if is_school_dismissal and stop_info["type"] in ["student", "mixed"]:
                    base_count *= 1.8  # High demand during school dismissal
                
                if is_public_holiday:
                    base_count *= 0.4  # Much lower demand on holidays
                
                if is_hightide and stop_info["type"] == "recreational":
                    base_count *= 1.4  # More beach/recreation activity
                
                # Night hours adjustment
                if hour_of_day in [22, 23, 0, 1, 2, 3, 4, 5]:
                    base_count *= 0.2
                
                # Add realistic noise
                noise = np.random.normal(0, base_count * 0.15)
                passenger_count = max(1, int(base_count + noise))
                
                # Cap at reasonable maximum (jeepney capacity)
                passenger_count = min(passenger_count, 50)
                
                # Generate lag features (simulate historical data)
                lag_1_hour = max(1, passenger_count + random.randint(-5, 5))
                lag_24_hour = max(1, passenger_count + random.randint(-8, 8))
                
                # Rolling averages with realistic variations
                rolling_3_hour = (passenger_count + lag_1_hour + random.randint(5, 25)) / 3
                rolling_6_hour = (passenger_count + lag_1_hour + lag_24_hour + random.randint(20, 80)) / 6
                
                data.append({
                    'datetime': dt.isoformat(),
                    'stop_name': stop_name,
                    'latitude': stop_info["coords"][0],
                    'longitude': stop_info["coords"][1],
                    'stop_type': stop_info["type"],
                    'passenger_count': passenger_count,
                    'hour_of_day': hour_of_day,
                    'day_of_week': day_of_week,
                    'is_weekend': is_weekend,
                    'is_public_holiday': is_public_holiday,
                    'is_school_dismissal_time': is_school_dismissal,
                    'is_hightide': is_hightide,
                    'hour_sin': round(hour_sin, 6),
                    'hour_cos': round(hour_cos, 6),
                    'day_of_week_sin': round(day_of_week_sin, 6),
                    'day_of_week_cos': round(day_of_week_cos, 6),
                    'lag_1_hour_demand': lag_1_hour,
                    'lag_24_hour_demand': lag_24_hour,
                    'rolling_3_hour_avg_demand': round(rolling_3_hour, 2),
                    'rolling_6_hour_avg_demand': round(rolling_6_hour, 2)
                })
                
                # Progress indicator
                if len(data) % 10000 == 0:
                    print(f"Generated {len(data):,} records...")
        
        # Fill remaining records if needed
        while len(data) < num_records:
            # Duplicate and slightly modify existing records
            base_record = random.choice(data[:len(data)//2])
            new_record = base_record.copy()
            
            # Add small variations
            new_record['passenger_count'] = max(1, base_record['passenger_count'] + random.randint(-2, 2))
            new_record['lag_1_hour_demand'] = max(1, base_record['lag_1_hour_demand'] + random.randint(-2, 2))
            new_record['lag_24_hour_demand'] = max(1, base_record['lag_24_hour_demand'] + random.randint(-3, 3))
            
            data.append(new_record)
        
        print(f"Dataset generation complete: {len(data):,} records")
        return pd.DataFrame(data[:num_records])

if __name__ == "__main__":
    generator = JeepNiDataGenerator()
    
    # Generate 60,000 records
    df = generator.generate_dataset(60000)
    
    # Save to CSV
    output_file = "../JEEPNI Predictions/jeepni_comprehensive_dataset.csv"
    df.to_csv(output_file, index=False)
    
    print(f"\n✅ Dataset saved to: {output_file}")
    print(f"📊 Dataset shape: {df.shape}")
    print(f"🎯 Passenger count range: {df['passenger_count'].min()} - {df['passenger_count'].max()}")
    print(f"📍 Stops covered: {df['stop_name'].nunique()}")
    print(f"📅 Date range: {df['datetime'].min()} to {df['datetime'].max()}")
    
    # Show sample statistics
    print(f"\n📈 Sample statistics by stop type:")
    print(df.groupby('stop_type')['passenger_count'].agg(['mean', 'min', 'max']).round(1))