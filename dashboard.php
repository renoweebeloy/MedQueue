<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/patterns/CreationalPatterns.php';

$conn            = DatabaseSingleton::getInstance()->getConnection();
$role            = strtolower($_SESSION['role'] ?? 'patient');
$userProfile     = UserRoleFactory::createProfile($role);
$perms           = $userProfile->getPermissions();
$defaultTab      = $userProfile->getDefaultTab();
$lastLoginCookie = $_COOKIE['medqueue_last_login'] ?? 'First Session';
$branchCookie    = $_COOKIE['medqueue_branch'] ?? 'Main Campus School Clinic';
$authMethod      = $_SESSION['auth_method'] ?? 'Session + API Key';

$waitingCount = $conn->query("SELECT COUNT(*) AS c FROM appointments WHERE status='Waiting'")->fetch_assoc()['c'] ?? 0;
$totalQueue   = $conn->query("SELECT COUNT(*) AS c FROM appointments")->fetch_assoc()['c'] ?? 0;
$emrCount     = $conn->query("SELECT COUNT(*) AS c FROM medical_records")->fetch_assoc()['c'] ?? 0;
$lowStock     = $conn->query("SELECT COUNT(*) AS c FROM medicines WHERE stock_qty <= 25")->fetch_assoc()['c'] ?? 0;
$totalMeds    = $conn->query("SELECT COUNT(*) AS c FROM medicines")->fetch_assoc()['c'] ?? 0;

function can(string $p, array $perms): bool {
    return in_array($p, $perms, true);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MedQueue | <?= ucfirst($role) ?> Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        .nav-pills .nav-link { border-radius: 8px; color: #475569; padding: 10px 16px; transition: all 0.2s ease; }
        .nav-pills .nav-link.active { background-color: #0d6efd; box-shadow: 0 4px 12px rgba(13, 110, 253, 0.25); }
        .kpi-card { border: none; border-radius: 12px; transition: transform 0.2s; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); }
        .kpi-card:hover { transform: translateY(-3px); }
        .badge-status { font-size: 0.78rem; font-weight: 600; padding: 6px 12px; border-radius: 30px; }
        #clinicMap { height: 360px; border-radius: 12px; border: 1px solid #e2e8f0; z-index: 1; }
        .table { font-size: 0.9rem; }
        .btn-action { padding: 4px 8px; font-size: 0.80rem; }
    </style>
</head>
<body>

<!-- TOP NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark py-3 shadow-sm">
    <div class="container-fluid px-4">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2 text-white" href="#">
            <i class="bi bi-heart-pulse-fill text-danger fs-3"></i>
            <div>
                <span class="fw-bold m-0">MedQueue System</span>
                <div class="small fw-normal text-white-50 d-none d-sm-block" style="font-size: 0.70rem; margin-top: -3px;">
                    <?= htmlspecialchars($userProfile->getDashboardSubtitle()) ?>
                </div>
            </div>
        </a>
        <div class="d-flex align-items-center gap-3 text-white">
            <div class="text-end d-none d-md-block">
                <div class="fw-bold text-light"><?= htmlspecialchars($_SESSION['full_name']) ?> <?= $userProfile->getRoleBadge() ?></div>
                <div class="opacity-75" style="font-size: 0.72rem;">Auth: <?= htmlspecialchars($authMethod) ?></div>
            </div>
            <a href="logout.php" class="btn btn-outline-danger btn-sm px-3 fw-semibold"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 py-4">
    <!-- COOKIE & ROLE WORKSPACE BAR -->
    <div class="alert bg-white border shadow-sm rounded-4 d-flex flex-wrap justify-content-between align-items-center py-2 px-3 mb-4">
        <div class="small text-muted d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-shield-lock-fill text-primary fs-5"></i>
            <div>
                <strong>Active Role Workspace:</strong> <?= $userProfile->getRoleBadge() ?> &nbsp;|&nbsp;
                <strong>PHP Cookie Last Login:</strong> <?= htmlspecialchars($lastLoginCookie) ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 mt-2 mt-md-0">
            <label class="small fw-bold text-secondary mb-0">Clinic Branch Cookie:</label>
            <select id="branchSelect" class="form-select form-select-sm" style="width:auto;">
                <option <?= $branchCookie === 'Main Campus School Clinic' ? 'selected' : '' ?>>Main Campus School Clinic</option>
                <option <?= $branchCookie === 'City Rural Health Unit (RHU)' ? 'selected' : '' ?>>City Rural Health Unit (RHU)</option>
                <option <?= $branchCookie === 'Barangay Health Center' ? 'selected' : '' ?>>Barangay Health Center</option>
            </select>
            <button id="btnSaveBranch" class="btn btn-sm btn-primary px-3 fw-semibold">Save Cookie</button>
        </div>
    </div>

    <!-- ROLE-FILTERED KPI CARDS -->
    <div class="row g-3 mb-4">
        <?php if (can('view_queue', $perms)): ?>
        <div class="col-6 col-md-3">
            <div class="card kpi-card border-start border-warning border-4 p-2 bg-white">
                <div class="card-body py-2">
                    <div class="text-secondary small fw-semibold">WAITING IN QUEUE</div>
                    <h2 class="fw-bold text-dark m-0"><?= $waitingCount ?></h2>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card border-start border-primary border-4 p-2 bg-white">
                <div class="card-body py-2">
                    <div class="text-secondary small fw-semibold">TOTAL APPOINTMENTS</div>
                    <h2 class="fw-bold text-dark m-0"><?= $totalQueue ?></h2>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (can('view_emr', $perms)): ?>
        <div class="col-6 col-md-3">
            <div class="card kpi-card border-start border-success border-4 p-2 bg-white">
                <div class="card-body py-2">
                    <div class="text-secondary small fw-semibold"><?= $role === 'pharmacist' ? 'PATIENT PRESCRIPTIONS' : 'MEDICAL RECORDS (EMR)' ?></div>
                    <h2 class="fw-bold text-dark m-0"><?= $emrCount ?></h2>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (can('view_pharmacy', $perms)): ?>
        <?php if ($role === 'pharmacist'): ?>
        <div class="col-6 col-md-3">
            <div class="card kpi-card border-start border-info border-4 p-2 bg-white">
                <div class="card-body py-2">
                    <div class="text-secondary small fw-semibold">TOTAL MEDICINE ITEMS</div>
                    <h2 class="fw-bold text-dark m-0"><?= $totalMeds ?></h2>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <div class="col-6 col-md-3">
            <div class="card kpi-card border-start border-danger border-4 p-2 bg-white">
                <div class="card-body py-2">
                    <div class="text-secondary small fw-semibold">LOW STOCK MEDICINES (&le;25)</div>
                    <h2 class="fw-bold text-danger m-0"><?= $lowStock ?></h2>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ROLE-FILTERED NAVIGATION TABS -->
    <ul class="nav nav-pills mb-3 bg-white p-2 rounded-3 shadow-sm d-flex flex-nowrap overflow-x-auto border" id="medTabs" role="tablist">
        <?php if (can('view_queue', $perms)): ?>
        <li class="nav-item">
            <button class="nav-link fw-bold text-nowrap <?= $defaultTab === 'tabQueue' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabQueue">
                <i class="bi bi-people-fill me-1"></i> <?= $role === 'patient' ? 'Live Clinic Queue & Booking' : 'Queue & Appointments' ?>
            </button>
        </li>
        <?php endif; ?>

        <?php if (can('view_emr', $perms)): ?>
        <li class="nav-item">
            <button class="nav-link fw-bold text-nowrap <?= $defaultTab === 'tabEmr' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabEmr">
                <i class="bi bi-file-medical-fill me-1"></i> <?= $role === 'pharmacist' ? 'Patient Prescriptions (Rx View)' : 'Medical Records (EMR)' ?>
            </button>
        </li>
        <?php endif; ?>

        <?php if (can('view_pharmacy', $perms)): ?>
        <li class="nav-item">
            <button class="nav-link fw-bold text-nowrap <?= $defaultTab === 'tabPharmacy' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabPharmacy">
                <i class="bi bi-capsule me-1"></i> Pharmacy & Drug API
            </button>
        </li>
        <?php endif; ?>

        <?php if (can('view_map', $perms)): ?>
        <li class="nav-item">
            <button class="nav-link fw-bold text-nowrap" id="btnTabMap" data-bs-toggle="pill" data-bs-target="#tabMap">
                <i class="bi bi-geo-alt-fill me-1"></i> Clinic & RHU Map API
            </button>
        </li>
        <?php endif; ?>

        <?php if (can('view_logs', $perms)): ?>
        <li class="nav-item">
            <button class="nav-link fw-bold text-nowrap" data-bs-toggle="pill" data-bs-target="#tabLogs">
                <i class="bi bi-diagram-3-fill me-1"></i> Observer & SMS Logs
            </button>
        </li>
        <?php endif; ?>
    </ul>

    <!-- TAB CONTENT -->
    <div class="tab-content">
        <!-- TAB 1: OUTPATIENT QUEUE -->
        <?php if (can('view_queue', $perms)): ?>
        <div class="tab-pane fade <?= $defaultTab === 'tabQueue' ? 'show active' : '' ?>" id="tabQueue">
            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div>
                        <h4 class="fw-bold text-dark mb-0"><?= $role === 'patient' ? 'Live Outpatient Queue Board' : 'Outpatient Appointment & Queue Management' ?></h4>
                        <p class="text-muted small mb-0">
                            <?= $role === 'patient' ? 'Monitor your queue number and book your visit online.' : 'Manage walk-ins, call next patients, and dispatch automated SMS alerts.' ?>
                        </p>
                    </div>
                    <?php if (can('book_appointment', $perms)): ?>
                    <button class="btn btn-primary fw-semibold px-3 py-2" data-bs-toggle="modal" data-bs-target="#modalAppointment">
                        <i class="bi bi-plus-circle-fill"></i> <?= $role === 'patient' ? 'Book My Appointment' : 'New Appointment' ?>
                    </button>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table id="tblQueue" class="table table-striped table-hover border align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th class="py-3 px-3">Queue #</th>
                                <th class="py-3">Patient Name</th>
                                <th class="py-3">Phone</th>
                                <th class="py-3">Department</th>
                                <th class="py-3">Date</th>
                                <th class="py-3">Status</th>
                                <?php if (can('manage_queue', $perms) || can('delete_queue', $perms)): ?>
                                <th class="py-3">Staff Actions</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- TAB 2: EMR -->
        <?php if (can('view_emr', $perms)): ?>
        <div class="tab-pane fade <?= $defaultTab === 'tabEmr' ? 'show active' : '' ?>" id="tabEmr">
            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h4 class="fw-bold text-dark mb-0"><?= $role === 'pharmacist' ? 'Prescriptions Reference (Read-Only)' : 'Electronic Medical Records (EMR)' ?></h4>
                        <p class="text-muted small mb-0">
                            <?= $role === 'pharmacist' ? 'Verify doctor prescriptions before dispensing medicines from pharmacy inventory.' : 'Record patient vitals, clinical diagnosis, and prescriptions.' ?>
                        </p>
                    </div>
                    <?php if (can('add_emr', $perms)): ?>
                    <button class="btn btn-success fw-semibold" data-bs-toggle="modal" data-bs-target="#modalEmr">
                        <i class="bi bi-plus-circle-fill"></i> <?= $role === 'nurse' ? 'Record Vitals / Triage' : 'Add Consultation Record' ?>
                    </button>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table id="tblEmr" class="table table-striped table-hover border align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th class="py-3 px-3">ID</th>
                                <th class="py-3">Patient</th>
                                <th class="py-3">Age/Gender</th>
                                <th class="py-3">Vitals & Complaint</th>
                                <th class="py-3">Diagnosis</th>
                                <th class="py-3">Prescription (Rx)</th>
                                <th class="py-3">Attending</th>
                                <?php if (can('delete_emr', $perms)): ?>
                                <th class="py-3">Admin</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- TAB 3: PHARMACY & OPENFDA DRUG API -->
        <?php if (can('view_pharmacy', $perms)): ?>
        <div class="tab-pane fade <?= $defaultTab === 'tabPharmacy' ? 'show active' : '' ?>" id="tabPharmacy">
            <div class="row g-3">
                <div class="<?= can('drug_lookup', $perms) ? 'col-lg-8' : 'col-12' ?>">
                    <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h4 class="fw-bold text-dark mb-0">Pharmacy Stock Inventory</h4>
                                <p class="text-muted small mb-0">
                                    <?= can('manage_pharmacy', $perms) ? 'Add stock, restock (+50), or dispense (-10) clinic medicines.' : 'Read-only view of currently available clinic medicines.' ?>
                                </p>
                            </div>
                            <?php if (can('manage_pharmacy', $perms)): ?>
                            <button class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalMedicine">
                                <i class="bi bi-plus-circle-fill"></i> Add Medicine
                            </button>
                            <?php endif; ?>
                        </div>
                        <div class="table-responsive">
                            <table id="tblPharmacy" class="table table-striped table-hover border align-middle">
                                <thead class="table-dark">
                                    <tr>
                                        <th class="py-3 px-3">Generic Name</th>
                                        <th class="py-3">Brand</th>
                                        <th class="py-3">Category</th>
                                        <th class="py-3">Stock Qty</th>
                                        <th class="py-3">Expiry</th>
                                        <?php if (can('manage_pharmacy', $perms) || can('delete_pharmacy', $perms)): ?>
                                        <th class="py-3">Pharmacy Controls</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <?php if (can('drug_lookup', $perms)): ?>
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white border mb-4">
                        <h5 class="fw-bold text-primary mb-1"><i class="bi bi-search"></i> OpenFDA Drug API Lookup</h5>
                        <p class="text-muted small">Available for <strong>Admin, Doctor & Pharmacist</strong> via <code>DrugReferenceAdapter</code>.</p>
                        <div class="input-group mb-3">
                            <input type="text" id="drugSearchInput" class="form-control" placeholder="e.g., Ibuprofen, Amoxicillin">
                            <button id="btnDrugSearch" class="btn btn-dark fw-bold">Lookup</button>
                        </div>
                        <div id="drugResultBox" class="border rounded-3 p-3 bg-light small">
                            Search a generic drug name to retrieve FDA purpose and clinical warnings.
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- TAB 4: CLINIC MAP API -->
        <?php if (can('view_map', $perms)): ?>
        <div class="tab-pane fade" id="tabMap">
            <div class="row g-3">
                <div class="col-lg-8">
                    <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                        <h4 class="fw-bold text-dark mb-0">Interactive Clinic, RHU & Partner Pharmacy Map</h4>
                        <p class="text-muted small mb-3">Powered by <strong>Leaflet Map API + OpenStreetMap + Nominatim Geocoding Adapter</strong>.</p>
                        <div id="clinicMap" class="shadow-sm"></div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <?php if (can('manage_map', $perms)): ?>
                    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white border mb-3">
                        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-pin-map-fill"></i> Pin Facility (Admin Only)</h5>
                        <div class="mb-2"><label class="form-label small fw-semibold">Facility Name</label><input type="text" id="mapName" class="form-control form-control-sm" placeholder="Barangay Health Station"></div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Facility Type</label>
                            <select id="mapType" class="form-select form-select-sm">
                                <option value="School Clinic">School Clinic</option>
                                <option value="RHU">RHU</option>
                                <option value="Partner Pharmacy">Partner Pharmacy</option>
                            </select>
                        </div>
                        <div class="mb-2"><label class="form-label small fw-semibold">Address (Auto-Geocoded)</label><input type="text" id="mapAddress" class="form-control form-control-sm" placeholder="Mati City, Davao Oriental"></div>
                        <div class="mb-3"><label class="form-label small fw-semibold">Contact Number</label><input type="text" id="mapContact" class="form-control form-control-sm" placeholder="09xxxxxxxxx"></div>
                        <button id="btnAddPin" class="btn btn-primary btn-sm w-100 fw-bold py-2"><i class="bi bi-plus-circle"></i> Pin on Map</button>
                    </div>
                    <?php endif; ?>
                    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white border">
                        <h6 class="fw-bold mb-2"><i class="bi bi-bookmark-fill"></i> Clinic & RHU Directory</h6>
                        <ul id="mapList" class="list-group list-group-flush small" style="max-height: 280px; overflow-y:auto;"></ul>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- TAB 5: OBSERVER LOGS (ADMIN ONLY) -->
        <?php if (can('view_logs', $perms)): ?>
        <div class="tab-pane fade" id="tabLogs">
            <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                <h4 class="fw-bold text-dark mb-1">Behavioral Observer & SMS Execution Logs (Admin Only)</h4>
                <p class="text-muted small">Automatic SMS notifications and database audit logs triggered on queue changes.</p>
                <div class="table-responsive">
                    <table class="table table-sm table-striped table-bordered align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th class="py-2 px-3">Log ID</th>
                                <th class="py-2">Event Type</th>
                                <th class="py-2">SMS Notification & Adapter Output</th>
                                <th class="py-2">Triggered By</th>
                                <th class="py-2">Timestamp</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $logs = $conn->query("SELECT * FROM audit_logs ORDER BY log_id DESC LIMIT 25");
                            while ($l = $logs->fetch_assoc()):
                            ?>
                            <tr>
                                <td class="px-3"><?= $l['log_id'] ?></td>
                                <td><span class="badge bg-primary font-monospace"><?= htmlspecialchars($l['event_type']) ?></span></td>
                                <td><?= htmlspecialchars($l['description']) ?></td>
                                <td><strong><?= htmlspecialchars($l['triggered_by']) ?></strong></td>
                                <td><?= $l['created_at'] ?></td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- MODALS (Rendered Only If Permitted) -->
<?php if (can('book_appointment', $perms)): ?>
<div class="modal fade" id="modalAppointment" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom-0 pb-0"><h5 class="fw-bold modal-title">Book Queue Appointment</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small fw-semibold">Patient Full Name</label><input type="text" id="appName" class="form-control" value="<?= $role === 'patient' ? htmlspecialchars($_SESSION['full_name']) : '' ?>"></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small fw-semibold">Mobile (SMS API)</label><input type="text" id="appPhone" class="form-control" placeholder="09xxxxxxxxx"></div>
                    <div class="col-6"><label class="form-label small fw-semibold">Email</label><input type="email" id="appEmail" class="form-control" value="<?= $role === 'patient' ? htmlspecialchars($_SESSION['email']) : '' ?>"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Department</label>
                        <select id="appDept" class="form-select">
                            <option value="General Consultation">General Consultation</option>
                            <option value="Dental Checkup">Dental Checkup</option>
                            <option value="Maternal & Child Health">Maternal & Child Health</option>
                            <option value="First Aid / Emergency">First Aid / Emergency</option>
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label small fw-semibold">Date</label><input type="date" id="appDate" class="form-control" value="<?= date('Y-m-d') ?>"></div>
                </div>
                <div class="mb-1"><label class="form-label small fw-semibold">Symptoms / Notes</label><textarea id="appNotes" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer border-top-0 pt-0"><button id="btnSaveApp" class="btn btn-primary w-100 fw-bold">Save & Dispatch SMS Queue</button></div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (can('add_emr', $perms)): ?>
<div class="modal fade" id="modalEmr" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom-0 pb-0"><h5 class="fw-bold modal-title">New Electronic Medical Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-2 mb-2">
                    <div class="col-7"><label class="form-label small fw-semibold">Patient Name</label><input type="text" id="emrPatient" class="form-control"></div>
                    <div class="col-5"><label class="form-label small fw-semibold">Age / Gender</label><input type="text" id="emrAge" class="form-control" placeholder="20 / Male"></div>
                </div>
                <div class="mb-2"><label class="form-label small fw-semibold">Vital Signs</label><input type="text" id="emrVitals" class="form-control" placeholder="BP: 120/80 | Temp: 36.8°C"></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Chief Complaint</label><input type="text" id="emrComplaint" class="form-control"></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Clinical Diagnosis / Assessment</label><textarea id="emrDiagnosis" class="form-control" rows="2"></textarea></div>
                <div class="mb-1"><label class="form-label small fw-semibold">Prescription (Rx)</label><textarea id="emrRx" class="form-control" rows="2" placeholder="<?= $role === 'nurse' ? 'Pending doctor prescription' : 'e.g., Paracetamol 500mg' ?>"></textarea></div>
            </div>
            <div class="modal-footer border-top-0 pt-0"><button id="btnSaveEmr" class="btn btn-success w-100 fw-bold">Save Medical Record</button></div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (can('manage_pharmacy', $perms)): ?>
<div class="modal fade" id="modalMedicine" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom-0 pb-0"><h5 class="fw-bold modal-title">Add Pharmacy Stock</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small fw-semibold">Generic Name</label><input type="text" id="medGeneric" class="form-control"></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Brand Name</label><input type="text" id="medBrand" class="form-control"></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Category</label><input type="text" id="medCat" class="form-control" placeholder="Antibiotic / Analgesic"></div>
                <div class="row g-2 mb-1">
                    <div class="col-4"><label class="form-label small fw-semibold">Quantity</label><input type="number" id="medQty" class="form-control" value="100"></div>
                    <div class="col-4"><label class="form-label small fw-semibold">Unit</label><input type="text" id="medUnit" class="form-control" value="Tablets"></div>
                    <div class="col-4"><label class="form-label small fw-semibold">Expiry Date</label><input type="date" id="medExpiry" class="form-control" value="2027-12-31"></div>
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0"><button id="btnSaveMed" class="btn btn-primary w-100 fw-bold">Save Medicine</button></div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
const API_KEY = "<?= MEDQUEUE_API_KEY ?>";
$.ajaxSetup({ headers: { 'X-API-KEY': API_KEY } });
const USER_PERMS = <?= json_encode($perms) ?>;
const hasPerm = (p) => USER_PERMS.includes(p);

let clinicMap = null;
let mapMarkers = [];

$(function () {
    $('#btnSaveBranch').click(function () {
        $.ajax({
            url: 'api/auth.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({ action: 'set_branch_cookie', branch: $('#branchSelect').val() }),
            success: (res) => { alert(res.message); location.reload(); }
        });
    });

    function loadAppointments() {
        if (!hasPerm('view_queue')) return;
        $.getJSON('api/appointments.php', function (res) {
            let rows = '';
            const showActionsCol = hasPerm('manage_queue') || hasPerm('delete_queue');
            res.data.forEach(a => {
                let badge = a.status === 'Waiting' ? 'bg-warning text-dark' : (a.status === 'In Consultation' ? 'bg-primary' : 'bg-success');
                let actionBtns = '';
                if (hasPerm('manage_queue')) {
                    actionBtns += `
                        <button class="btn btn-action btn-outline-primary btnNextStatus" data-id="${a.appointment_id}" data-status="In Consultation">Call</button>
                        <button class="btn btn-action btn-outline-success btnNextStatus" data-id="${a.appointment_id}" data-status="Completed">Done</button>
                    `;
                }
                if (hasPerm('delete_queue')) {
                    actionBtns += `<button class="btn btn-action btn-outline-danger btnDelApp ms-1" data-id="${a.appointment_id}"><i class="bi bi-trash"></i></button>`;
                }

                rows += `<tr>
                    <td class="fw-bold px-3 text-secondary">${a.queue_number}</td>
                    <td class="fw-semibold text-dark">${a.patient_name}</td>
                    <td><small class="font-monospace">${a.patient_phone}</small></td>
                    <td>${a.department}</td>
                    <td><small>${a.appointment_date}</small></td>
                    <td><span class="badge badge-status ${badge}">${a.status}</span></td>
                    ${showActionsCol ? `<td>${actionBtns}</td>` : ''}
                </tr>`;
            });
            $('#tblQueue tbody').html(rows || '<tr><td colspan="7" class="text-center">No current queue.</td></tr>');
        });
    }

    function loadEmr() {
        if (!hasPerm('view_emr')) return;
        $.getJSON('api/emr.php', function (res) {
            let rows = '';
            const showDelCol = hasPerm('delete_emr');
            res.data.forEach(r => {
                rows += `<tr>
                    <td class="px-3">#${r.record_id}</td>
                    <td class="fw-semibold text-dark">${r.patient_name}</td>
                    <td>${r.age_gender}</td>
                    <td><small><strong>${r.vital_signs}</strong><br><em class="text-secondary">${r.chief_complaint}</em></small></td>
                    <td>${r.diagnosis}</td>
                    <td><span class="text-success font-monospace">${r.prescription}</span></td>
                    <td><small>${r.attending_staff}</small></td>
                    ${showDelCol ? `<td><button class="btn btn-action btn-outline-danger btnDelEmr" data-id="${r.record_id}"><i class="bi bi-trash"></i></button></td>` : ''}
                </tr>`;
            });
            $('#tblEmr tbody').html(rows || '<tr><td colspan="8" class="text-center">No EMR records found.</td></tr>');
        });
    }

    function loadPharmacy() {
        if (!hasPerm('view_pharmacy')) return;
        $.getJSON('api/pharmacy.php', function (res) {
            let rows = '';
            const showCtrlCol = hasPerm('manage_pharmacy') || hasPerm('delete_pharmacy');
            res.data.forEach(m => {
                let lowClass = m.stock_qty <= 25 ? 'bg-danger-subtle text-danger px-2 py-1 rounded fw-bold' : '';
                let actions = '';
                if (hasPerm('manage_pharmacy')) {
                    actions += `
                        <button class="btn btn-action btn-outline-success btnUpdateStock" data-id="${m.medicine_id}" data-qty="${parseInt(m.stock_qty) + 50}">+50</button>
                        <button class="btn btn-action btn-outline-warning text-dark btnUpdateStock" data-id="${m.medicine_id}" data-qty="${Math.max(0, parseInt(m.stock_qty) - 10)}">-10 Dispense</button>
                    `;
                }
                if (hasPerm('delete_pharmacy')) {
                    actions += `<button class="btn btn-action btn-outline-danger btnDelMed ms-1" data-id="${m.medicine_id}"><i class="bi bi-trash"></i></button>`;
                }

                rows += `<tr>
                    <td class="fw-bold px-3 text-secondary">${m.generic_name}</td>
                    <td>${m.brand_name}</td>
                    <td>${m.category}</td>
                    <td><span class="${lowClass}">${m.stock_qty} ${m.unit}</span></td>
                    <td><small>${m.expiry_date}</small></td>
                    ${showCtrlCol ? `<td>${actions}</td>` : ''}
                </tr>`;
            });
            $('#tblPharmacy tbody').html(rows || '<tr><td colspan="6" class="text-center">Inventory empty.</td></tr>');
        });
    }

    function initAndLoadMap() {
        if (!hasPerm('view_map')) return;
        if (!clinicMap) {
            clinicMap = L.map('clinicMap').setView([6.948, 126.228], 13);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(clinicMap);
        }
        setTimeout(() => clinicMap.invalidateSize(), 250);

        $.getJSON('api/locations.php', function (res) {
            mapMarkers.forEach(m => clinicMap.removeLayer(m));
            mapMarkers = [];
            let listHtml = '';

            res.data.forEach(loc => {
                let marker = L.marker([loc.latitude, loc.longitude]).addTo(clinicMap)
                    .bindPopup(`<strong>${loc.facility_name}</strong><br><span class="badge bg-primary mb-1">${loc.facility_type}</span><br><small>${loc.address}</small><br><small>Tel: ${loc.contact_number || 'N/A'}</small>`);
                mapMarkers.push(marker);

                let delBtn = hasPerm('manage_map')
                    ? `<button class="btn btn-sm btn-outline-danger border-0 p-1 btnDelLoc" data-id="${loc.location_id}"><i class="bi bi-x-circle-fill"></i></button>`
                    : '';

                listHtml += `<li class="list-group-item d-flex justify-content-between align-items-center py-2 px-1">
                    <div>
                        <div class="fw-bold text-dark mb-0">${loc.facility_name}</div>
                        <small class="text-muted">${loc.facility_type} &bull; ${loc.address}</small>
                    </div>
                    ${delBtn}
                </li>`;
            });
            $('#mapList').html(listHtml || '<li class="list-group-item">No facilities pinned.</li>');
        });
    }

    $('#btnTabMap').on('shown.bs.tab', function () { initAndLoadMap(); });

    $('#btnSaveApp').click(function () {
        $.ajax({
            url: 'api/appointments.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                patient_name: $('#appName').val().trim(), patient_phone: $('#appPhone').val().trim(),
                patient_email: $('#appEmail').val().trim(), department: $('#appDept').val(),
                appointment_date: $('#appDate').val(), notes: $('#appNotes').val().trim()
            }),
            success: (res) => { alert(res.message); location.reload(); },
            error: (xhr) => alert(xhr.responseJSON?.message || 'Error booking appointment.')
        });
    });

    $(document).on('click', '.btnNextStatus', function () {
        $.ajax({
            url: 'api/appointments.php?id=' + $(this).data('id'), type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ status: $(this).data('status'), notes: 'Updated via Dashboard' }),
            success: (res) => { alert(res.message); location.reload(); },
            error: (xhr) => alert(xhr.responseJSON?.message || 'Access denied.')
        });
    });

    $(document).on('click', '.btnDelApp', function () {
        if (!confirm('Delete this appointment?')) return;
        $.ajax({ url: 'api/appointments.php?id=' + $(this).data('id'), type: 'DELETE', success: () => location.reload() });
    });

    $('#btnSaveEmr').click(function () {
        $.ajax({
            url: 'api/emr.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                patient_name: $('#emrPatient').val().trim(), age_gender: $('#emrAge').val().trim(),
                vital_signs: $('#emrVitals').val().trim(), chief_complaint: $('#emrComplaint').val().trim(),
                diagnosis: $('#emrDiagnosis').val().trim(), prescription: $('#emrRx').val().trim()
            }),
            success: (res) => { alert(res.message); location.reload(); },
            error: (xhr) => alert(xhr.responseJSON?.message || 'Error saving EMR.')
        });
    });

    $(document).on('click', '.btnDelEmr', function () {
        if (!confirm('Delete this EMR?')) return;
        $.ajax({ url: 'api/emr.php?id=' + $(this).data('id'), type: 'DELETE', success: () => location.reload() });
    });

    $('#btnSaveMed').click(function () {
        $.ajax({
            url: 'api/pharmacy.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                generic_name: $('#medGeneric').val().trim(), brand_name: $('#medBrand').val().trim(),
                category: $('#medCat').val().trim(), stock_qty: $('#medQty').val(),
                unit: $('#medUnit').val().trim(), expiry_date: $('#medExpiry').val()
            }),
            success: (res) => { alert(res.message); location.reload(); },
            error: (xhr) => alert(xhr.responseJSON?.message || 'Error saving medicine.')
        });
    });

    $(document).on('click', '.btnUpdateStock', function () {
        $.ajax({
            url: 'api/pharmacy.php?id=' + $(this).data('id'), type: 'PUT', contentType: 'application/json',
            data: JSON.stringify({ stock_qty: $(this).data('qty') }),
            success: (res) => { alert(res.message); location.reload(); },
            error: (xhr) => alert(xhr.responseJSON?.message || 'Access denied.')
        });
    });

    $(document).on('click', '.btnDelMed', function () {
        if (!confirm('Remove medicine from inventory?')) return;
        $.ajax({ url: 'api/pharmacy.php?id=' + $(this).data('id'), type: 'DELETE', success: () => location.reload() });
    });

    $('#btnDrugSearch').click(function () {
        let q = $('#drugSearchInput').val().trim();
        if (!q) return;
        $('#drugResultBox').html('<div class="text-center py-2"><div class="spinner-border spinner-border-sm text-primary"></div> Querying OpenFDA...</div>');
        $.getJSON('api/pharmacy.php?lookup=' + encodeURIComponent(q), function (res) {
            let d = res.data;
            $('#drugResultBox').html(`
                <span class="badge bg-primary mb-2">${d.source}</span>
                <div class="mb-1"><strong>Generic:</strong> ${d.generic_name}</div>
                <div class="mb-1"><strong>Brand:</strong> ${d.brand_name}</div>
                <div class="mb-1 text-secondary"><strong>Purpose:</strong> ${d.purpose}</div>
                <div class="text-danger bg-danger-subtle p-2 rounded mt-2"><strong>FDA Warning:</strong> ${d.warnings}</div>
            `);
        });
    });

    $('#btnAddPin').click(function () {
        $.ajax({
            url: 'api/locations.php', type: 'POST', contentType: 'application/json',
            data: JSON.stringify({
                facility_name: $('#mapName').val().trim(),
                facility_type: $('#mapType').val(),
                address: $('#mapAddress').val().trim(),
                contact_number: $('#mapContact').val().trim()
            }),
            success: (res) => { alert(res.message); initAndLoadMap(); $('#mapName,#mapAddress,#mapContact').val(''); },
            error: (xhr) => alert(xhr.responseJSON?.message || 'Error adding pin.')
        });
    });

    $(document).on('click', '.btnDelLoc', function () {
        if (!confirm('Unpin this clinic?')) return;
        $.ajax({ url: 'api/locations.php?id=' + $(this).data('id'), type: 'DELETE', success: () => initAndLoadMap() });
    });

    loadAppointments();
    loadEmr();
    loadPharmacy();
});
</script>
</body>
</html>