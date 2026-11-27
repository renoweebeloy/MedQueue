<?php
// 1. Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'medqueue');

// 2. Internal REST API Key (Required sa X-API-KEY header para sa CRUD APIs)
define('MEDQUEUE_API_KEY', 'MQ-API-KEY-2026-SECURE99');

// 3. External SMS Reminder API (Semaphore SMS)
define('SMS_API_KEY', 'YOUR_SEMAPHORE_API_KEY_HERE'); // Ilisi og tinuod nga key kung live
define('SMS_API_ENDPOINT', 'https://api.semaphore.co/api/v4/messages');
define('SMS_LIVE_MODE', false); // I-set og true kung naay paid Semaphore credits

// 4. External Drug Reference API (OpenFDA - Libre, walay bayad)
define('DRUG_REFERENCE_API_URL', 'https://api.fda.gov/drug/label.json');
define('OPENFDA_API_KEY', 'I-PASTE_DINHI_IMONG_OPENFDA_KEY'); // Optional key gikan sa open.fda.gov

// 5. External Map API (OpenStreetMap Nominatim Geocoding)
define('MAP_GEOCODE_API_URL', 'https://nominatim.openstreetmap.org/search');

// 6. Google OAuth 2.0 Credentials (Ilisi sa Google Cloud Console kung live)
define('GOOGLE_CLIENT_ID', '');
define('GOOGLE_CLIENT_SECRET', '');
define('GOOGLE_REDIRECT_URI', 'http://localhost/MedQueue/api/oauth_google.php');
?>