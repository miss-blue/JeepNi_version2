import logging
from datetime import datetime, date, timedelta
from app import app, db
from models import JeepneyStop, Prediction, ModelMetrics
from ml_pipeline import generate_prediction_for_stop
from apscheduler.triggers.cron import CronTrigger

def generate_daily_predictions():
    """Generate predictions for all stops for today"""
    try:
        with app.app_context():
            today = date.today()
            
            # Check if predictions already exist for today
            existing_predictions = Prediction.query.filter_by(prediction_date=today).all()
            if existing_predictions:
                logging.info(f"Deleting {len(existing_predictions)} existing predictions for {today}")
                # Delete existing predictions to regenerate fresh ones
                for prediction in existing_predictions:
                    db.session.delete(prediction)
                db.session.commit()
            
            # Get all stops
            stops = JeepneyStop.query.all()
            predictions_created = 0
            
            for stop in stops:
                try:
                    # Generate prediction for this stop
                    prediction_data = generate_prediction_for_stop(stop, today)
                    
                    if prediction_data:
                        # Create prediction record
                        prediction = Prediction(
                            stop_id=stop.id,
                            prediction_date=today,
                            predicted_passengers=prediction_data['predicted_passengers'],
                            peak_hour=prediction_data['peak_hour'],
                            confidence_score=prediction_data['confidence_score'],
                            is_school_dismissal=prediction_data['is_school_dismissal'],
                            is_high_tide=prediction_data['is_high_tide'],
                            is_public_holiday=prediction_data['is_public_holiday'],
                            is_weekend=prediction_data['is_weekend'],
                            message=prediction_data['message']
                        )
                        
                        db.session.add(prediction)
                        predictions_created += 1
                        
                except Exception as e:
                    logging.error(f"Error generating prediction for stop {stop.name}: {str(e)}")
                    continue
            
            db.session.commit()
            logging.info(f"Generated {predictions_created} predictions for {today}")
            
            return {'success': True, 'count': predictions_created}
            
    except Exception as e:
        logging.error(f"Error in generate_daily_predictions: {str(e)}")
        db.session.rollback()
        return {'success': False, 'error': str(e)}

def setup_daily_prediction_job(scheduler):
    """Setup the daily prediction generation job"""
    try:
        # Run every day at 6:00 AM
        scheduler.add_job(
            func=generate_daily_predictions,
            trigger=CronTrigger(hour=6, minute=0),
            id='daily_predictions',
            name='Generate Daily Predictions',
            replace_existing=True
        )
        
        logging.info("Daily prediction job scheduled for 6:00 AM")
        
        # Also generate predictions for today if none exist
        with app.app_context():
            today = date.today()
            existing_predictions = Prediction.query.filter_by(prediction_date=today).count()
            if existing_predictions == 0:
                logging.info("No predictions found for today, generating now...")
                generate_daily_predictions()
        
    except Exception as e:
        logging.error(f"Error setting up daily prediction job: {str(e)}")

def check_model_performance():
    """Check if model needs retraining based on performance"""
    try:
        with app.app_context():
            metrics = ModelMetrics.query.filter_by(is_active=True).first()
            
            if not metrics:
                logging.warning("No model metrics found")
                return
            
            # Check if model performance is below threshold
            if metrics.r2_score < 0.9 or metrics.rmse > 2.0:
                logging.warning(f"Model performance degraded: R² = {metrics.r2_score}, RMSE = {metrics.rmse}")
                # Here you could trigger model retraining
                
    except Exception as e:
        logging.error(f"Error checking model performance: {str(e)}")

# Export functions for external use
__all__ = ['generate_daily_predictions', 'setup_daily_prediction_job', 'check_model_performance']
