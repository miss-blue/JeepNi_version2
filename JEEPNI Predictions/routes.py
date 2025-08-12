from flask import render_template, request, jsonify, redirect, url_for, flash
from app import app, db
from models import JeepneyStop, Prediction, UserNumber, ModelMetrics, initialize_default_data
from firebase_service import send_predictions_to_all_users
from datetime import datetime, date
import logging

# Initialize default data on first run
with app.app_context():
    initialize_default_data()

@app.route('/')
def dashboard():
    """Main admin dashboard"""
    # Get today's predictions
    today = date.today()
    predictions = Prediction.query.filter_by(prediction_date=today).all()
    
    # Get registered users count
    users_count = UserNumber.query.filter_by(is_active=True).count()
    
    # Get model metrics
    model_metrics = ModelMetrics.query.filter_by(is_active=True).first()
    
    # Get total predictions sent today
    sent_count = Prediction.query.filter_by(prediction_date=today, is_sent=True).count()
    
    return render_template('dashboard.html', 
                         predictions=predictions,
                         users_count=users_count,
                         model_metrics=model_metrics,
                         sent_count=sent_count,
                         today=today)

@app.route('/api/predictions/today')
def get_today_predictions():
    """API endpoint to get today's predictions"""
    today = date.today()
    predictions = Prediction.query.filter_by(prediction_date=today).all()
    return jsonify([p.to_dict() for p in predictions])

@app.route('/api/predictions/send', methods=['POST'])
def send_predictions():
    """Send today's predictions to all registered users"""
    try:
        today = date.today()
        predictions = Prediction.query.filter_by(prediction_date=today, is_sent=False).all()
        
        if not predictions:
            return jsonify({'error': 'No unsent predictions found for today'}), 400
        
        # Send via Firebase
        result = send_predictions_to_all_users(predictions)
        
        if result['success']:
            # Mark predictions as sent
            for prediction in predictions:
                prediction.is_sent = True
                prediction.sent_at = datetime.utcnow()
            db.session.commit()
            
            return jsonify({
                'success': True,
                'message': f'Successfully sent {len(predictions)} predictions to {result["users_count"]} users'
            })
        else:
            return jsonify({'error': result['error']}), 500
            
    except Exception as e:
        logging.error(f"Error sending predictions: {str(e)}")
        return jsonify({'error': str(e)}), 500

@app.route('/api/users')
def get_users():
    """Get all registered users"""
    users = UserNumber.query.filter_by(is_active=True).all()
    return jsonify([u.to_dict() for u in users])

@app.route('/api/users', methods=['POST'])
def add_user():
    """Add a new user number"""
    try:
        data = request.get_json()
        phone_number = data.get('phone_number')
        
        if not phone_number:
            return jsonify({'error': 'Phone number is required'}), 400
        
        # Check if user already exists
        existing_user = UserNumber.query.filter_by(phone_number=phone_number).first()
        if existing_user:
             if existing_user.is_active:
                return jsonify({'error': 'User already exists'}), 400
             else:
                existing_user.is_active = True
                db.session.commit()
                return jsonify({'success': True, 'user': existing_user.to_dict(), 'message': 'User reactivated'})
        
        user = UserNumber(phone_number=phone_number)
        db.session.add(user)
        db.session.commit()
        
        return jsonify({'success': True, 'user': user.to_dict()})
        
    except Exception as e:
        logging.error(f"Error adding user: {str(e)}")
        return jsonify({'error': str(e)}), 500

@app.route('/api/users/<int:user_id>', methods=['DELETE'])
def delete_user(user_id):
    """Delete a user"""
    try:
        user = UserNumber.query.get_or_404(user_id)
        user.is_active = False
        db.session.commit()
        
        return jsonify({'success': True, 'message': 'User deactivated successfully'})
        
    except Exception as e:
        logging.error(f"Error deleting user: {str(e)}")
        return jsonify({'error': str(e)}), 500

@app.route('/api/stops')
def get_stops():
    """Get all jeepney stops"""
    stops = JeepneyStop.query.all()
    return jsonify([s.to_dict() for s in stops])

@app.route('/api/model/metrics')
def get_model_metrics():
    """Get current model metrics"""
    metrics = ModelMetrics.query.filter_by(is_active=True).first()
    return jsonify(metrics.to_dict() if metrics else {})

@app.route('/api/predictions/generate', methods=['POST'])
def manual_generate_predictions():
    """Manually trigger prediction generation"""
    try:
        from scheduler import generate_daily_predictions
        result = generate_daily_predictions()
        
        if result['success']:
            return jsonify({
                'success': True,
                'message': f'Generated {result["count"]} predictions successfully'
            })
        else:
            return jsonify({'error': result['error']}), 500
            
    except Exception as e:
        logging.error(f"Error generating predictions: {str(e)}")
        return jsonify({'error': str(e)}), 500

@app.errorhandler(404)
def not_found(error):
    return jsonify({'error': 'Not found'}), 404

@app.errorhandler(500)
def internal_error(error):
    db.session.rollback()
    return jsonify({'error': 'Internal server error'}), 500
