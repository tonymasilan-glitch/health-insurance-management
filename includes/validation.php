<?php
declare(strict_types=1);

/**
 * Server-Side Input Validation Functions
 */

function validate_required(array $data, array $fields): array
{
    $errors = [];
    foreach ($fields as $key => $label) {
        if (!isset($data[$key]) || trim((string)$data[$key]) === '') {
            $errors[] = "{$label} is required.";
        }
    }
    return $errors;
}

function validate_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validate_mobile(string $mobile): bool
{
    return preg_match('/^[0-9]{10,15}$/', preg_replace('/[\s\-+]/', '', $mobile)) === 1;
}

function validate_password_strength(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must contain at least one uppercase letter, one lowercase letter, and one number.';
    }
    return null;
}

function validate_date_string(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function validate_positive_number(mixed $val): bool
{
    return is_numeric($val) && (float)$val > 0;
}
