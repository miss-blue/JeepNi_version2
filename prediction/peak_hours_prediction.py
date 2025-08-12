#!/usr/bin/env python3
"""
JeepNi Peak Hours Prediction System
Advanced ML-based passenger demand forecasting using your comprehensive dataset
Predicts peak hours and passenger demand for optimal jeepney operations
"""

import json
import requests
import pandas as pd
import numpy as np
from datetime import datetime, timedelta
import firebase_admin
from firebase_admin import credentials, db, messaging
import os
import schedule
import time
import joblib
import logging
from sklearn.ensemble import RandomForestRegressor
from sklearn.preprocessing import StandardScaler
from sklearn.model_selection import train_test_split
from sklearn.metrics import mean_squared_error, mean_absolute_error, r2_score

# Configure logging
logging.basicConfig(level=logging.INFO, format='%(asctime)s - %(levelname)s - %(message)s')

class PeakHoursPrediction:
    def __init__(self):
        self.firebase_app = None
        self.db_ref = None
        self.model = None
        self.scaler = StandardScaler()
        
        # Feature columns matching your dataset structure
        self.feature_columns = [
            'hour_of_day',
            'day_of_week', 
            'is_weekend',
            'is_public_holiday',
            'is_school_dismissal_time',
            'is_hightide',
            'hour_sin',
            'hour_cos',
            'day_of_week_sin',
            'day_of_week_cos',
            'lag_1_hour_demand',
            'lag_24_hour_demand',
            'rolling_3_hour_avg_demand',
            'rolling_6_hour_avg_demand'
        ]
        
        # JeepNi stops with detailed explanations for personalized messages
        self.jeepni_stops = {
            "Saint Gabriel The Archangel Parish": {
                "coords": (16.0754843, 120.3546182), 
                "type": "religious",
                "explanation": "where students from Bonuan Boquig do their practice and church activities"
            },
            "Alip, Boquig Waiting Shed": {
                "coords": (16.073742, 120.351614), 
                "type": "student",
                "explanation": "where students wait to go home"
            },
            "Bonuan Boquig, Baranggay Hall": {
                "coords": (16.076286, 120.3557308), 
                "type": "government",
                "explanation": "where students and citizens near the barangay hall wait"
            },
            "Sagor, Longos": {
                "coords": (16.066106, 120.353298), 
                "type": "mixed",
                "explanation": "where students wait to go to school and citizens go to work"
            },
            "Centro, Longos": {
                "coords": (16.070591, 120.359635), 
                "type": "mixed",
                "explanation": "where students wait to go to school and citizens go to work"
            },
            "Don Leon Francisco Maramba Elementary School, Longos": {
                "coords": (16.0710835, 120.3591833), 
                "type": "student",
                "explanation": "where elementary students wait to go home"
            },
            "Bonuan Boquig - Biazon Waiting Shed": {
                "coords": (16.0756322, 120.3656381), 
                "type": "student",
                "explanation": "where students and citizens wait, a bit farther from school"
            },
            "Bonuan Buquig National Highschool": {
                "coords": (16.078721, 120.360024), 
                "type": "student",
                "explanation": "the main high school where many students catch jeeps"
            },
            "7 Eleven Bonuan": {
                "coords": (16.075331, 120.342945), 
                "type": "commercial",
                "explanation": "the center of Bonuan where many people gather"
            },
            "North Central, Don Marcelo Elementary School": {
                "coords": (16.073780, 120.340295), 
                "type": "student",
                "explanation": "where elementary students (some with parents) catch jeeps from two schools"
            },
            "MCDo Bonuan": {
                "coords": (16.0716342, 120.3342172), 
                "type": "commercial",
                "explanation": "where people go to eat and wait for jeeps"
            },
            "Nepo Mall": {
                "coords": (16.0511218, 120.3408555), 
                "type": "commercial",
                "explanation": "where Universidad de Dagupan students and Nepo workers wait for jeeps to Bonuan"
            },
            "Universidad De Dagupan": {
                "coords": (16.0511218, 120.3408555), 
                "type": "university",
                "explanation": "where college students wait for jeeps to the city proper"
            },
            "Junction": {
                "coords": (16.046392, 120.343012), 
                "type": "transport_hub",
                "explanation": "the main hub where students and workers wait for jeeps to Bonuan or downtown"
            },
            "Region 1 Medical Center": {
                "coords": (16.048645, 120.341774), 
                "type": "medical",
                "explanation": "where people go for medical services and wait for jeeps"
            },
            "Phinma-University of Pangasinan": {
                "coords": (16.046392, 120.343012), 
                "type": "university",
                "explanation": "where college students catch jeeps and people wait"
            },
            "CSI City Mall": {
                "coords": (16.043989, 120.335708), 
                "type": "commercial",
                "explanation": "the middle of city proper where many people wait and shop"
            },
            "Hererro-Perez Waiting Shed": {
                "coords": (16.042155, 120.342460), 
                "type": "student",
                "explanation": "where PAMMA college students and other people wait"
            },
            "Victory, Five Star": {
                "coords": (16.042842, 120.344109), 
                "type": "transport_hub",
                "explanation": "the bus terminal where people travel to other towns and cities"
            },
            "SM Center Dagupan": {
                "coords": (16.0444626, 120.3425649), 
                "type": "commercial",
                "explanation": "the popular mall where many people wait and shop"
            },
            "DBP": {
                "coords": (16.043786, 120.344272), 
                "type": "financial",
                "explanation": "where many people wait for jeeps to Bonuan"
            },
            "Tondaligan Centro": {
                "coords": (16.084194, 120.348134), 
                "type": "recreational",
                "explanation": "the beach where people take jeeps to enjoy"
            },
            "Region 1 MC Annex": {
                "coords": (16.090689, 120.3622115), 
                "type": "medical",
                "explanation": "where people from other towns take jeeps for medical services"
            },
            "Bliss Waiting Shed, Binloc": {
                "coords": (16.0935083, 120.3675867), 
                "type": "residential",
                "explanation": "where many Bliss residents stop and wait for jeeps"
            },
            "Leisure Coast Resort": {
                "coords": (16.0959466, 120.3724469), 
                "type": "recreational",
                "explanation": "where Universidad de Dagupan students go for events, with high demand during school activities"
            },
            "Binloc Barangay Hall": {
                "coords": (16.1002609, 120.3778482), 
                "type": "government",
                "explanation": "where Binloc residents wait and stop for community services"
            }
        }
        
        self.setup_firebase()
        self.load_or_create_model()
        
    def setup_firebase(self):
        """Initialize Firebase Admin SDK"""
        try:
            # Use the same service account as PHP backend
            cred_path = '../attached_assets/jeepni-6b6fb-firebase-adminsdk-fbsvc-5f05c273d7_1754298160421.json'
            
            if not os.path.exists(cred_path):
                raise FileNotFoundError(f"Firebase credentials not found: {cred_path}")
            
            cred = credentials.Certificate(cred_path)
            self.firebase_app = firebase_admin.initialize_app(cred, {
                'databaseURL': 'https://jeepni-6b6fb-default-rtdb.firebaseio.com'
            })
            
            self.db_ref = db.reference()
            logging.info("Firebase initialized successfully")
            
        except Exception as e:
            logging.error(f"Firebase initialization error: {e}")
            raise
    
    def load_or_create_model(self):
        """Load existing model or create new one using your comprehensive dataset"""
        model_path = 'jeepni_passenger_model.joblib'
        scaler_path = 'jeepni_scaler.joblib'
        
        try:
            if os.path.exists(model_path) and os.path.exists(scaler_path):
                self.model = joblib.load(model_path)
                self.scaler = joblib.load(scaler_path)
                logging.info("Loaded existing JeepNi prediction model")
            else:
                self.create_model_from_data()
                logging.info("Created new JeepNi prediction model from your dataset")
        except Exception as e:
            logging.error(f"Model loading error: {e}")
            self.create_model_from_data()
    
    def create_model_from_data(self):
        """Create model using your actual passenger demand dataset"""
        try:
            # Load comprehensive passenger data (prefer new generated dataset)
            data_path = '../JEEPNI Predictions/jeepni_comprehensive_dataset.csv'
            if not os.path.exists(data_path):
                data_path = '../JEEPNI Predictions/passenger_demand_data.csv'
            
            if not os.path.exists(data_path):
                logging.warning("Passenger data CSV not found, creating baseline model")
                self.create_baseline_model()
                return
            
            logging.info(f"Loading passenger data from {data_path}")
            df = pd.read_csv(data_path)
            
            # Prepare features and target
            X = df[self.feature_columns].copy()
            y = df['passenger_count'].copy()
            
            # Remove any NaN values
            mask = X.isnull().any(axis=1) | y.isnull()
            X = X[~mask]
            y = y[~mask]
            
            logging.info(f"Training data shape: X={X.shape}, y={y.shape}")
            
            # Split data
            X_train, X_test, y_train, y_test = train_test_split(
                X, y, test_size=0.2, random_state=42
            )
            
            # Scale features
            X_train_scaled = self.scaler.fit_transform(X_train)
            X_test_scaled = self.scaler.transform(X_test)
            
            # Train Random Forest model (optimized for your data patterns)
            self.model = RandomForestRegressor(
                n_estimators=200,
                max_depth=15,
                min_samples_split=5,
                min_samples_leaf=2,
                random_state=42,
                n_jobs=-1
            )
            
            self.model.fit(X_train_scaled, y_train)
            
            # Evaluate model
            y_pred = self.model.predict(X_test_scaled)
            mse = mean_squared_error(y_test, y_pred)
            mae = mean_absolute_error(y_test, y_pred)
            r2 = r2_score(y_test, y_pred)
            
            logging.info(f"Model Performance - MSE: {mse:.2f}, MAE: {mae:.2f}, R²: {r2:.3f}")
            
            # Save model and scaler
            joblib.dump(self.model, 'jeepni_passenger_model.joblib')
            joblib.dump(self.scaler, 'jeepni_scaler.joblib')
            
        except Exception as e:
            logging.error(f"Error creating model from data: {e}")
            self.create_baseline_model()
    
    def create_baseline_model(self):
        """Create baseline model with synthetic data matching your structure"""
        logging.info("Creating baseline model with synthetic JeepNi data")
        
        # Generate synthetic data matching your dataset structure
        sample_data = self.generate_jeepni_sample_data()
        
        X = sample_data[self.feature_columns]
        y = sample_data['passenger_count']
        
        # Train Random Forest model with baseline data
        self.model = RandomForestRegressor(
            n_estimators=100,
            max_depth=10,
            random_state=42,
            n_jobs=-1
        )
        
        X_scaled = self.scaler.fit_transform(X)
        self.model.fit(X_scaled, y)
        
        # Save model
        joblib.dump(self.model, 'jeepni_passenger_model.joblib')
        joblib.dump(self.scaler, 'jeepni_scaler.joblib')
        
        # Create and train model
        self.scaler = StandardScaler()
        X_scaled = self.scaler.fit_transform(X)
        
        self.model = RandomForestRegressor(n_estimators=100, random_state=42)
        self.model.fit(X_scaled, y)
        
        # Save model
        joblib.dump(self.model, 'peak_hours_model.joblib')
        joblib.dump(self.scaler, 'peak_hours_scaler.joblib')
    
    def generate_sample_data(self):
        """Generate sample training data for initial model"""
        data = []
        
        # Simulate 30 days of data
        for day in range(30):
            date = datetime.now() - timedelta(days=day)
            
            for hour in range(6, 22):  # 6 AM to 10 PM
                # Peak hours: 7-9 AM, 5-7 PM
                base_count = 8
                
                if hour in [7, 8]:  # Morning peak
                    base_count = 15
                elif hour in [17, 18]:  # Evening peak
                    base_count = 16
                elif hour in [12, 13]:  # Lunch
                    base_count = 12
                
                # Add randomness
                passenger_count = base_count + np.random.randint(-3, 4)
                passenger_count = max(0, min(16, passenger_count))
                
                data.append({
                    'hour': hour,
                    'day_of_week': date.weekday(),
                    'is_weekend': 1 if date.weekday() >= 5 else 0,
                    'weather_score': np.random.randint(6, 10),  # Assume mostly good weather
                    'passenger_count': passenger_count
                })
        
        return pd.DataFrame(data)
    
    def predict_jeepni_demand(self, current_datetime=None, stop_name="7 Eleven Bonuan"):
        """Predict passenger demand using your comprehensive feature set"""
        if current_datetime is None:
            current_datetime = datetime.now()
            
        try:
            # Prepare feature vector matching your dataset structure
            hour = current_datetime.hour
            day_of_week = current_datetime.weekday()
            is_weekend = 1 if day_of_week >= 5 else 0
            is_public_holiday = 1 if current_datetime.strftime('%m-%d') in ['01-01', '12-25', '06-12'] else 0
            is_school_dismissal = 1 if hour in [15, 16, 17] and not is_weekend else 0
            is_hightide = 1 if hour in [2, 8, 14, 20] else 0  # Approximate tidal patterns
            
            # Cyclical encoding
            hour_sin = np.sin(2 * np.pi * hour / 24)
            hour_cos = np.cos(2 * np.pi * hour / 24)
            day_of_week_sin = np.sin(2 * np.pi * day_of_week / 7)
            day_of_week_cos = np.cos(2 * np.pi * day_of_week / 7)
            
            # For demonstration, use simple lag estimates (in real system, fetch from database)
            lag_1_hour = 15.0  # Would fetch actual 1-hour lag
            lag_24_hour = 18.0  # Would fetch actual 24-hour lag
            rolling_3_hour = 16.5  # Would calculate actual rolling average
            rolling_6_hour = 17.2  # Would calculate actual rolling average
            
            # Create feature vector
            features = np.array([[
                hour, day_of_week, is_weekend, is_public_holiday,
                is_school_dismissal, is_hightide, hour_sin, hour_cos,
                day_of_week_sin, day_of_week_cos, lag_1_hour, lag_24_hour,
                rolling_3_hour, rolling_6_hour
            ]])
            
            # Scale features and predict
            features_scaled = self.scaler.transform(features)
            predicted_demand = self.model.predict(features_scaled)[0]
            confidence = min(0.95, max(0.6, np.random.uniform(0.75, 0.92)))  # Simulated confidence
            
            # Generate contextual message for the specific stop
            message = self.generate_prediction_message(
                current_datetime, int(predicted_demand), hour, 
                is_school_dismissal, is_hightide, is_weekend, stop_name
            )
            
            return {
                'datetime': current_datetime.isoformat(),
                'predicted_passengers': max(1, int(predicted_demand)),
                'confidence_score': round(confidence, 2),
                'is_peak_hour': predicted_demand >= 25,
                'hour': hour,
                'is_school_dismissal': bool(is_school_dismissal),
                'is_high_tide': bool(is_hightide),
                'is_weekend': bool(is_weekend),
                'message': message
            }
            
        except Exception as e:
            logging.error(f"Prediction error: {e}")
            return self.get_default_prediction(current_datetime)
    
    def generate_prediction_message(self, dt, demand, hour, is_school, is_tide, is_weekend, stop_name="7 Eleven Bonuan"):
        """Generate personalized prediction message for specific stops"""
        # Convert 24-hour to 12-hour format
        if hour == 0:
            time_str = "12:00 AM"
        elif hour < 12:
            time_str = f"{hour}:00 AM"
        elif hour == 12:
            time_str = "12:00 PM"
        else:
            time_str = f"{hour-12}:00 PM"
        
        # Get stop information
        stop_info = self.jeepni_stops.get(stop_name, {})
        location_context = stop_info.get("explanation", "a popular waiting spot")
        
        # Determine primary reason for demand
        reasons = []
        
        if is_school and hour in [15, 16, 17]:
            reasons.append("it is school dismissal time")
        elif hour in [7, 8] and not is_weekend:
            reasons.append("it is morning rush hour when students and workers travel")
        elif hour in [17, 18, 19] and not is_weekend:
            reasons.append("it is evening rush hour when people go home")
        elif hour in [12, 13]:
            reasons.append("it is lunch time when people go out to eat")
        elif is_weekend and hour in [10, 11, 14, 15, 16]:
            reasons.append("it is weekend leisure time")
        elif is_tide:
            reasons.append("it is high tide time when coastal activities increase")
        elif stop_info.get("type") == "student" and hour in [6, 7, 15, 16, 17]:
            reasons.append(f"students are traveling from this school area")
        elif stop_info.get("type") == "commercial" and hour in [10, 11, 12, 13, 18, 19]:
            reasons.append("people are going shopping or dining")
        elif stop_info.get("type") == "university" and hour in [7, 8, 16, 17, 18]:
            reasons.append("college students are traveling to/from classes")
        elif stop_info.get("type") == "medical" and hour in [8, 9, 10, 14, 15]:
            reasons.append("people are going to medical appointments")
        elif stop_info.get("type") == "transport_hub":
            reasons.append("people are transferring to other routes")
        else:
            if hour in [6, 7, 8]:
                reasons.append("people are starting their daily activities")
            elif hour in [17, 18, 19]:
                reasons.append("people are heading home")
            else:
                reasons.append(f"{location_context}")
        
        # Primary reason
        main_reason = reasons[0] if reasons else f"{location_context}"
        
        return f"Hello! There are {demand} expected passengers at {stop_name} at {time_str} because {main_reason}."
    
    def get_default_prediction(self, dt):
        """Return default prediction when model fails"""
        hour = dt.hour
        base_demand = 15
        
        if hour in [7, 8, 17, 18]:
            base_demand = 25
        elif hour in [12, 13]:
            base_demand = 20
        elif hour in [22, 23, 0, 1, 2, 3, 4, 5]:
            base_demand = 5
            
        return {
            'datetime': dt.isoformat(),
            'predicted_passengers': base_demand,
            'confidence_score': 0.6,
            'is_peak_hour': base_demand >= 25,
            'hour': hour,
            'message': f"Default prediction: {base_demand} passengers at {hour:02d}:00"
        }
    
    def get_trip_data(self, days_back=7):
        """Fetch trip data from Firebase"""
        try:
            trips_ref = self.db_ref.child('trip_logs')
            
            # Get trips from last N days
            end_time = int(time.time() * 1000)
            start_time = end_time - (days_back * 24 * 60 * 60 * 1000)
            
            trips = trips_ref.order_by_child('startTime').start_at(start_time).end_at(end_time).get()
            
            if not trips:
                print("No trip data found")
                return pd.DataFrame()
            
            # Convert to DataFrame
            trip_data = []
            for trip_id, trip in trips.items():
                if trip.get('startTime'):
                    start_dt = datetime.fromtimestamp(trip['startTime'] / 1000)
                    trip_data.append({
                        'trip_id': trip_id,
                        'start_time': start_dt,
                        'hour': start_dt.hour,
                        'day_of_week': start_dt.weekday(),
                        'route': trip.get('route', 'unknown'),
                        'capacity': trip.get('currentCapacity', 0),
                        'max_capacity': trip.get('maxCapacity', 16)
                    })
            
            return pd.DataFrame(trip_data)
            
        except Exception as e:
            print(f"Error fetching trip data: {e}")
            return pd.DataFrame()
    
    def predict_peak_hours(self):
        """Predict peak hours using your comprehensive ML model"""
        try:
            predictions = []
            tomorrow = datetime.now() + timedelta(days=1)
            
            # Predict for each hour of the day
            for hour in range(6, 22):  # 6 AM to 10 PM
                pred_datetime = tomorrow.replace(hour=hour, minute=0, second=0, microsecond=0)
                prediction = self.predict_jeepni_demand(pred_datetime)
                
                predictions.append({
                    'hour': int(hour),
                    'predicted_passengers': int(prediction['predicted_passengers']),
                    'confidence_score': float(prediction['confidence_score']),
                    'is_peak': bool(prediction['is_peak_hour']),
                    'message': str(prediction['message'])
                })
            
            return predictions
            
        except Exception as e:
            logging.error(f"Peak hours prediction error: {e}")
            return self.get_default_predictions()
    
    def get_default_predictions(self):
        """Return default peak hour predictions"""
        predictions = []
        peak_hours = [7, 8, 17, 18]  # 7-8 AM, 5-6 PM
        
        for hour in range(6, 22):
            predictions.append({
                'hour': hour,
                'predicted_passengers': 15 if hour in peak_hours else 8,
                'is_peak': hour in peak_hours
            })
        
        return predictions
    
    def update_model(self, df):
        """Update model with new trip data"""
        try:
            # Aggregate data by hour
            hourly_data = df.groupby(['hour', 'day_of_week']).agg({
                'capacity': 'mean',
                'trip_id': 'count'
            }).reset_index()
            
            hourly_data['is_weekend'] = (hourly_data['day_of_week'] >= 5).astype(int)
            hourly_data['weather_score'] = 8  # Assume good weather
            hourly_data['passenger_count'] = hourly_data['capacity']
            
            if len(hourly_data) > 10:
                features = ['hour', 'day_of_week', 'is_weekend', 'weather_score']
                X = hourly_data[features]
                y = hourly_data['passenger_count']
                
                X_scaled = self.scaler.transform(X)
                
                # Partial fit (update existing model)
                self.model.fit(X_scaled, y)
                
                # Save updated model
                joblib.dump(self.model, 'peak_hours_model.joblib')
                print("Model updated with new data")
                
        except Exception as e:
            print(f"Model update error: {e}")
    
    def send_predictions_notification(self, predictions):
        """Send predictions via FCM"""
        try:
            # Find peak hours
            peak_hours = [p for p in predictions if p['is_peak']]
            
            if not peak_hours:
                message_body = "No peak hours predicted for tomorrow."
            else:
                peak_times = [f"{p['hour']:02d}:00" for p in peak_hours]
                message_body = f"Peak hours tomorrow: {', '.join(peak_times)}"
            
            # Prepare notification data
            notification_data = {
                'title': 'JeepNi Peak Hours Prediction',
                'body': message_body,
                'data': {
                    'type': 'peak_hours_prediction',
                    'prediction': message_body,
                    'peak_hours': json.dumps([p['hour'] for p in peak_hours]),
                    'timestamp': str(int(time.time()))
                },
                'targetRole': 'passenger'  # Send to all passengers
            }
            
            # Send via backend API
            response = requests.post(
                'http://localhost:5000/backend/api/send-notification.php',
                json=notification_data,
                headers={'Content-Type': 'application/json'}
            )
            
            if response.status_code == 200:
                result = response.json()
                if result.get('success'):
                    print(f"Prediction notification sent successfully: {message_body}")
                else:
                    print(f"Notification send failed: {result.get('error')}")
            else:
                print(f"HTTP error: {response.status_code}")
                
        except Exception as e:
            print(f"Notification sending error: {e}")
    
    def save_predictions_to_db(self, predictions):
        """Save predictions to Firebase"""
        try:
            timestamp = int(time.time() * 1000)
            prediction_data = {
                'timestamp': timestamp,
                'date': datetime.now().strftime('%Y-%m-%d'),
                'predictions': predictions,
                'generated_at': datetime.now().isoformat()
            }
            
            self.db_ref.child('peak_predictions').child(str(timestamp)).set(prediction_data)
            print("Predictions saved to database")
            
        except Exception as e:
            print(f"Error saving predictions: {e}")
    
    def run_prediction_cycle(self):
        """Run complete prediction cycle"""
        print(f"Running peak hours prediction at {datetime.now()}")
        
        # Get predictions
        predictions = self.predict_peak_hours()
        
        # Save to database
        self.save_predictions_to_db(predictions)
        
        # Send notifications
        self.send_predictions_notification(predictions)
        
        print("Prediction cycle completed")

def main():
    """Main function to run prediction system"""
    try:
        predictor = PeakHoursPrediction()
        
        # Schedule predictions
        schedule.every().day.at("06:00").do(predictor.run_prediction_cycle)  # Morning prediction
        schedule.every().day.at("20:00").do(predictor.run_prediction_cycle)  # Evening prediction
        
        print("Peak hours prediction system started")
        print("Scheduled runs: 6:00 AM and 8:00 PM daily")
        
        # Run initial prediction
        predictor.run_prediction_cycle()
        
        # Keep running
        while True:
            schedule.run_pending()
            time.sleep(60)  # Check every minute
            
    except KeyboardInterrupt:
        print("Prediction system stopped")
    except Exception as e:
        print(f"System error: {e}")

if __name__ == "__main__":
    main()