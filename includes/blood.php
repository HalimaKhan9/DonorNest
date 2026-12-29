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

const REST_DAYS = 90;

function canDonateTo(string $donorGroup, string $patientGroup): bool
{
    return in_array($donorGroup, COMPATIBLE_DONORS[$patientGroup] ?? [], true);
}

// Someone whose last donation was on or before this date can donate again.
function ninetyDaysAgo(): UTCDateTime
{
    $today = new DateTimeImmutable(date('Y-m-d'), new DateTimeZone('UTC'));
    return new UTCDateTime($today->modify('-' . REST_DAYS . ' days'));
}

function isResting(object $donor): bool
{
    return $donor->lastDonation !== null
        && $donor->lastDonation->toDateTime() > ninetyDaysAgo()->toDateTime();
}

function restEndsOn(object $donor): string
{
    return $donor->lastDonation->toDateTime()->modify('+' . REST_DAYS . ' days')->format('j M Y');
}
