<?php
use MongoDB\BSON\UTCDateTime;

const BLOOD_GROUPS = ['O-', 'O+', 'A-', 'A+', 'B-', 'B+', 'AB-', 'AB+'];

// Red cells only. Patient's group => groups they can receive, best match first.
const COMPATIBLE_DONORS = [
    'O-'  => ['O-'],
    'O+'  => ['O+', 'O-'],
    'A-'  => ['A-', 'O-'],
    'A+'  => ['A+', 'A-', 'O+', 'O-'],
    'B-'  => ['B-', 'O-'],
    'B+'  => ['B+', 'B-', 'O+', 'O-'],
    'AB-' => ['AB-', 'A-', 'B-', 'O-'],
    'AB+' => ['AB+', 'AB-', 'A+', 'A-', 'B+', 'B-', 'O+', 'O-'],
];

const PLACES = [
    'Faisalabad' => [
        'Abdullahpur', 'Batala Colony', 'D Ground', 'Ghulam Muhammad Abad', 'Gulberg',
        'Jinnah Colony', 'Kohinoor City', 'Madina Town', 'Millat Town', 'Peoples Colony',
        'Samanabad', 'Satiana Road', 'Susan Road', 'University Campus', 'Other area',
    ],
    'Lahore' => [
        'Defence', 'Garden Town', 'Gulberg', 'Iqbal Town', 'Johar Town', 'Model Town', 'Other area',
    ],
    'Islamabad' => [
        'Blue Area', 'F-8', 'G-10', 'H-12', 'I-8', 'Other area',
    ],
];

// Days between two donations. Women need longer to build up their iron again.
const REST_DAYS = ['Male' => 90, 'Female' => 120];
const MAX_UNITS = 10;

// How long a shared phone number stays visible after the day the blood was needed
const PHONE_DAYS = 7;

// How far ahead a request can be planned
const MAX_DAYS_AHEAD = 60;

function canDonateTo(string $donorGroup, string $patientGroup): bool
{
    return in_array($donorGroup, COMPATIBLE_DONORS[$patientGroup] ?? [], true);
}

// Days are stored as midnight UTC, so "today" has to be built the same way.
function today(): DateTimeImmutable
{
    return new DateTimeImmutable(date('Y-m-d'), new DateTimeZone('UTC'));
}

// Older profiles have no gender, so they get the longer rest to be safe.
function restDays(object $donor): int
{
    return REST_DAYS[$donor->gender ?? ''] ?? max(REST_DAYS);
}

function daysAgo(int $days): UTCDateTime
{
    return new UTCDateTime(today()->modify("-$days days"));
}

function isResting(object $donor): bool
{
    return $donor->lastDonation !== null
        && $donor->lastDonation->toDateTime() > daysAgo(restDays($donor))->toDateTime();
}

function restEndsOn(object $donor): string
{
    return $donor->lastDonation->toDateTime()->modify('+' . restDays($donor) . ' days')->format('j M Y');
}

// Expired is worked out from the date and never saved. A request can be answered
// until the end of the day it is needed. Requests without a date do not expire.
function requestStatus(object $request): string
{
    $neededBy = $request->neededBy ?? null;
    if ($request->status === 'Pending' && $neededBy !== null && $neededBy->toDateTime() < today()) {
        return 'Expired';
    }
    return $request->status;
}

function sharesPhone(object $request): bool
{
    $neededBy = $request->neededBy ?? null;
    return $request->status === 'Accepted'
        && ($neededBy === null || $neededBy->toDateTime() >= daysAgo(PHONE_DAYS)->toDateTime());
}
