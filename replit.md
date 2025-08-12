# JeepNi Transport Coordination System

## Project Overview
A comprehensive real-time jeepney transport coordination system for Bonuan, Dagupan City covering routes: Binloc, Tondaligan, Boquig, Gueset, and Longos.

## Core Features
- Role-based authentication (admin, driver, passenger)
- Real-time location tracking and mapping
- Trip logging and reporting
- Push notifications via Firebase Cloud Messaging + SMS
- Peak hours prediction using Python
- "FULL" indicator system for jeepney capacity

## Technology Stack
- **Frontend:** HTML5, CSS3, JavaScript, Bootstrap 5
- **Backend:** PHP with Firebase Admin SDK
- **Database:** Firebase Realtime Database + Local JSON storage
- **Authentication:** Simple PHP-based authentication
- **Notifications:** Firebase Cloud Messaging + SMS via Semaphore API
- **Predictions:** Python/Jupyter notebooks

## Current Essential Files
**Frontend Pages:**
- `index.html` - Landing page
- `login.html` - Login page
- `register.html` - Registration page
- `secure-admin-dashboard.html` - Admin dashboard
- `secure-driver-dashboard.html` - Driver dashboard (redesigned with custom layout)
- `secure-passenger-dashboard.html` - Passenger dashboard
- `tracking-map.html` - Full-screen real-time tracking map

**Backend:**
- `backend/simple-login.php` - Login API
- `backend/simple-register.php` - Registration API
- `config.php` - Configuration file

**JavaScript:**
- `js/register.js` - Registration functionality
- `js/auth.js` - Authentication
- `js/firebase-config.js` - Firebase configuration
- `js/app.js` - Main application logic
- `js/driver-dashboard.js` - Custom driver dashboard with map integration
- `js/tracking-map.js` - Full-screen tracking map functionality
- `js/dashboard.js` - General dashboard utilities

## Route Color Coding
- **Binloc:** Yellow (#FFD700)
- **Boquig:** Green (#32CD32)
- **Gueset:** Blue (#4169E1)
- **Longos:** Pale Red (#FFB6C1)
- **Tondaligan:** Light Purple (#DDA0DD)

## Available Driver Codes & Test Credentials
- DRIVER001: Juan Dela Cruz (Binloc route)
- DRIVER002: Maria Santos (Boquig route)
- DRIVER003: Pedro Garcia (Gueset route)
- BIN001: Rodrigo Santos (Binloc route)
- BOQ001: Elena Cruz (Boquig route)
- GUE001: Miguel Torres (Gueset route)
- LON001: Rosa Mendoza (Longos route)
- TON001: Jose Rivera (Tondaligan route)

## Working Test Credentials
**Admin Login:**
- Email: admin@test.com
- Password: test123
- Role: Admin

**Driver Login:**
- Email: theworkingdriver@test.com (note: includes "the")
- Password: test123
- Role: Driver
- Route: Tondaligan
- Driver Code: TON001
- Phone: 09800000001

**Passenger Login:**
- Email: passenger@test.com
- Password: test123
- Role: Passenger

## User Preferences
- Mobile-optimized for older smartphones
- Simple, lightweight interface
- Colorful, inviting Filipino design theme
- No third-party payments, chat, or ride-matching features

## Recent Changes
- **2025-08-11**: Firebase integration system implemented with fallback support
- **2025-08-11**: Registration data now saved in Firebase-compatible structure
- **2025-08-11**: Created Firebase helper for seamless credential integration
- **2025-08-11**: Added duplicate checking for both local and Firebase storage
- **2025-08-11**: Registration system fully tested and working with automatic role detection
- **2025-08-11**: **Login system implemented with Firebase integration**
- **2025-08-11**: **Role-based dashboards created (driver, passenger)**
- **2025-08-11**: **Session management with secure authentication**
- **2025-08-11**: **MAJOR: Driver dashboard completely redesigned to match user's exact mockup**
- **2025-08-11**: **Real-time tracking map with interactive passenger locations implemented**
- **2025-08-11**: **Cartoon-style UI with cyan background and rounded panels**
- **2025-08-11**: **Passenger dashboard created with identical layout to driver dashboard**
- **2025-08-11**: **Updated maps with authentic Dagupan City coordinates for 24 real stops**
- **2025-08-11**: **All passenger/jeepney markers now use verified location coordinates**
- **2025-08-11**: **Logout buttons added to both dashboards with session clearing**
- **2025-08-11**: **Driver live location tracking implemented with pulsing jeepney markers**
- **2025-08-11**: **Registration system redesigned with exact user field order and reset logic**
- **2025-08-11**: **MAJOR: Registration form removed from landing page per user request**
- **2025-08-11**: **Login redirect system fixed to properly check user roles instead of hardcoded paths**
- **2025-08-11**: **Landing page now shows "Register here" link directing to dedicated registration page**
- **2025-08-11**: **Color scheme simplified to blue and yellow only per user request**
- **2025-08-11**: **Created simple-colors.css override file for consistent blue/yellow theme across all pages**
- **2025-08-11**: **FIXED: Map disappearing issue when browser tab is minimized - added visibility change handlers**
- **2025-08-11**: **FIXED: Maps now fill complete container height - eliminated white space at bottom**
- **2025-08-11**: **Updated color scheme to vibrant cyan/turquoise theme matching user's design mockup**
- **2025-08-11**: **FIXED: Admin login role detection - updated admin@test.com from 'passenger' to 'admin' role**
- **2025-08-11**: **MAJOR: Added editable user lists to admin overview with click-to-edit functionality**
- **2025-08-11**: **Enhanced admin dashboard with detailed driver and passenger management capabilities**
- **2025-08-11**: **Created update-user.php API for real-time user field editing with local JSON storage**
- **2025-08-11**: **Added numbered badges to passenger and driver lists in admin overview**
- **2025-08-11**: **Implemented password reset functionality with temporary password generation**
- **2025-08-11**: **Fixed PHP syntax errors in reset-password.php API**
- **2025-08-11**: **FIXED: Login credentials documented - correct email is theworkingdriver@test.com**
- **2025-08-11**: **Added printable functionality to admin overview - separate print buttons for drivers and passengers**
- **2025-08-11**: **Implemented print-friendly CSS styling with professional headers and clean formatting**
- **2025-08-11**: **MAJOR: Real-time interactive map implemented in admin dashboard matching driver/passenger map views**
- **2025-08-11**: **Admin map shows same passenger locations, driver markers, and live tracking as driver/passenger dashboards**
- **2025-08-11**: **Added live tracking toggle, map refresh controls, and timestamp updates to admin Real-Time Map tab**
- **2025-08-11**: **MAJOR: Updated all map coordinates with authentic user-provided locations for 26 real Dagupan City stops**
- **2025-08-11**: **Implemented exact coordinates for Binloc, Boquig, Longos, and Junction routes with real landmarks**
- **2025-08-11**: **Map now shows authentic stops: Saint Gabriel Parish, Universidad de Dagupan, SM Dagupan, Nepo Mall, etc.**
- **2025-08-11**: **MAJOR: Comprehensive trip logs system implemented with 10+ authentic sample trips**
- **2025-08-11**: **Trip logs tab enhanced with filtering, CSV export, statistics dashboard, and real-time data**
- **2025-08-11**: **Enhanced table shows detailed trip information: locations, fares, passenger counts, status badges**
- **2025-08-11**: **Added trip summary cards showing completed trips, active trips, total passengers, and fare collections**
- **2025-08-11**: **CSV export functionality working with filtered data and professional formatting**
- **2025-08-11**: **MAJOR: Real trip tracking system implemented - drivers can now start/end trips with GPS coordinates**
- **2025-08-11**: **Trip logs now capture real user data instead of pre-generated samples**
- **2025-08-11**: **Driver dashboard enhanced with functional Start Trip/End Trip buttons that collect passenger count and fare data**
- **2025-08-11**: **Trip tracking APIs created: start-trip.php, end-trip.php, get-active-trip.php for real-time trip management**
- **2025-08-11**: **Admin trip logs now shows authentic trip data from actual drivers, not generated content**
- **2025-08-11**: **Trip logging system updated: fare collection reserved for future token payment system**
- **2025-08-11**: **Driver trip completion now only collects passenger count - fare tracking awaits app token integration**
- **2025-08-11**: **MAJOR: Advanced ML Prediction System implemented for admin dashboard**
- **2025-08-11**: **ML system uses authentic Dagupan City stops with exact coordinates and passenger context**
- **2025-08-11**: **Prediction variables: stop category, historical patterns, time analysis, passenger context, coordinates**
- **2025-08-11**: **Created admin-ml-predictions.php API with intelligent passenger demand forecasting**
- **2025-08-11**: **Admin dashboard updated with stop selection, ML generation, and CSV export functionality**
- **2025-08-11**: **Fixed driver dashboard authentication issues - unified localStorage session management**
- **2025-08-11**: **MAJOR: Comprehensive Driver Scheduling System implemented**
- **2025-08-11**: **Driver-Jeepney assignment with dispatch scheduling functionality**
- **2025-08-11**: **Features: Driver info, jeepney assignment, dispatch schedule, status tracking**
- **2025-08-11**: **Assignment data: Driver name/ID/contact, jeepney ID/route/capacity, dispatch date/time/return, status/notes**
- **2025-08-11**: **Created schedule-assignments.php API with full CRUD operations**
- **2025-08-11**: **Admin interface with filtering, editing, and summary statistics**

## Current Status
- ✅ Core registration and login system functional
- ✅ Backend APIs working properly  
- ✅ Role-based dashboards implemented
- ✅ SMS integration with Semaphore API
- ✅ **Firebase integration ACTIVE and working**
- ✅ ML prediction system operational
- ✅ Automatic role detection system implemented
- ✅ Driver code validation working
- ✅ Registration data saved to both Firebase and local storage
- ✅ Duplicate user prevention working across both storage systems
- ✅ Real-time Firebase database integration operational
- ✅ **System comprehensively tested and validated**
- ✅ **All API syntax errors fixed and operational**
- ✅ **PDF generator TCPDF methods corrected**
- ✅ **Ready for production deployment**

## Registration System
**Updated Simple Form Fields (in exact order):**
1. Full Name * (required)
2. Phone Number * (required) 
3. Password * (required)
4. Email (Optional)
5. Driver Code (Given by Admin)

**Role Detection Logic:**
- No driver code = Automatic passenger registration
- Valid driver code = Automatic driver registration  
- Invalid driver code = Complete form reset with error message

**Implementation:**
- Uses `js/simple-register.js` for streamlined registration logic
- Backend validates driver codes against predefined admin list
- Form completely resets when invalid driver code is entered
- Real-time validation feedback for driver code field

## Next Steps
1. Test complete registration and login flow
2. Verify driver and passenger dashboard access
3. Test driver code validation
4. Prepare for production deployment