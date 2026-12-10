<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_role('customer');

$pdo = getDB();
$userId = current_user_id();
sync_expired_policies($pdo);

// Fetch customer's payable policies (Pending activation, or Active nearing renewal)
$pStmt = $pdo->prepare(
    "SELECT p.*, ip.plan_name
     FROM policies p
     INNER JOIN insurance_plans ip ON ip.id = p.plan_id
     WHERE p.customer_id = ? AND p.status IN ('Pending', 'Active')
     ORDER BY FIELD(p.status, 'Pending', 'Active'), p.premium_due_date ASC"
);
$pStmt->execute([$userId]);
$payablePolicies = $pStmt->fetchAll();

$selectedPolicyId = (int)($_GET['policy_id'] ?? $_POST['policy_id'] ?? 0);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $policyId = (int)($_POST['policy_id'] ?? 0);
    $method   = trim((string)($_POST['payment_method'] ?? ''));
    $outcome  = trim((string)($_POST['simulate_outcome'] ?? 'Successful'));

    $allowedMethods = ['Simulated UPI', 'Simulated Debit/Credit Card', 'Simulated Net Banking'];
    if (!in_array($method, $allowedMethods, true)) {
        $errors[] = 'Please select a valid simulated payment method.';
    }
    if (!in_array($outcome, ['Successful', 'Failed'], true)) {
        $outcome = 'Successful';
    }

    // Server-side verification: policy must belong to current customer and be payable
    $chk = $pdo->prepare(
        "SELECT p.*, ip.plan_name
         FROM policies p
         INNER JOIN insurance_plans ip ON ip.id = p.plan_id
         WHERE p.id = ? AND p.customer_id = ? AND p.status IN ('Pending', 'Active')"
    );
    $chk->execute([$policyId, $userId]);
    $policy = $chk->fetch();

    if (!$policy) {
        $errors[] = 'Selected policy is invalid, cancelled/expired, or does not belong to your account.';
    }

    // Prevent accidental duplicate successful payment within 5 minutes for same policy
    if ($policy && !$errors) {
        $dup = $pdo->prepare(
            "SELECT COUNT(*) FROM payments
             WHERE policy_id = ? AND customer_id = ? AND payment_status = 'Successful'
               AND payment_date >= (NOW() - INTERVAL 5 MINUTE)"
        );
        $dup->execute([$policyId, $userId]);
        if ((int)$dup->fetchColumn() > 0) {
            $errors[] = 'A successful payment for this policy was already processed just now. Duplicate payment blocked.';
        }
    }

    if (!$errors && $policy) {
        try {
            $pdo->beginTransaction();

            // Always use server-side premium amount from DB (never trust client amount)
            $amount = (float)$policy['premium_amount'];
            $txnId  = generate_transaction_id($pdo);
            $simRef = 'SIM-' . strtoupper(bin2hex(random_bytes(4)));

            $insPay = $pdo->prepare(
                'INSERT INTO payments
                 (transaction_id, policy_id, customer_id, amount, payment_method, payment_reference, payment_status, is_simulated, remarks)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)'
            );
            $remarks = $outcome === 'Successful'
                ? 'Simulated premium payment succeeded (Academic Demo).'
                : 'Simulated payment failure triggered for testing.';
            $insPay->execute([$txnId, $policyId, $userId, $amount, $method, $simRef, $outcome, $remarks]);
            $paymentId = (int)$pdo->lastInsertId();

            if ($outcome === 'Successful') {
                $years = max(1, (int)$policy['policy_duration_years']);
                if ($policy['status'] === 'Pending') {
                    $startDate  = date('Y-m-d');
                    $expiryDate = date('Y-m-d', strtotime("+{$years} years -1 day"));
                    $updPol = $pdo->prepare(
                        "UPDATE policies
                         SET status = 'Active', start_date = ?, expiry_date = ?, premium_due_date = ?, activated_at = NOW()
                         WHERE id = ?"
                    );
                    $updPol->execute([$startDate, $expiryDate, $expiryDate, $policyId]);
                } else {
                    // Renewal extension for active policy
                    $baseDate   = $policy['expiry_date'] ?: date('Y-m-d');
                    $newExpiry  = date('Y-m-d', strtotime($baseDate . " +{$years} years"));
                    $updPol = $pdo->prepare(
                        'UPDATE policies SET expiry_date = ?, premium_due_date = ? WHERE id = ?'
                    );
                    $updPol->execute([$newExpiry, $newExpiry, $policyId]);
                }

                create_notification(
                    $pdo,
                    $userId,
                    'Payment Successful: ' . $txnId,
                    'Your simulated payment of ' . format_currency($amount) . ' for policy ' . $policy['policy_number'] . ' succeeded. Policy is Active.',
                    'success'
                );

                $pdo->commit();
                set_flash('success', "Simulated payment successful! Transaction ID: {$txnId}. Your policy {$policy['policy_number']} is now Active.");
                redirect('customer/payment-receipt.php?id=' . $paymentId);
            } else {
                create_notification(
                    $pdo,
                    $userId,
                    'Payment Failed: ' . $txnId,
                    'Simulated payment attempt for policy ' . $policy['policy_number'] . ' failed. No policy changes were made.',
                    'danger'
                );
                $pdo->commit();
                set_flash('danger', "Simulated payment failed (Transaction ID: {$txnId}). Please retry.");
                redirect('customer/payments.php?policy_id=' . $policyId);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Payment error: ' . $e->getMessage());
            $errors[] = 'Payment processing failed due to a server error.';
        }
    }
}

$pageTitle = 'Simulated Premium Payment';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
    <div>
        <strong>Simulated Payment Gateway (Academic Demonstration Only):</strong>
        No real money is transferred, and this system never collects or stores real card numbers, CVV codes, or banking passwords.
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-credit-card text-primary me-1"></i> Make Simulated Premium Payment</div>
            <div class="card-body">
                <?php if (!$payablePolicies): ?>
                    <p class="text-muted mb-0">You have no approved or active policies requiring payment right now.</p>
                <?php else: ?>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Select Policy *</label>
                            <select name="policy_id" class="form-select" required>
                                <option value="">-- Choose Policy --</option>
                                <?php foreach ($payablePolicies as $pol): ?>
                                    <option value="<?= (int)$pol['id'] ?>" <?= $selectedPolicyId === (int)$pol['id'] ? 'selected' : '' ?>>
                                        <?= e($pol['policy_number']) ?> &mdash; <?= e($pol['plan_name']) ?>
                                        (<?= e($pol['status']) ?> | Premium: <?= format_currency($pol['premium_amount']) ?> | Due: <?= format_date($pol['premium_due_date']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Simulated Payment Method *</label>
                            <select name="payment_method" class="form-select" required>
                                <option value="Simulated UPI">Simulated UPI (Demo)</option>
                                <option value="Simulated Debit/Credit Card">Simulated Debit/Credit Card (No real card stored)</option>
                                <option value="Simulated Net Banking">Simulated Net Banking (Demo)</option>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold">Simulation Outcome (For Academic Testing)</label>
                            <select name="simulate_outcome" class="form-select">
                                <option value="Successful">Simulate Successful Payment (Activates / Renews Policy)</option>
                                <option value="Failed">Simulate Payment Failure (Tests Failed Transaction Handling)</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-success w-100 btn-lg" onclick="return confirm('Proceed with simulated premium payment?');">
                            <i class="bi bi-lock-fill"></i> Process Simulated Payment
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar-check text-success me-1"></i> Your Policies &amp; Due Dates</div>
            <div class="card-body">
                <?php if (!$payablePolicies): ?>
                    <p class="text-muted small mb-0">Apply for a plan and wait for administrator approval to activate a policy.</p>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($payablePolicies as $pol): ?>
                            <div class="list-group-item px-0">
                                <div class="d-flex justify-content-between align-items-center">
                                    <strong><?= e($pol['policy_number']) ?></strong>
                                    <?= status_badge($pol['status']) ?>
                                </div>
                                <div class="small text-muted"><?= e($pol['plan_name']) ?></div>
                                <div class="d-flex justify-content-between small mt-1">
                                    <span>Premium: <strong><?= format_currency($pol['premium_amount']) ?></strong></span>
                                    <span>Due: <strong><?= format_date($pol['premium_due_date']) ?></strong></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
