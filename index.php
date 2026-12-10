<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(current_user_role() === 'admin' ? ADMIN_DIR . '/dashboard.php' : 'customer/dashboard.php');
}

$pdo = getDB();
$plans = $pdo->query(
    'SELECT * FROM insurance_plans WHERE is_active = 1 ORDER BY annual_premium ASC LIMIT 3'
)->fetchAll();

$pageTitle = 'Welcome';
require __DIR__ . '/includes/header.php';
?>
<section class="hero-banner">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <span class="badge bg-light text-primary mb-3 px-3 py-2">BCA Final-Year Full-Stack Project</span>
                <h1 class="display-5 fw-bold mb-3">Centralized Health Insurance Management Made Simple</h1>
                <p class="lead opacity-90 mb-4">
                    Explore tailored health insurance plans, compare coverage side-by-side, apply online,
                    manage active policies, make simulated premium payments, and track medical claims in real time.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= e(BASE_URL) ?>/auth/register.php" class="btn btn-light btn-lg text-primary fw-semibold px-4">
                        <i class="bi bi-person-plus"></i> Get Started
                    </a>
                    <a href="<?= e(BASE_URL) ?>/auth/login.php" class="btn btn-outline-light btn-lg px-4">
                        <i class="bi bi-box-arrow-in-right"></i> Portal Login
                    </a>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card text-dark p-4">
                    <h5 class="fw-bold text-primary mb-3"><i class="bi bi-shield-check"></i> Platform Highlights</h5>
                    <ul class="list-unstyled mb-0 d-grid gap-2">
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i> Side-by-side Plan Comparison (up to 3 plans)</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i> Automated Policy Number Generation</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i> Simulated Premium Payment & Printable Receipts</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i> End-to-End Claim Submission & Audit History</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i> Admin Analytics Dashboard & CSV Reports</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="container my-5">
    <div class="text-center mb-4">
        <h2 class="fw-bold">Featured Health Insurance Plans</h2>
        <p class="text-muted">Register or log in to compare all active plans and submit an application.</p>
    </div>
    <div class="row g-4">
        <?php foreach ($plans as $plan): ?>
            <div class="col-md-4">
                <div class="card plan-card h-100 p-4">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-primary-subtle text-primary"><?= e($plan['plan_category']) ?></span>
                        <span class="small text-muted"><?= (int)$plan['policy_duration_years'] ?> Yr Term</span>
                    </div>
                    <h5 class="fw-bold"><?= e($plan['plan_name']) ?></h5>
                    <p class="text-muted small flex-grow-1"><?= e($plan['description']) ?></p>
                    <div class="border-top pt-3 mt-2">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted small">Annual Premium</span>
                            <span class="fw-bold text-primary"><?= format_currency($plan['annual_premium']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span class="text-muted small">Sum Insured</span>
                            <span class="fw-semibold text-success"><?= format_currency($plan['coverage_amount']) ?></span>
                        </div>
                        <a href="<?= e(BASE_URL) ?>/auth/register.php" class="btn btn-outline-primary w-100 btn-sm">
                            Register to Apply
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
