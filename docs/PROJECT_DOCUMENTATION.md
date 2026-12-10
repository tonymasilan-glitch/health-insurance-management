# BCA Final-Year Project Documentation
## Health Insurance Management System (CareShield HIMS)

---

## 1. Abstract
The **Health Insurance Management System (HIMS)** is a modular, full-stack web application built with PHP 8.x, MySQL 8.x (InnoDB), HTML5, CSS3, Bootstrap 5, JavaScript, and Chart.js. It digitizes and centralizes core health insurance operations—including plan discovery, multi-plan comparison, policy application and approval, simulated premium payment, claim submission and settlement tracking, and administrative analytics—within a secure, role-based environment.

## 2. Introduction
Health insurance administration involves high-stakes workflows spanning policyholders, underwriting reviewers, and claims adjudicators. Manual spreadsheets and paper-based records create bottlenecks, calculation errors, delayed claim settlements, and poor transparency for policyholders. CareShield HIMS solves these operational challenges through a unified web portal with automated policy numbering, audit trails, and real-time status visibility.

## 3. Problem Statement
- Policyholders struggle to compare plan terms, waiting periods, room rent caps, and exclusions across multiple brochures.
- Manual application verification and policy issuance are slow and error-prone.
- Customers lack real-time visibility into claim progress, requested documents, and settlement deductions.
- Administrators lack centralized reporting, CSV exports, and activity audit logs.

## 4. Objectives
1. Provide a secure, role-based web portal for Customers and Administrators.
2. Enable structured browsing, filtering, and side-by-side comparison of health insurance plans.
3. Enforce realistic business rules (age eligibility, active-plan checks, active-policy claim checks, coverage limits).
4. Demonstrate end-to-end policy activation through an academic simulated payment workflow.
5. Maintain full auditability via `claim_status_history` and `admin_activity_logs`.
6. Deliver interactive analytics dashboards, printable certificates/receipts, and CSV reports.

## 5. Existing System vs. Proposed System

| Aspect | Existing Manual / Legacy System | Proposed System (CareShield HIMS) |
| :--- | :--- | :--- |
| Plan Comparison | Static PDF brochures; manual comparison | Dynamic side-by-side comparison of up to 3 plans with diff highlighting |
| Policy Issuance | Paper forms and manual numbering | Automated `HIMS-YYYY-XXXXXX` generation upon approval |
| Claim Tracking | Phone calls / branch visits | Real-time status portal with timestamped audit timeline |
| Document Security | Physical folders or unsecured links | Authenticated `download.php` proxy + `.htaccess` protected storage |
| Reporting | Manual spreadsheet compilation | Instant printable reports and one-click CSV exports |

## 6. Hardware & Software Requirements

### Hardware Requirements
- Processor: Dual-core 2.0 GHz or higher
- RAM: Minimum 4 GB (8 GB recommended)
- Storage: 500 MB free disk space

### Software Requirements
- Operating System: Windows 10/11, macOS, or Linux
- Local Server Stack: XAMPP (Apache 2.4+, PHP 8.x, MySQL 8.x / MariaDB)
- Code Editor: Visual Studio Code
- Browser: Google Chrome (latest)

## 7. System Architecture
The application follows a **3-Tier Modular Web Architecture**:
1. **Presentation Layer:** Responsive HTML5, Bootstrap 5, Bootstrap Icons, Chart.js, custom CSS (`assets/css/style.css`), and JavaScript (`assets/js/app.js`).
2. **Application / Business Logic Layer:** Core PHP 8.x organized into `config/`, `includes/` (authentication, CSRF, validation, utilities), `auth/`, `customer/`, and `admin/`.
3. **Data Layer:** MySQL 8.x with InnoDB storage engine, 14 normalized tables, foreign key constraints, indexes, and atomic ACID transactions (`beginTransaction()` / `commit()` / `rollBack()`).

## 8. Database Design & Entity-Relationship (ER) Overview

### Core Tables (14 Tables)
1. `users` (PK: `id`, Unique: `email`, Role: `customer` / `admin`)
2. `customer_profiles` (1:1 with `users`)
3. `insurance_plans` (PK: `id`, Unique: `plan_code`)
4. `plan_benefits` (1:N from `insurance_plans`)
5. `policy_applications` (N:1 `users`, N:1 `insurance_plans`)
6. `application_documents` (1:N from `policy_applications`)
7. `nominees` (1:N from `policy_applications`)
8. `policies` (1:1 `policy_applications`, N:1 `users`, N:1 `insurance_plans`)
9. `payments` (N:1 `policies`, N:1 `users`, Unique: `transaction_id`)
10. `claims` (N:1 `policies`, N:1 `users`, Unique: `claim_number`)
11. `claim_documents` (1:N from `claims`)
12. `claim_status_history` (1:N from `claims`, N:1 `users`)
13. `notifications` (N:1 `users`)
14. `admin_activity_logs` (N:1 `users`)

### ER Diagram (Mermaid)
```mermaid
erDiagram
    USERS ||--o| CUSTOMER_PROFILES : has
    USERS ||--o{ POLICY_APPLICATIONS : submits
    INSURANCE_PLANS ||--o{ PLAN_BENEFITS : includes
    INSURANCE_PLANS ||--o{ POLICY_APPLICATIONS : selected_in
    POLICY_APPLICATIONS ||--o{ NOMINEES : designates
    POLICY_APPLICATIONS ||--o{ APPLICATION_DOCUMENTS : attaches
    POLICY_APPLICATIONS ||--o| POLICIES : generates
    POLICIES ||--o{ PAYMENTS : receives
    POLICIES ||--o{ CLAIMS : covers
    CLAIMS ||--o{ CLAIM_DOCUMENTS : attaches
    CLAIMS ||--o{ CLAIM_STATUS_HISTORY : tracks
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ ADMIN_ACTIVITY_LOGS : records
```

## 9. Data Flow Diagram (DFD Level 0 & Level 1 Summary)
- **Level 0 (Context):** Customer and Administrator interact with the central **Health Insurance Management System** to manage plans, policies, simulated payments, claims, and reports.
- **Level 1 Processes:**
  1. `1.0 Authentication & RBAC` -> reads/writes `users`, `customer_profiles`.
  2. `2.0 Plan Catalog & Comparison` -> reads/writes `insurance_plans`, `plan_benefits`.
  3. `3.0 Policy Application & Issuance` -> reads/writes `policy_applications`, `nominees`, `application_documents`, `policies`.
  4. `4.0 Simulated Premium Payment` -> reads/writes `payments`, updates `policies` status to `Active`.
  5. `5.0 Claim Processing` -> reads/writes `claims`, `claim_documents`, `claim_status_history`.
  6. `6.0 Analytics & Reporting` -> aggregates all operational tables for charts and CSV exports.

## 10. Use-Case Summary
- **Customer Actor:** Register, Login, Browse/Filter Plans, Compare Plans, Apply for Policy, View Policies, Print Policy Certificate, Make Simulated Payment, Print Receipt, Submit Claim, Upload Documents, Track Claim Timeline, Manage Profile/Password.
- **Administrator Actor:** Login, View Analytics Dashboard, Manage Customers, Create/Edit/Deactivate Plans, Review Applications, Manage Policies, Monitor Payments, Adjudicate & Settle Claims, Export CSV Reports, Monitor Activity Logs.

## 11. Testing Documentation (Test Cases)

| Test ID | Test Scenario | Input | Expected Result | Actual Result | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| TC-01 | Customer Registration | Valid details + strong password | Account & profile created; redirected to login | Account created with bcrypt hash | Pass |
| TC-02 | Duplicate Email Prevention | Existing email `aarav.sharma@example.com` | Validation error blocking duplicate registration | Error displayed; no duplicate inserted | Pass |
| TC-03 | Login & Logout | Valid credentials -> Logout | Session created, redirected by role; logout destroys session | Authenticated and logged out cleanly | Pass |
| TC-04 | Unauthorized Admin Access | Customer visits `/admin/dashboard.php` | HTTP 403 / redirected to customer dashboard | Access blocked with flash alert | Pass |
| TC-05 | Plan Creation | Admin adds new plan with benefits | Plan stored and visible in customer catalog | Plan created and listed | Pass |
| TC-06 | Plan Deletion Guard | Admin tries deleting plan linked to policy | Deletion blocked; prompted to deactivate | Delete button hidden / server blocks delete | Pass |
| TC-07 | Insurance Plan Comparison | Customer selects 3 active plans | Side-by-side table with diff rows highlighted | 3 plans compared cleanly | Pass |
| TC-08 | Age Eligibility Validation | 30-yr-old applies for SeniorCare Gold (55-80) | Server rejects application with age error | Rejected with clear message | Pass |
| TC-09 | Application Approval & Policy Gen | Admin approves application | Pending policy auto-generated with unique `HIMS-` # | Policy created & customer notified | Pass |
| TC-10 | Simulated Payment Success | Customer pays Pending policy (Success) | `TXN-` recorded; policy becomes Active with start/expiry | Policy activated; receipt shown | Pass |
| TC-11 | Simulated Payment Failure | Customer selects Failure simulation | `Failed` transaction logged; policy remains Pending | Failure logged; no activation | Pass |
| TC-12 | Claim Submission (Active Policy) | Valid amount + PDF upload | Claim `CLM-` created; initial history logged | Claim submitted successfully | Pass |
| TC-13 | Claim Exceeding Coverage | Claim amount > remaining sum insured | Server rejects claim with coverage limit error | Blocked with clear message | Pass |
| TC-14 | Secure Document Download | Customer A requests Customer B's document | HTTP 403 Access Denied | Unauthorized access blocked | Pass |
| TC-15 | Claim Approval & Settlement | Admin enters settlement & updates status | Claim updated, `claim_status_history` appended | Timeline and notification updated | Pass |
| TC-16 | Policy Auto-Expiry | Active policy with past `expiry_date` | Automatically marked `Expired` on sync | Status updated & notification sent | Pass |
| TC-17 | Report & CSV Export | Admin exports Active Policies CSV | Valid `.csv` file downloaded | CSV generated with all rows | Pass |

## 12. Conclusion & Future Enhancements
CareShield HIMS delivers a complete, secure, and maintainable health insurance web application tailored for academic evaluation.
**Future Enhancements:**
- Integration with real PCI-DSS compliant payment gateways (Razorpay / Stripe) in production.
- Email/SMS notification delivery via PHPMailer and SMS APIs.
- Hospital network locator with cashless pre-authorization workflows.
- Multi-member family floater dependent cards and automated renewal reminders.
