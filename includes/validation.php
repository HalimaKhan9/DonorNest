<?php

const PHONE_ERROR = 'Enter an 11-digit mobile number that starts with 03.';

// The dummy hash has to use the same cost
const PASSWORD_COST = 10;
const UNKNOWN_USER_HASH = '$2y$10$pJYNUucQmdyufsOTovBTjOUiH9rvUuIIH38vCyTRovBm8NvDMxa9W';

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

// bcrypt ignores everything after 72 bytes and cannot hash a NUL byte.
function passwordError(string $password): ?string
{
    return strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")
        ? 'Use a password with 8 to 72 characters.'
        : null;
}

function hashPassword(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => PASSWORD_COST]);
}

// Without an account the password is checked against a dummy hash. It takes the same time,
// so the answer does not reveal which emails are registered.
function passwordMatches(string $password, ?object $user): bool
{
    $matches = password_verify($password, $user->passwordHash ?? UNKNOWN_USER_HASH);
    return $matches && $user !== null;
}

// The first half of an IPv6 address, because one home connection can use all of the second half.
function visitorNetwork(): string
{
    $address = $_SERVER['REMOTE_ADDR'] ?? '';
    $bytes = (string) @inet_pton($address);
    return strlen($bytes) === 16 ? bin2hex(substr($bytes, 0, 8)) : $address;
}
