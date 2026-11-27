<?php
require_once __DIR__ . '/../config/config.php';

// ================================================================
// 1. SMS REMINDER ADAPTER (Semaphore SMS API)
// ================================================================
interface ReminderTarget {
    public function sendScheduleAlert(string $recipient, string $message): array;
}

class ExternalSmsGateway {
    public function postSms(string $apiKey, string $number, string $body): array {
        if (SMS_LIVE_MODE && $apiKey !== 'YOUR_SEMAPHORE_API_KEY_HERE') {
            $ch = curl_init(SMS_API_ENDPOINT);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_POSTFIELDS     => http_build_query([
                    'apikey'  => $apiKey,
                    'number'  => $number,
                    'message' => $body
                ])
            ]);
            $response = curl_exec($ch);
            curl_close($ch);
            return ['gateway' => 'Semaphore Live API', 'status' => 'SENT', 'raw' => $response];
        }

        // Sandbox response para dili mohunong ang system kung walay paid SMS credits
        return [
            'gateway'   => 'Semaphore SMS API (Sandbox Mode)',
            'auth_used' => 'API-Key ' . substr($apiKey, 0, 6) . '****',
            'recipient' => $number,
            'message'   => $body,
            'status'    => 'DISPATCHED'
        ];
    }
}

class SmsReminderAdapter implements ReminderTarget {
    private ExternalSmsGateway $gateway;

    public function __construct() {
        $this->gateway = new ExternalSmsGateway();
    }

    public function sendScheduleAlert(string $recipient, string $message): array {
        return $this->gateway->postSms(SMS_API_KEY, $recipient, $message);
    }
}

// ================================================================
// 2. DRUG REFERENCE ADAPTER (OpenFDA REST API)
// ================================================================
interface DrugReferenceTarget {
    public function lookupMedicine(string $genericName): array;
}

class OpenFdaDrugApi {
    public function fetchRawFdaJson(string $query): ?array {
        $params = '?search=openfda.generic_name:"' . urlencode($query) . '"&limit=1';
        if (OPENFDA_API_KEY !== '') {
            $params .= '&api_key=' . urlencode(OPENFDA_API_KEY);
        }
        $ch = curl_init(DRUG_REFERENCE_API_URL . $params);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
        return $raw ? json_decode($raw, true) : null;
    }
}

class DrugReferenceAdapter implements DrugReferenceTarget {
    private OpenFdaDrugApi $fdaApi;

    public function __construct() {
        $this->fdaApi = new OpenFdaDrugApi();
    }

    public function lookupMedicine(string $genericName): array {
        $data = $this->fdaApi->fetchRawFdaJson($genericName);

        if (isset($data['results'][0])) {
            $item = $data['results'][0];
            return [
                'source'       => 'OpenFDA Live Drug Reference API',
                'generic_name' => $item['openfda']['generic_name'][0] ?? strtoupper($genericName),
                'brand_name'   => $item['openfda']['brand_name'][0] ?? 'Generic Formulation',
                'purpose'      => $item['purpose'][0] ?? ($item['indications_and_usage'][0] ?? 'Therapeutic clinical use'),
                'warnings'     => substr($item['warnings'][0] ?? 'Follow physician dosage instructions.', 0, 220) . '...'
            ];
        }

        return [
            'source'       => 'MedQueue Drug Reference Adapter (Offline Fallback)',
            'generic_name' => strtoupper($genericName),
            'brand_name'   => 'Standard Clinic Formulary',
            'purpose'      => 'Verified outpatient symptomatic & therapeutic treatment.',
            'warnings'     => 'Verify patient allergy history in EMR before dispensing.'
        ];
    }
}

// ================================================================
// 3. MAP GEOCODING ADAPTER (OpenStreetMap Nominatim API)
// ================================================================
interface MapGeocodeTarget {
    public function geocodeAddress(string $address): array;
}

class NominatimMapApi {
    public function searchPlace(string $query): ?array {
        $url = MAP_GEOCODE_API_URL . '?format=json&limit=1&q=' . urlencode($query);
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER     => ['User-Agent: MedQueue-Clinic-App/1.0']
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
        return $raw ? json_decode($raw, true) : null;
    }
}

class ClinicMapAdapter implements MapGeocodeTarget {
    private NominatimMapApi $mapApi;

    public function __construct() {
        $this->mapApi = new NominatimMapApi();
    }

    public function geocodeAddress(string $address): array {
        $res = $this->mapApi->searchPlace($address);
        if (!empty($res[0]['lat']) && !empty($res[0]['lon'])) {
            return [
                'found'     => true,
                'latitude'  => (float)$res[0]['lat'],
                'longitude' => (float)$res[0]['lon'],
                'display'   => $res[0]['display_name']
            ];
        }
        // Fallback coordinates (Davao Oriental / Mati area)
        return [
            'found'     => false,
            'latitude'  => 6.9551,
            'longitude' => 126.2166,
            'display'   => $address . ' (Default Clinic Coordinates)'
        ];
    }
}
?>