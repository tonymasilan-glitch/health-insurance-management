<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/validation.php';
require_role('customer');

$pdo = getDB();
$userId = current_user_id();

// Load customer details
$stmt = $pdo->prepare(
    'SELECT u.full_name, u.email, cp.mobile, cp.date_of_birth, cp.address
     FROM users u
     LEFT JOIN customer_profiles cp ON cp.user_id = u.id
     WHERE u.id = ?'
);
$stmt->execute([$userId]);
$customer = $stmt->fetch();

$activePlans = $pdo->query('SELECT * FROM insurance_plans WHERE is_active = 1 ORDER BY annual_premium ASC')->fetchAll();
$selectedPlanId = (int)($_GET['plan_id'] ?? $_POST['plan_id'] ?? 0);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $planId         = (int)($_POST['plan_id'] ?? 0);
    $applicantName  = trim((string)($_POST['applicant_name'] ?? ''));
    $applicantDob   = trim((string)($_POST['applicant_dob'] ?? ''));
    $contactMobile  = trim((string)($_POST['contact_mobile'] ?? ''));
    $contactEmail   = trim((string)($_POST['contact_email'] ?? ''));
    $contactAddress = trim((string)($_POST['contact_address'] ?? ''));
    $nomineeName    = trim((string)($_POST['nominee_name'] ?? ''));
    $nomineeRel     = trim((string)($_POST['nominee_relationship'] ?? ''));
    $nomineeDob     = trim((string)($_POST['nominee_dob'] ?? ''));
    $nomineeContact = trim((string)($_POST['nominee_contact'] ?? ''));
    $hasPreExisting = isset($_POST['has_pre_existing_conditions']) ? 1 : 0;
    $medicalInfo    = trim((string)($_POST['relevant_medical_info'] ?? ''));
    $declaration    = isset($_POST['medical_declaration_confirm']) ? 'I declare that all medical and personal information provided is true and accurate.' : '';

    $errors = validate_required([
        'applicant_name'       => $applicantName,
        'applicant_dob'        => $applicantDob,
        'contact_mobile'       => $contactMobile,
        'contact_email'        => $contactEmail,
        'contact_address'      => $contactAddress,
        'nominee_name'         => $nomineeName,
        'nominee_relationship' => $nomineeRel,
        'nominee_dob'          => $nomineeDob,
        'nominee_contact'      => $nomineeContact,
    ], [
        'applicant_name'       => 'Applicant Name',
        'applicant_dob'        => 'Date of Birth',
        'contact_mobile'       => 'Contact Mobile',
        'contact_email'        => 'Contact Email',
        'contact_address'      => 'Address',
        'nominee_name'         => 'Nominee Name',
        'nominee_relationship' => 'Nominee Relationship',
        'nominee_dob'          => 'Nominee Date of Birth',
        'nominee_contact'      => 'Nominee Contact',
    ]);

    if ($declaration === '') {
        $errors[] = 'You must accept the medical declaration to submit an application.';
    }

    // Validate selected plan is active
    $pStmt = $pdo->prepare('SELECT * FROM insurance_plans WHERE id = ? AND is_active = 1');
    $pStmt->execute([$planId]);
    $plan = $pStmt->fetch();
    if (!$plan) {
        $errors[] = 'Selected insurance plan is invalid or no longer active.';
    }

    $applicantAge = 0;
    if ($applicantDob !== '' && validate_date_string($applicantDob)) {
        $applicantAge = calculate_age($applicantDob);
        if ($plan) {
            if ($applicantAge < (int)$plan['min_entry_age'] || $applicantAge > (int)$plan['max_entry_age']) {
                $errors[] = sprintf(
                    'Age eligibility failed: Applicant age (%d years) must be between %d and %d years for %s.',
                    $applicantAge,
                    (int)$plan['min_entry_age'],
                    (int)$plan['max_entry_age'],
                    $plan['plan_name']
                );
            }
        }
    } else {
        $errors[] = 'Valid applicant date of birth is required.';
    }

    if ($contactEmail !== '' && !validate_email($contactEmail)) {
        $errors[] = 'Please provide a valid contact email address.';
    }
    if ($contactMobile !== '' && !validate_mobile($contactMobile)) {
        $errors[] = 'Please provide a valid contact mobile number.';
    }
    if ($nomineeContact !== '' && !validate_mobile($nomineeContact)) {
        $errors[] = 'Please provide a valid nominee contact number.';
    }

    // Optional supporting document upload
    $uploadedDoc = null;
    if (!$errors && isset($_FILES['supporting_doc']) && $_FILES['supporting_doc']['error'] !== UPLOAD_ERR_NO_FILE) {
        $up = handle_secure_upload($_FILES['supporting_doc'], APP_UPLOAD_PATH);
        if (!$up['success']) {
            $errors[] = $up['error'];
        } else {
            $uploadedDoc = $up['data'];
        }
    }

    if (!$errors && $plan) {
        try {
            $pdo->beginTransaction();

            $appNumber = generate_unique_code($pdo, 'policy_applications', 'application_number', 'APP');

            $insApp = $pdo->prepare(
                "INSERT INTO policy_applications
                 (application_number, customer_id, plan_id, applicant_name, applicant_dob, applicant_age,
                  contact_mobile, contact_email, contact_address, has_pre_existing_conditions,
                  medical_declaration, relevant_medical_info, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')"
            );
            $insApp->execute([
                $appNumber,
                $userId,
                $planId,
                $applicantName,
                $applicantDob,
                $applicantAge,
                $contactMobile,
                $contactEmail,
                $contactAddress,
                $hasPreExisting,
                $declaration,
                $medicalInfo ?: 'None declared.',
            ]);
            $appId = (int)$pdo->lastInsertId();

            $insNom = $pdo->prepare(
                'INSERT INTO nominees (application_id, nominee_name, relationship, nominee_dob, nominee_contact)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $insNom->execute([$appId, $nomineeName, $nomineeRel, $nomineeDob, $nomineeContact]);

            if ($uploadedDoc) {
                $insDoc = $pdo->prepare(
                    'INSERT INTO application_documents (application_id, document_type, original_filename, stored_filename, mime_type, file_size)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $insDoc->execute([
                    $appId,
                    'Identity / Medical Proof',
                    $uploadedDoc['original_filename'],
                    $uploadedDoc['stored_filename'],
                    $uploadedDoc['mime_type'],
                    $uploadedDoc['file_size'],
                ]);
            }

            create_notification(
                $pdo,
                $userId,
                'Application Submitted: ' . $appNumber,
                'Your application for ' . $plan['plan_name'] . ' has been submitted and is pending administrator review.',
                'info'
            );

            $pdo->commit();

            set_flash('success', "Policy application {$appNumber} submitted successfully! Our administrator will review it shortly.");
            redirect('customer/my-policies.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Policy application error: ' . $e->getMessage());
            $errors[] = 'Failed to submit application due to a server error.';
        }
    }
}

$pageTitle = 'Apply for Insurance Policy';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="card">
    <div class="card-header"><i class="bi bi-file-earmark-plus text-primary me-1"></i> New Policy Application Form</div>
    <div class="card-body">
        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">1. Select Health Insurance Plan</h6>
            <div class="mb-4">
                <label class="form-label">Insurance Plan *</label>
                <select name="plan_id" class="form-select" required>
                    <option value="">-- Choose an Active Insurance Plan --</option>
                    <?php foreach ($activePlans as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= $selectedPlanId === (int)$p['id'] ? 'selected' : '' ?>>
                            <?= e($p['plan_name']) ?> (<?= e($p['plan_category']) ?>) &mdash;
                            Premium: <?= format_currency($p['annual_premium']) ?>/yr |
                            Coverage: <?= format_currency($p['coverage_amount']) ?> |
                            Age: <?= (int)$p['min_entry_age'] ?>-<?= (int)$p['max_entry_age'] ?> yrs
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">2. Applicant Details</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label">Applicant Full Name *</label>
                    <input type="text" name="applicant_name" class="form-control" value="<?= e($_POST['applicant_name'] ?? $customer['full_name'] ?? '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date of Birth *</label>
                    <input type="date" name="applicant_dob" class="form-control" value="<?= e($_POST['applicant_dob'] ?? $customer['date_of_birth'] ?? '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Mobile Number *</label>
                    <input type="text" name="contact_mobile" class="form-control" value="<?= e($_POST['contact_mobile'] ?? $customer['mobile'] ?? '') ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email Address *</label>
                    <input type="email" name="contact_email" class="form-control" value="<?= e($_POST['contact_email'] ?? $customer['email'] ?? '') ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Residential Address *</label>
                    <input type="text" name="contact_address" class="form-control" value="<?= e($_POST['contact_address'] ?? $customer['address'] ?? '') ?>" required>
                </div>
            </div>

            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">3. Nominee Information</h6>
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label">Nominee Full Name *</label>
                    <input type="text" name="nominee_name" class="form-control" value="<?= e($_POST['nominee_name'] ?? '') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Relationship *</label>
                    <select name="nominee_relationship" class="form-select" required>
                        <?php foreach (['Spouse', 'Father', 'Mother', 'Son', 'Daughter', 'Brother', 'Sister', 'Other'] as $rel): ?>
                            <option value="<?= $rel ?>" <?= (($_POST['nominee_relationship'] ?? '') === $rel) ? 'selected' : '' ?>><?= $rel ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Nominee Date of Birth *</label>
                    <input type="date" name="nominee_dob" class="form-control" value="<?= e($_POST['nominee_dob'] ?? '') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Nominee Contact *</label>
                    <input type="text" name="nominee_contact" class="form-control" value="<?= e($_POST['nominee_contact'] ?? '') ?>" required>
                </div>
            </div>

            <h6 class="fw-bold text-primary border-bottom pb-2 mb-3">4. Medical Declaration &amp; Supporting Document</h6>
            <div class="row g-3 mb-3">
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="has_pre_existing_conditions" id="pedCheck" <?= isset($_POST['has_pre_existing_conditions']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="pedCheck">Applicant has pre-existing medical conditions (e.g., diabetes, hypertension, asthma)</label>
                    </div>
                </div>
                <div class="col-md-7">
                    <label class="form-label">Relevant Medical Information</label>
                    <textarea name="relevant_medical_info" class="form-control" rows="3" placeholder="Mention any current medications, past surgeries, or write 'None'"><?= e($_POST['relevant_medical_info'] ?? '') ?></textarea>
                </div>
                <div class="col-md-5">
                    <label class="form-label">ID / Medical Document (Optional, PDF/JPG/PNG, max 5 MB)</label>
                    <input type="file" name="supporting_doc" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                </div>
                <div class="col-12">
                    <div class="form-check bg-light p-3 rounded border">
                        <input class="form-check-input ms-0 me-2" type="checkbox" name="medical_declaration_confirm" id="declCheck" required>
                        <label class="form-check-label small" for="declCheck">
                            <strong>Medical Declaration:</strong> I confirm that all personal and medical information submitted in this application is truthful and complete. I understand this is an academic demonstration system.
                        </label>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary px-4"><i class="bi bi-send-check"></i> Submit Application</button>
                <a href="plans.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
