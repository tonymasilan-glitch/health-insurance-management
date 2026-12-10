-- ============================================================================
-- HEALTH INSURANCE MANAGEMENT SYSTEM (HIMS)
-- MySQL 8.x Database Schema & Sample Data
-- Engine: InnoDB | Charset: utf8mb4
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `health_insurance_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `health_insurance_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `admin_activity_logs`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `claim_status_history`;
DROP TABLE IF EXISTS `claim_documents`;
DROP TABLE IF EXISTS `claims`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `policies`;
DROP TABLE IF EXISTS `nominees`;
DROP TABLE IF EXISTS `application_documents`;
DROP TABLE IF EXISTS `policy_applications`;
DROP TABLE IF EXISTS `plan_benefits`;
DROP TABLE IF EXISTS `insurance_plans`;
DROP TABLE IF EXISTS `customer_profiles`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. users
-- Stores authentication and role data for customers and administrators
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `failed_login_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL DEFAULT NULL,
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. customer_profiles
-- Extended personal and demographic details for customers (1:1 with users)
-- ----------------------------------------------------------------------------
CREATE TABLE `customer_profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `mobile` VARCHAR(20) NOT NULL,
  `date_of_birth` DATE NOT NULL,
  `gender` ENUM('Male', 'Female', 'Other') NOT NULL,
  `address` TEXT NOT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `state` VARCHAR(80) DEFAULT NULL,
  `postal_code` VARCHAR(20) DEFAULT NULL,
  `blood_group` VARCHAR(10) DEFAULT NULL,
  `emergency_contact` VARCHAR(20) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customer_profiles_user_id` (`user_id`),
  KEY `idx_customer_mobile` (`mobile`),
  CONSTRAINT `fk_customer_profiles_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. insurance_plans
-- Catalog of health insurance plans managed by administrators
-- ----------------------------------------------------------------------------
CREATE TABLE `insurance_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `plan_code` VARCHAR(30) NOT NULL,
  `plan_name` VARCHAR(150) NOT NULL,
  `plan_category` ENUM('Individual', 'Family Floater', 'Senior Citizen', 'Critical Illness') NOT NULL DEFAULT 'Individual',
  `description` TEXT NOT NULL,
  `annual_premium` DECIMAL(12,2) NOT NULL,
  `coverage_amount` DECIMAL(14,2) NOT NULL,
  `policy_duration_years` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `min_entry_age` TINYINT UNSIGNED NOT NULL DEFAULT 18,
  `max_entry_age` TINYINT UNSIGNED NOT NULL DEFAULT 65,
  `hospitalization_coverage` VARCHAR(255) NOT NULL,
  `room_rent_limit` VARCHAR(150) NOT NULL,
  `waiting_period` VARCHAR(120) NOT NULL,
  `pre_existing_disease_coverage` VARCHAR(200) NOT NULL,
  `maternity_benefits` VARCHAR(200) NOT NULL DEFAULT 'Not Covered',
  `additional_benefits` TEXT NULL,
  `exclusions` TEXT NOT NULL,
  `terms_and_conditions` TEXT NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_insurance_plans_code` (`plan_code`),
  KEY `idx_plans_active_premium` (`is_active`, `annual_premium`),
  KEY `idx_plans_coverage` (`coverage_amount`),
  CONSTRAINT `fk_plans_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. plan_benefits
-- Structured itemized benefits per insurance plan (1:N with insurance_plans)
-- ----------------------------------------------------------------------------
CREATE TABLE `plan_benefits` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `plan_id` INT UNSIGNED NOT NULL,
  `benefit_title` VARCHAR(120) NOT NULL,
  `benefit_description` VARCHAR(255) NOT NULL,
  `is_highlighted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_plan_benefits_plan_id` (`plan_id`),
  CONSTRAINT `fk_plan_benefits_plan`
    FOREIGN KEY (`plan_id`) REFERENCES `insurance_plans` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. policy_applications
-- Customer applications for insurance plans
-- ----------------------------------------------------------------------------
CREATE TABLE `policy_applications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `application_number` VARCHAR(40) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `plan_id` INT UNSIGNED NOT NULL,
  `applicant_name` VARCHAR(120) NOT NULL,
  `applicant_dob` DATE NOT NULL,
  `applicant_age` TINYINT UNSIGNED NOT NULL,
  `contact_mobile` VARCHAR(20) NOT NULL,
  `contact_email` VARCHAR(150) NOT NULL,
  `contact_address` TEXT NOT NULL,
  `has_pre_existing_conditions` TINYINT(1) NOT NULL DEFAULT 0,
  `medical_declaration` TEXT NOT NULL,
  `relevant_medical_info` TEXT NULL,
  `application_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` ENUM('Pending', 'Under Review', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
  `documents_requested` TINYINT(1) NOT NULL DEFAULT 0,
  `admin_remarks` TEXT NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_application_number` (`application_number`),
  KEY `idx_applications_customer` (`customer_id`),
  KEY `idx_applications_plan` (`plan_id`),
  KEY `idx_applications_status` (`status`),
  CONSTRAINT `fk_applications_customer`
    FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_applications_plan`
    FOREIGN KEY (`plan_id`) REFERENCES `insurance_plans` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_applications_reviewer`
    FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. application_documents
-- Supporting documents uploaded for policy applications
-- ----------------------------------------------------------------------------
CREATE TABLE `application_documents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `application_id` INT UNSIGNED NOT NULL,
  `document_type` VARCHAR(80) NOT NULL DEFAULT 'ID / Medical Proof',
  `original_filename` VARCHAR(255) NOT NULL,
  `stored_filename` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL,
  `uploaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_app_docs_application` (`application_id`),
  CONSTRAINT `fk_app_docs_application`
    FOREIGN KEY (`application_id`) REFERENCES `policy_applications` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. nominees
-- Nominee information associated with a policy application
-- ----------------------------------------------------------------------------
CREATE TABLE `nominees` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `application_id` INT UNSIGNED NOT NULL,
  `nominee_name` VARCHAR(120) NOT NULL,
  `relationship` VARCHAR(60) NOT NULL,
  `nominee_dob` DATE NOT NULL,
  `nominee_contact` VARCHAR(20) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_nominees_application` (`application_id`),
  CONSTRAINT `fk_nominees_application`
    FOREIGN KEY (`application_id`) REFERENCES `policy_applications` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. policies
-- Issued insurance policies created after application approval
-- ----------------------------------------------------------------------------
CREATE TABLE `policies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `policy_number` VARCHAR(40) NOT NULL,
  `application_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `plan_id` INT UNSIGNED NOT NULL,
  `premium_amount` DECIMAL(12,2) NOT NULL,
  `coverage_amount` DECIMAL(14,2) NOT NULL,
  `policy_duration_years` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `start_date` DATE NULL DEFAULT NULL,
  `expiry_date` DATE NULL DEFAULT NULL,
  `premium_due_date` DATE NOT NULL,
  `status` ENUM('Pending', 'Active', 'Expired', 'Cancelled') NOT NULL DEFAULT 'Pending',
  `cancellation_reason` TEXT NULL,
  `activated_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_policies_number` (`policy_number`),
  UNIQUE KEY `uq_policies_application` (`application_id`),
  KEY `idx_policies_customer_status` (`customer_id`, `status`),
  KEY `idx_policies_expiry` (`expiry_date`),
  CONSTRAINT `fk_policies_application`
    FOREIGN KEY (`application_id`) REFERENCES `policy_applications` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_policies_customer`
    FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_policies_plan`
    FOREIGN KEY (`plan_id`) REFERENCES `insurance_plans` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. payments
-- Simulated premium payment transactions
-- ----------------------------------------------------------------------------
CREATE TABLE `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_id` VARCHAR(50) NOT NULL,
  `policy_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_method` ENUM('Simulated UPI', 'Simulated Debit/Credit Card', 'Simulated Net Banking') NOT NULL,
  `payment_reference` VARCHAR(100) NULL,
  `payment_status` ENUM('Pending', 'Successful', 'Failed') NOT NULL DEFAULT 'Pending',
  `is_simulated` TINYINT(1) NOT NULL DEFAULT 1,
  `payment_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `remarks` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_transaction_id` (`transaction_id`),
  KEY `idx_payments_policy` (`policy_id`),
  KEY `idx_payments_customer` (`customer_id`),
  KEY `idx_payments_status_date` (`payment_status`, `payment_date`),
  CONSTRAINT `fk_payments_policy`
    FOREIGN KEY (`policy_id`) REFERENCES `policies` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_customer`
    FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. claims
-- Customer insurance claims against active policies
-- ----------------------------------------------------------------------------
CREATE TABLE `claims` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `claim_number` VARCHAR(40) NOT NULL,
  `policy_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `hospital_name` VARCHAR(180) NOT NULL,
  `hospitalization_date` DATE NOT NULL,
  `discharge_date` DATE NOT NULL,
  `claim_category` ENUM('Hospitalization', 'Pre-hospitalization', 'Post-hospitalization', 'Daycare treatment') NOT NULL,
  `claim_amount` DECIMAL(12,2) NOT NULL,
  `approved_amount` DECIMAL(12,2) NULL DEFAULT NULL,
  `settled_amount` DECIMAL(12,2) NULL DEFAULT NULL,
  `treatment_description` TEXT NOT NULL,
  `status` ENUM('Submitted', 'Under Review', 'Documents Required', 'Approved', 'Rejected', 'Settled') NOT NULL DEFAULT 'Submitted',
  `admin_remarks` TEXT NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_claims_number` (`claim_number`),
  KEY `idx_claims_policy` (`policy_id`),
  KEY `idx_claims_customer` (`customer_id`),
  KEY `idx_claims_status` (`status`),
  CONSTRAINT `fk_claims_policy`
    FOREIGN KEY (`policy_id`) REFERENCES `policies` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_claims_customer`
    FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_claims_reviewer`
    FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. claim_documents
-- Supporting medical bills and reports uploaded for claims
-- ----------------------------------------------------------------------------
CREATE TABLE `claim_documents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `claim_id` INT UNSIGNED NOT NULL,
  `document_label` VARCHAR(100) NOT NULL DEFAULT 'Medical Bill / Discharge Summary',
  `original_filename` VARCHAR(255) NOT NULL,
  `stored_filename` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL,
  `uploaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_claim_docs_claim` (`claim_id`),
  CONSTRAINT `fk_claim_docs_claim`
    FOREIGN KEY (`claim_id`) REFERENCES `claims` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. claim_status_history
-- Complete audit trail of every claim status transition
-- ----------------------------------------------------------------------------
CREATE TABLE `claim_status_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `claim_id` INT UNSIGNED NOT NULL,
  `old_status` VARCHAR(40) NULL,
  `new_status` VARCHAR(40) NOT NULL,
  `remarks` TEXT NULL,
  `changed_by` INT UNSIGNED NULL DEFAULT NULL,
  `changed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_claim_history_claim` (`claim_id`),
  CONSTRAINT `fk_claim_history_claim`
    FOREIGN KEY (`claim_id`) REFERENCES `claims` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_claim_history_user`
    FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. notifications
-- In-app notifications for customers and administrators
-- ----------------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `type` ENUM('info', 'success', 'warning', 'danger') NOT NULL DEFAULT 'info',
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_read` (`user_id`, `is_read`),
  CONSTRAINT `fk_notifications_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. admin_activity_logs
-- Audit trail of administrative actions across the system
-- ----------------------------------------------------------------------------
CREATE TABLE `admin_activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT UNSIGNED NOT NULL,
  `action` VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(60) NOT NULL,
  `entity_id` INT UNSIGNED NULL,
  `description` TEXT NOT NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_logs_admin` (`admin_id`),
  KEY `idx_admin_logs_entity` (`entity_type`, `entity_id`),
  CONSTRAINT `fk_admin_logs_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SAMPLE DATA FOR ACADEMIC DEMONSTRATION
-- Default Credentials:
--   Admin:    No predefined admin (create once via /admin/setup.php)
--   Customer: aarav.sharma@example.com / Customer@123
--   Customer: priya.nair@example.com / Customer@123
--   Customer: rohan.verma@example.com / Customer@123
-- ============================================================================

INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `role`, `status`) VALUES
(2, 'Aarav Sharma', 'aarav.sharma@example.com', '$2y$10$.w/3Eldt2pQWK8LGV8xseuwQnXMGSIe4fbs/63Zc7NGNMnTvOaAgS', 'customer', 'active'),
(3, 'Priya Nair', 'priya.nair@example.com', '$2y$10$.w/3Eldt2pQWK8LGV8xseuwQnXMGSIe4fbs/63Zc7NGNMnTvOaAgS', 'customer', 'active'),
(4, 'Rohan Verma', 'rohan.verma@example.com', '$2y$10$.w/3Eldt2pQWK8LGV8xseuwQnXMGSIe4fbs/63Zc7NGNMnTvOaAgS', 'customer', 'active');

INSERT INTO `customer_profiles` (`user_id`, `mobile`, `date_of_birth`, `gender`, `address`, `city`, `state`, `postal_code`, `blood_group`, `emergency_contact`) VALUES
(2, '9876543210', '1994-05-14', 'Male', '42 Green Park Avenue, Koramangala', 'Bengaluru', 'Karnataka', '560034', 'O+', '9876500001'),
(3, '9845123456', '1990-11-22', 'Female', '18 Lotus Residency, Adyar', 'Chennai', 'Tamil Nadu', '600020', 'A+', '9845100002'),
(4, '9123456789', '1962-03-08', 'Male', '75 Heritage Enclave, Civil Lines', 'Jaipur', 'Rajasthan', '302006', 'B+', '9123400003');

INSERT INTO `insurance_plans`
(`id`, `plan_code`, `plan_name`, `plan_category`, `description`, `annual_premium`, `coverage_amount`, `policy_duration_years`, `min_entry_age`, `max_entry_age`, `hospitalization_coverage`, `room_rent_limit`, `waiting_period`, `pre_existing_disease_coverage`, `maternity_benefits`, `additional_benefits`, `exclusions`, `terms_and_conditions`, `is_active`, `created_by`)
VALUES
(1, 'HIMS-ESS-01', 'CareShield Essential', 'Individual',
 'Affordable individual health protection covering inpatient hospitalization, daycare procedures, and emergency ambulance expenses.',
 7500.00, 300000.00, 1, 18, 55,
 'In-patient hospitalization up to 100% of sum insured, 30 days pre & 60 days post hospitalization',
 'Up to Rs. 3,000/day (Standard Twin Sharing)',
 '30 days initial waiting period',
 'Covered after 36 months of continuous coverage',
 'Not Covered',
 'Annual preventive health check-up, Cashless treatment at 4,500+ network hospitals, Emergency ambulance up to Rs. 2,000.',
 'Cosmetic surgery, self-inflicted injuries, experimental treatments, non-allopathic OPD expenses.',
 'Sample academic policy terms: Coverage is subject to age eligibility, truthful medical disclosure, and timely annual premium payment.',
 1, NULL),

(2, 'HIMS-FAM-02', 'FamilyGuard Plus', 'Family Floater',
 'Comprehensive family floater plan designed for young families with maternity cover, newborn cover, and high sum insured.',
 16500.00, 1000000.00, 1, 18, 60,
 '100% sum insured for in-patient care, ICU charges without capping, 60 days pre & 90 days post hospitalization',
 'Single Private AC Room (No sub-limit)',
 '30 days initial waiting period; 24 months for maternity',
 'Covered after 24 months of continuous coverage',
 'Covered up to Rs. 50,000 (Normal) / Rs. 75,000 (C-Section) after 24-month waiting period',
 '100% No-Claim Bonus restoration, Free annual family health check-up, Daycare procedures (500+ listed), Domiciliary hospitalization.',
 'War or nuclear perils, dental treatments unless due to accident, non-prescribed supplements, fertility treatments.',
 'Sample academic policy terms: Policy activates upon administrator approval and successful simulated premium payment.',
 1, NULL),

(3, 'HIMS-SEN-03', 'SeniorCare Gold', 'Senior Citizen',
 'Specialized healthcare protection tailored for senior citizens with shorter waiting periods for chronic conditions and home care support.',
 24000.00, 750000.00, 1, 55, 80,
 'Full in-patient hospitalization, modern treatments, cataract & joint replacement coverage',
 'Single Private Room up to 2% of sum insured/day',
 '30 days initial waiting period',
 'Covered after 12 months of continuous coverage (co-pay 10% applies)',
 'Not Applicable',
 'Tele-consultation with specialists, AYUSH inpatient treatment up to Rs. 50,000, Home healthcare support, Ambulance up to Rs. 5,000.',
 'Unproven therapies, substance abuse related hospitalization, external durable medical equipment unless prescribed.',
 'Sample academic policy terms: Senior citizens aged 55-80 are eligible. Medical disclosure is mandatory during application.',
 1, NULL),

(4, 'HIMS-CRT-04', 'CritiSecure Shield', 'Critical Illness',
 'High-value critical illness and major hospitalization cover protecting against 32 life-threatening conditions including cardiac and oncology care.',
 19500.00, 2000000.00, 2, 21, 65,
 'Comprehensive tertiary hospitalization, organ donor expenses, chemotherapy & radiotherapy',
 'Any Room Category (including Deluxe/Suite)',
 '90 days initial waiting period for critical illnesses',
 'Covered after 24 months of continuous coverage',
 'Not Covered',
 'Second medical opinion from global specialists, Air ambulance up to Rs. 1,50,000, Recovery benefit lump sum.',
 'Pre-existing critical illness diagnosed within 90 days of policy inception, non-medical consumables.',
 'Sample academic policy terms: 2-year multi-year policy tenure with locked premium rates.',
 1, NULL),

(5, 'HIMS-PRM-05', 'Vitality Supreme 360', 'Individual',
 'All-inclusive flagship health plan with zero room-rent restrictions, global emergency cover, and wellness rewards.',
 28500.00, 2500000.00, 2, 18, 65,
 'Unlimited automatic restoration of sum insured, 60 days pre & 180 days post hospitalization',
 'No Room Rent Capping (Any Room)',
 '30 days initial waiting period',
 'Covered after 12 months of continuous coverage',
 'Covered up to Rs. 1,00,000 after 12-month waiting period',
 'OPD consultation allowance up to Rs. 10,000/year, Worldwide emergency hospitalization, Mental healthcare inpatient cover.',
 'Cosmetic procedures, adventure sports injuries, breach of law injuries.',
 'Sample academic policy terms: Demonstration plan showcasing high-tier health insurance benefits.',
 1, NULL);

INSERT INTO `plan_benefits` (`plan_id`, `benefit_title`, `benefit_description`, `is_highlighted`) VALUES
(1, 'Cashless Hospitalization', 'Access 4,500+ network hospitals with cashless approval.', 1),
(1, 'Daycare Procedures', 'Covers 250+ daycare surgeries requiring less than 24 hours admission.', 1),
(1, 'Preventive Check-up', 'One complimentary annual health check-up.', 0),
(2, 'Maternity & Newborn Cover', 'Covers delivery expenses and newborn care up to 90 days.', 1),
(2, 'No-Claim Bonus', '20% increase in sum insured for every claim-free year up to 100%.', 1),
(2, 'Zero Room Rent Sub-limit', 'Single Private AC room covered without daily monetary cap.', 0),
(3, 'Short PED Waiting Period', 'Pre-existing diseases covered after just 12 months.', 1),
(3, 'AYUSH Treatment Cover', 'Covers Ayurveda, Yoga, Unani, Siddha, and Homeopathy hospitalization.', 1),
(3, 'Specialist Tele-Consultation', 'Unlimited virtual consultations with empaneled physicians.', 0),
(4, '32 Critical Illnesses', 'Covers cancer, coronary artery bypass, stroke, kidney failure, and more.', 1),
(4, 'Air Ambulance Cover', 'Emergency medical evacuation up to Rs. 1,50,000.', 1),
(5, 'Automatic Sum Restoration', '100% sum insured automatically restored if exhausted during policy year.', 1),
(5, 'OPD & Wellness Cover', 'Rs. 10,000 annual allowance for doctor visits and diagnostics.', 1),
(5, 'Global Emergency Cover', 'Emergency hospitalization coverage during international travel.', 1);

-- Sample Applications
INSERT INTO `policy_applications`
(`id`, `application_number`, `customer_id`, `plan_id`, `applicant_name`, `applicant_dob`, `applicant_age`, `contact_mobile`, `contact_email`, `contact_address`, `has_pre_existing_conditions`, `medical_declaration`, `relevant_medical_info`, `application_date`, `status`, `admin_remarks`, `reviewed_by`, `reviewed_at`)
VALUES
(1, 'APP-2026-100001', 2, 2, 'Aarav Sharma', '1994-05-14', 32, '9876543210', 'aarav.sharma@example.com', '42 Green Park Avenue, Koramangala, Bengaluru', 0, 'I declare all details provided are accurate to the best of my knowledge.', 'No chronic illnesses or surgeries in the last 5 years.', '2026-08-10 10:15:00', 'Approved', 'Eligibility verified. Approved for policy issuance.', NULL, '2026-08-11 14:30:00'),
(2, 'APP-2026-100002', 3, 1, 'Priya Nair', '1990-11-22', 36, '9845123456', 'priya.nair@example.com', '18 Lotus Residency, Adyar, Chennai', 0, 'I declare all details provided are accurate to the best of my knowledge.', 'Mild seasonal allergies only.', '2026-09-05 09:40:00', 'Approved', 'Application meets all criteria. Approved.', NULL, '2026-09-06 11:20:00'),
(3, 'APP-2026-100003', 4, 3, 'Rohan Verma', '1962-03-08', 64, '9123456789', 'rohan.verma@example.com', '75 Heritage Enclave, Civil Lines, Jaipur', 1, 'I declare all details provided are accurate to the best of my knowledge.', 'Controlled hypertension (on regular medication since 2021).', '2026-11-25 16:05:00', 'Under Review', 'Reviewing senior citizen medical disclosure.', NULL, '2026-11-26 10:00:00'),
(4, 'APP-2026-100004', 2, 4, 'Aarav Sharma', '1994-05-14', 32, '9876543210', 'aarav.sharma@example.com', '42 Green Park Avenue, Koramangala, Bengaluru', 0, 'I declare all details provided are accurate to the best of my knowledge.', 'None.', '2026-12-02 12:15:00', 'Approved', 'Approved. Awaiting initial premium payment for activation.', NULL, '2026-12-03 15:00:00');

INSERT INTO `nominees` (`application_id`, `nominee_name`, `relationship`, `nominee_dob`, `nominee_contact`) VALUES
(1, 'Ananya Sharma', 'Spouse', '1995-08-19', '9876543299'),
(2, 'Karthik Nair', 'Brother', '1988-04-12', '9845123499'),
(3, 'Sunita Verma', 'Spouse', '1965-07-21', '9123456700'),
(4, 'Ananya Sharma', 'Spouse', '1995-08-19', '9876543299');

-- Sample Policies
INSERT INTO `policies`
(`id`, `policy_number`, `application_id`, `customer_id`, `plan_id`, `premium_amount`, `coverage_amount`, `policy_duration_years`, `start_date`, `expiry_date`, `premium_due_date`, `status`, `activated_at`)
VALUES
(1, 'HIMS-2026-500001', 1, 2, 2, 16500.00, 1000000.00, 1, '2026-08-12', '2027-08-11', '2027-08-11', 'Active', '2026-08-12 09:00:00'),
(2, 'HIMS-2026-500002', 2, 3, 1, 7500.00, 300000.00, 1, '2026-09-07', '2027-09-06', '2027-09-06', 'Active', '2026-09-07 11:30:00'),
(3, 'HIMS-2026-500003', 4, 2, 4, 19500.00, 2000000.00, 2, NULL, NULL, '2026-12-25', 'Pending', NULL);

-- Sample Payments
INSERT INTO `payments`
(`id`, `transaction_id`, `policy_id`, `customer_id`, `amount`, `payment_method`, `payment_reference`, `payment_status`, `is_simulated`, `payment_date`, `remarks`)
VALUES
(1, 'TXN-20260812-881001', 1, 2, 16500.00, 'Simulated UPI', 'SIM-UPI-992104', 'Successful', 1, '2026-08-12 09:00:00', 'Initial annual premium payment (Simulated)'),
(2, 'TXN-20260907-881002', 2, 3, 7500.00, 'Simulated Net Banking', 'SIM-NB-441209', 'Successful', 1, '2026-09-07 11:30:00', 'Initial annual premium payment (Simulated)');

-- Sample Claims
INSERT INTO `claims`
(`id`, `claim_number`, `policy_id`, `customer_id`, `hospital_name`, `hospitalization_date`, `discharge_date`, `claim_category`, `claim_amount`, `approved_amount`, `settled_amount`, `treatment_description`, `status`, `admin_remarks`, `reviewed_by`, `reviewed_at`, `created_at`)
VALUES
(1, 'CLM-2026-700001', 1, 2, 'Apollo Specialty Hospital, Bengaluru', '2026-10-14', '2026-10-17', 'Hospitalization', 42500.00, 40000.00, 40000.00, 'Acute appendicitis laparoscopic surgery and 3-day inpatient recovery.', 'Settled', 'Bills verified. Non-medical consumables Rs. 2,500 deducted. Settled Rs. 40,000.', NULL, '2026-10-24 16:00:00', '2026-10-19 11:20:00'),
(2, 'CLM-2026-700002', 2, 3, 'MIOT International Hospital, Chennai', '2026-11-28', '2026-11-29', 'Daycare treatment', 18500.00, NULL, NULL, 'Daycare cataract procedure and post-operative diagnostic evaluation.', 'Under Review', 'Initial review in progress; verifying hospital discharge summary.', NULL, '2026-12-01 10:15:00', '2026-11-30 14:45:00');

INSERT INTO `claim_status_history` (`claim_id`, `old_status`, `new_status`, `remarks`, `changed_by`, `changed_at`) VALUES
(1, NULL, 'Submitted', 'Claim submitted by policyholder.', 2, '2026-10-19 11:20:00'),
(1, 'Submitted', 'Under Review', 'Assigned for medical bill verification.', NULL, '2026-10-20 10:00:00'),
(1, 'Under Review', 'Approved', 'Approved for Rs. 40,000 after policy exclusions review.', NULL, '2026-10-22 15:30:00'),
(1, 'Approved', 'Settled', 'Simulated settlement processed for Rs. 40,000.', NULL, '2026-10-24 16:00:00'),
(2, NULL, 'Submitted', 'Claim submitted by policyholder.', 3, '2026-11-30 14:45:00'),
(2, 'Submitted', 'Under Review', 'Initial review in progress; verifying hospital discharge summary.', NULL, '2026-12-01 10:15:00');

-- Sample Notifications
INSERT INTO `notifications` (`user_id`, `title`, `message`, `type`, `is_read`) VALUES
(2, 'Policy Activated: HIMS-2026-500001', 'Your FamilyGuard Plus policy is now Active until 2027-08-11.', 'success', 1),
(2, 'Claim Settled: CLM-2026-700001', 'Your claim has been settled for Rs. 40,000.00.', 'success', 0),
(2, 'Premium Payment Due', 'Your approved policy HIMS-2026-500003 (CritiSecure Shield) requires simulated premium payment of Rs. 19,500.00 to activate.', 'warning', 0),
(3, 'Claim Under Review', 'Your claim CLM-2026-700002 is currently under review by our administrator.', 'info', 0);

-- Admin activity logs will populate automatically after creating your administrator via /admin/setup.php
