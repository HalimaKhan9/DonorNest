<?php

const PHONE_ERROR = 'Enter an 11-digit mobile number that starts with 03.';

function nameError(string $name): ?string
{
    return preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .'-]{1,59}$/u", $name)
        ? null
        : 'Enter your name using 2 to 60 letters.';
}

// "0300 1234567" becomes "0300-1234567". Returns null if it is not a mobile number.
function formatPhone(string $phone): ?string
{
    $digits = preg_replace('/[\s-]/', '', $phone);
    return preg_match('/^03\d{9}$/', $digits) ? substr($digits, 0, 4) . '-' . substr($digits, 4) : null;
}

// bcrypt ignores everything after 72 bytes, so longer passwords are refused.
function passwordError(string $password): ?string
{
    return strlen($password) < 8 || strlen($password) > 72
        ? 'Use a password with 8 to 72 characters.'
        : null;
}
