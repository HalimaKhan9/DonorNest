<?php
// Small helpers for output, form input and dates.

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

function e(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return appConfig()['base_url'] . '/' . $path;
}

// The version in the link makes browsers pick up a changed file.
function asset(string $path): string
{
    return url('assets/' . $path) . '?v=' . @filemtime(__DIR__ . '/../assets/' . $path);
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function isPost(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

// Arrays such as email[$ne]=1 become an empty string, so nobody can inject query operators.
function inputText(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    return trim($value);
}

// For one-line fields: line breaks and repeated spaces become a single space.
function inputLine(array $source, string $key): string
{
    return preg_replace('/\s+/u', ' ', inputText($source, $key));
}

// Passwords are not trimmed, because spaces can be part of them.
function inputPassword(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

// Returns an empty string for anything that is not one of the eight groups.
function inputBloodGroup(array $source, string $key): string
{
    $group = inputText($source, $key);
    return in_array($group, BLOOD_GROUPS, true) ? $group : '';
}

function toObjectId(string $id): ?ObjectId
{
    return preg_match('/^[a-f0-9]{24}$/iD', $id) ? new ObjectId($id) : null;
}

// Returns null for dates that do not exist, such as 2026-02-31.
function dateFromInput(string $text): ?UTCDateTime
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));
    return $date && $date->format('Y-m-d') === $text ? new UTCDateTime($date) : null;
}

function showDate(UTCDateTime $date): string
{
    return $date->toDateTime()->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('j M Y');
}

// "Ayesha Siddiq" becomes "Ayesha S." so full names are not public in the search.
function shortName(string $name): string
{
    $parts = preg_split('/\s+/', $name);
    return count($parts) > 1 ? $parts[0] . ' ' . mb_substr(end($parts), 0, 1) . '.' : $name;
}
