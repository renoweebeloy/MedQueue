<?php
session_start();
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}
$rememberedEmail = $_COOKIE['medqueue_remember_email'] ?? '';
$oauthError = isset($_GET['error']) && $_GET['error'] === 'oauth_failed';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MedQueue | Clinic & RHU Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(135deg, #dbeafe 0%, #dcfce7 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            padding: 20px 0;
        }
        .auth-card {
            border: none;
            border-radius: 18px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.10);
        }
        .demo-pill {
            cursor: pointer;
            transition: transform 0.15s ease, opacity 0.15s ease;
        }
        .demo-pill:hover {
            transform: translateY(-1px);
            opacity: 0.9;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5 col-lg-5">
            <div class="card auth-card p-4">
                <div class="text-center mb-3">
                    <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill mb-2">
                        <i class="bi bi-heart-pulse-fill"></i> RHU & School Clinic System
                    </span>
                    <h3 class="fw-bold text-dark mb-1">MedQueue Portal</h3>
                    <p class="text-muted small mb-0">Outpatient Queue, EMR, Pharmacy & Clinic Map</p>
                </div>

                <div id="alertBox" class="alert <?= $oauthError ? 'alert-danger' : 'd-none' ?>" role="alert">
                    <?= $oauthError ? 'Google OAuth sign-in failed. Please try again.' : '' ?>
                </div>

                <!-- LOGIN FORM -->
                <div id="loginSection">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address</label>
                        <input type="email" id="loginEmail" class="form-control" value="<?= htmlspecialchars($rememberedEmail) ?>" placeholder="admin@medqueue.local">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password</label>
                        <input type="password" id="loginPassword" class="form-control" placeholder="••••••••">
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="rememberMe" <?= $rememberedEmail ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="rememberMe">Remember my email (PHP Cookie)</label>
                    </div>
                    <button id="btnLogin" class="btn btn-primary w-100 fw-semibold py-2 mb-2">
                        <i class="bi bi-box-arrow-in-right"></i> Sign In
                    </button>

                    <!-- OAUTH 2.0 LOGIN -->
                    <a href="api/oauth_google.php" class="btn btn-outline-dark w-100 fw-semibold py-2">
                        <i class="bi bi-google text-danger me-1"></i> Sign in with Google (OAuth 2.0)
                    </a>

                    <div class="text-center mt-3 small">
                        Wala pay account? <a href="#" id="showRegister" class="fw-semibold text-decoration-none">Register Account</a>
                    </div>

                    <!-- 1-CLICK DEMO ACCOUNTS FOR ALL 5 ROLES -->
                    <div class="bg-light border rounded-3 p-2.5 mt-3 small text-muted">
                        <div class="fw-bold text-center text-dark mb-1" style="font-size: 0.78rem;">
                            Quick Demo Login (Click role &bull; Pass: <code>password</code>)
                        </div>
                        <div class="d-flex flex-wrap justify-content-center gap-1" style="font-size: 0.74rem;">
                            <span class="badge bg-danger demo-pill" data-email="admin@medqueue.local">Admin</span>
                            <span class="badge bg-primary demo-pill" data-email="doctor@medqueue.local">Doctor</span>
                            <span class="badge bg-info text-dark demo-pill" data-email="nurse@medqueue.local">Nurse</span>
                            <span class="badge bg-warning text-dark demo-pill" data-email="pharmacist@medqueue.local">Pharmacist</span>
                            <span class="badge bg-success demo-pill" data-email="patient@medqueue.local">Patient</span>
                        </div>
                    </div>
                </div>

                <!-- REGISTER FORM -->
                <div id="registerSection" style="display:none;">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Full Name</label>
                        <input type="text" id="regName" class="form-control" placeholder="e.g., Dr. / Nurse / Student Name">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Email Address</label>
                        <input type="email" id="regEmail" class="form-control" placeholder="user@medqueue.local">
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Phone</label>
                            <input type="text" id="regPhone" class="form-control" placeholder="0917xxxxxxx">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Role (Factory Pattern)</label>
                            <select id="regRole" class="form-select">
                                <option value="patient">Outpatient / Student</option>
                                <option value="nurse">Triage Nurse (Staff)</option>
                                <option value="doctor">Attending Doctor (Staff)</option>
                                <option value="pharmacist">Clinic Pharmacist (Staff)</option>
                                <option value="admin">Clinic Administrator</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Password (min 6 chars)</label>
                        <input type="password" id="regPassword" class="form-control" placeholder="••••••••">
                    </div>
                    <button id="btnRegister" class="btn btn-success w-100 fw-semibold py-2">
                        <i class="bi bi-person-plus-fill"></i> Create Account
                    </button>
                    <div class="text-center mt-3 small">
                        Naa nay account? <a href="#" id="showLogin" class="fw-semibold text-decoration-none">Back to Sign In</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
$(function () {
    function showAlert(msg, type) {
        $('#alertBox').removeClass('d-none alert-success alert-danger alert-info').addClass('alert-' + type).text(msg);
    }

    $('#showRegister').click(function (e) {
        e.preventDefault();
        $('#loginSection').hide();
        $('#registerSection').show();
        $('#alertBox').addClass('d-none');
    });

    $('#showLogin').click(function (e) {
        e.preventDefault();
        $('#registerSection').hide();
        $('#loginSection').show();
        $('#alertBox').addClass('d-none');
    });

    // 1-Click Demo Role Autofill
    $('.demo-pill').click(function () {
        const email = $(this).data('email');
        $('#loginEmail').val(email);
        $('#loginPassword').val('password');
        showAlert('Demo credentials filled for ' + email + '. Click Sign In!', 'info');
    });

    // Submit login kung mopindot og Enter sa password o email field
    $('#loginEmail, #loginPassword').keypress(function (e) {
        if (e.which === 13) $('#btnLogin').click();
    });

    $('#btnLogin').click(function () {
        const btn = $(this);
        btn.prop('disabled', true);
        $.ajax({
            url: 'api/auth.php',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({
                action: 'login',
                email: $('#loginEmail').val().trim(),
                password: $('#loginPassword').val(),
                remember: $('#rememberMe').is(':checked')
            }),
            success: function (res) {
                showAlert(res.message, 'success');
                setTimeout(() => window.location.href = 'dashboard.php', 500);
            },
            error: function (xhr) {
                btn.prop('disabled', false);
                showAlert(xhr.responseJSON?.message || 'Login failed.', 'danger');
            }
        });
    });

    $('#btnRegister').click(function () {
        const btn = $(this);
        btn.prop('disabled', true);
        $.ajax({
            url: 'api/auth.php',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({
                action: 'register',
                full_name: $('#regName').val().trim(),
                email: $('#regEmail').val().trim(),
                phone: $('#regPhone').val().trim(),
                role: $('#regRole').val(),
                password: $('#regPassword').val()
            }),
            success: function (res) {
                btn.prop('disabled', false);
                showAlert(res.message, 'success');
                $('#regName, #regEmail, #regPhone, #regPassword').val('');
                $('#registerSection').hide();
                $('#loginSection').show();
            },
            error: function (xhr) {
                btn.prop('disabled', false);
                showAlert(xhr.responseJSON?.message || 'Registration failed.', 'danger');
            }
        });
    });
});
</script>
</body>
</html>