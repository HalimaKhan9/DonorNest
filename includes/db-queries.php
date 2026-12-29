<?php
/*
 * Every database query lives in this file. The pages only call these functions.
 */

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Driver\Exception\BulkWriteException;

const SEARCH_LIMIT = 48;
const MAX_LOGIN_ATTEMPTS = 5;
const LOGIN_WAIT_MINUTES = 15;

function collection(string $name): Collection
{
    static $database = null;

    if ($database === null) {
        $config = appConfig();
        $client = new Client($config['mongo_uri'], ['serverSelectionTimeoutMS' => 3000]);
        $database = $client->selectDatabase($config['db_name']);
    }

    return $database->selectCollection($name);
}

// Safe to run again: MongoDB skips indexes that already exist.
function createIndexes(): void
{
    collection('users')->createIndex(['email' => 1], ['unique' => true]);
    collection('donors')->createIndex(['userId' => 1], ['unique' => true]);
    collection('donors')->createIndex(['bloodGroup' => 1, 'city' => 1, 'area' => 1]);
    collection('requests')->createIndex(['requesterId' => 1, 'createdAt' => -1]);
    collection('requests')->createIndex(['donorId' => 1, 'createdAt' => -1]);
    collection('requests')->createIndex(['status' => 1]);
    collection('loginAttempts')->createIndex(['key' => 1]);
    // MongoDB deletes old attempts by itself
    collection('loginAttempts')->createIndex(['createdAt' => 1], ['expireAfterSeconds' => LOGIN_WAIT_MINUTES * 60]);
}

// True when an insert was refused by a unique index.
function isDuplicateKey(BulkWriteException $error): bool
{
    return $error->getCode() === 11000;
}


// Users

function createUser(string $name, string $email, string $passwordHash, string $phone): ObjectId
{
    return collection('users')->insertOne([
        'name'         => $name,
        'email'        => $email,
        'passwordHash' => $passwordHash,
        'phone'        => $phone,
        'createdAt'    => new UTCDateTime(),
    ])->getInsertedId();
}

function findUserByEmail(string $email): ?object
{
    return collection('users')->findOne(['email' => $email]);
}

function findUserById(ObjectId $userId): ?object
{
    return collection('users')->findOne(['_id' => $userId], ['projection' => ['name' => 1]]);
}

function findAccount(ObjectId $userId): ?object
{
    return collection('users')->findOne(['_id' => $userId]);
}

function updateUser(ObjectId $userId, string $name, string $phone): void
{
    collection('users')->updateOne(['_id' => $userId], ['$set' => ['name' => $name, 'phone' => $phone]]);
}

function updatePassword(ObjectId $userId, string $passwordHash): void
{
    collection('users')->updateOne(['_id' => $userId], ['$set' => ['passwordHash' => $passwordHash]]);
}

// Returns names keyed by user id.
function findUserNames(array $userIds): array
{
    $users = collection('users')->find(
        ['_id' => ['$in' => $userIds]],
        ['projection' => ['name' => 1]]
    );

    $names = [];
    foreach ($users as $user) {
        $names[(string) $user->_id] = $user->name;
    }
    return $names;
}

// Phone numbers keyed by user id, limited to donors who accepted a request from this person.
// This is the only query that reads someone else's phone number.
function findSharedPhones(ObjectId $requesterId): array
{
    $donorIds = collection('requests')->distinct('donorId', [
        'requesterId' => $requesterId,
        'status'      => 'Accepted',
    ]);
    $userIds = collection('donors')->distinct('userId', ['_id' => ['$in' => $donorIds]]);
    $users = collection('users')->find(
        ['_id' => ['$in' => $userIds]],
        ['projection' => ['phone' => 1]]
    );

    $phones = [];
    foreach ($users as $user) {
        $phones[(string) $user->_id] = $user->phone;
    }
    return $phones;
}


// Donors

function createDonor(ObjectId $userId, string $bloodGroup, string $gender, string $city, string $area, ?UTCDateTime $lastDonation, bool $available = true): ObjectId
{
    return collection('donors')->insertOne([
        'userId'       => $userId,
        'bloodGroup'   => $bloodGroup,
        'gender'       => $gender,
        'city'         => $city,
        'area'         => $area,
        'lastDonation' => $lastDonation,
        'available'    => $available,
        'createdAt'    => new UTCDateTime(),
    ])->getInsertedId();
}

function findDonorById(ObjectId $donorId): ?object
{
    return collection('donors')->findOne(['_id' => $donorId]);
}

function findDonorByUser(ObjectId $userId): ?object
{
    return collection('donors')->findOne(['userId' => $userId]);
}

// Returns donor profiles keyed by donor id.
function findDonorsByIds(array $donorIds): array
{
    $donors = [];
    foreach (collection('donors')->find(['_id' => ['$in' => $donorIds]]) as $donor) {
        $donors[(string) $donor->_id] = $donor;
    }
    return $donors;
}

// Donors who are switched on and have rested long enough since their last donation.
function availableDonorFilter(): array
{
    return [
        'available' => true,
        '$or'       => [
            ['lastDonation' => null],
            ['lastDonation' => ['$lte' => daysAgo(max(REST_DAYS))]],
            ['gender' => 'Male', 'lastDonation' => ['$lte' => daysAgo(REST_DAYS['Male'])]],
        ],
    ];
}

function searchFilter(array $bloodGroups, string $city, string $area): array
{
    $filter = availableDonorFilter();
    $filter['bloodGroup'] = ['$in' => $bloodGroups];
    if ($city !== '') {
        $filter['city'] = $city;
    }
    if ($area !== '') {
        $filter['area'] = $area;
    }

    return $filter;
}

// Results follow the order of $bloodGroups, so the patient's own group comes first
// and O- donors are left for people who can only take O-.
function searchDonors(array $bloodGroups, string $city = '', string $area = ''): array
{
    return collection('donors')->aggregate([
        ['$match' => searchFilter($bloodGroups, $city, $area)],
        ['$addFields' => ['rank' => ['$indexOfArray' => [$bloodGroups, '$bloodGroup']]]],
        ['$sort' => ['rank' => 1, 'createdAt' => -1, '_id' => 1]],
        ['$limit' => SEARCH_LIMIT],
    ])->toArray();
}

function countSearchResults(array $bloodGroups, string $city = '', string $area = ''): int
{
    return collection('donors')->countDocuments(searchFilter($bloodGroups, $city, $area));
}

// Returns a count for all eight groups, with 0 where nobody is available.
function countAvailableByGroup(): array
{
    $rows = collection('donors')->aggregate([
        ['$match' => availableDonorFilter()],
        ['$group' => ['_id' => '$bloodGroup', 'total' => ['$sum' => 1]]],
    ]);

    $counts = array_fill_keys(BLOOD_GROUPS, 0);
    foreach ($rows as $row) {
        $counts[$row->_id] = $row->total;
    }
    return $counts;
}

function countAllDonors(): int
{
    return collection('donors')->countDocuments();
}

function updateDonor(ObjectId $userId, string $bloodGroup, string $gender, string $city, string $area, ?UTCDateTime $lastDonation): void
{
    collection('donors')->updateOne(
        ['userId' => $userId],
        ['$set' => [
            'bloodGroup'   => $bloodGroup,
            'gender'       => $gender,
            'city'         => $city,
            'area'         => $area,
            'lastDonation' => $lastDonation,
        ]]
    );
}

function updateAvailability(ObjectId $userId, bool $available): void
{
    collection('donors')->updateOne(['userId' => $userId], ['$set' => ['available' => $available]]);
}

// Old requests are kept, and the dashboard shows that the donor is gone.
function deleteDonor(ObjectId $userId): bool
{
    return collection('donors')->deleteOne(['userId' => $userId])->getDeletedCount() === 1;
}


// Requests

// Pending requests that have not expired. {neededBy: null} also matches requests without the field.
function openRequestFilter(): array
{
    return [
        'status' => 'Pending',
        '$or'    => [
            ['neededBy' => null],
            ['neededBy' => ['$gte' => new UTCDateTime(today())]],
        ],
    ];
}

function createRequest(
    ObjectId $requesterId,
    ObjectId $donorId,
    string $bloodGroup,
    int $units,
    string $hospital,
    UTCDateTime $neededBy,
    string $urgency,
    string $note = ''
): ObjectId {
    return collection('requests')->insertOne([
        'requesterId' => $requesterId,
        'donorId'     => $donorId,
        'bloodGroup'  => $bloodGroup,
        'units'       => $units,
        'hospital'    => $hospital,
        'neededBy'    => $neededBy,
        'urgency'     => $urgency,
        'note'        => $note,
        'status'      => 'Pending',
        'createdAt'   => new UTCDateTime(),
    ])->getInsertedId();
}

function findSentRequests(ObjectId $requesterId): array
{
    return collection('requests')->find(
        ['requesterId' => $requesterId],
        ['sort' => ['createdAt' => -1]]
    )->toArray();
}

function findReceivedRequests(ObjectId $donorId): array
{
    return collection('requests')->find(
        ['donorId' => $donorId],
        ['sort' => ['createdAt' => -1]]
    )->toArray();
}

function hasPendingRequest(ObjectId $requesterId, ObjectId $donorId): bool
{
    return collection('requests')->findOne([
        'requesterId' => $requesterId,
        'donorId'     => $donorId,
    ] + openRequestFilter()) !== null;
}

function countAcceptedRequests(): int
{
    return collection('requests')->countDocuments(['status' => ['$in' => ['Accepted', 'Completed']]]);
}

// The filter makes sure donors can only answer their own requests, and only once.
function answerRequest(ObjectId $requestId, ObjectId $donorId, string $status): bool
{
    return collection('requests')->updateOne(
        ['_id' => $requestId, 'donorId' => $donorId] + openRequestFilter(),
        ['$set' => ['status' => $status]]
    )->getModifiedCount() === 1;
}

// Marks the request as completed and starts the donor's rest period.
function completeRequest(ObjectId $requestId, ObjectId $donorId): bool
{
    $completed = collection('requests')->updateOne(
        ['_id' => $requestId, 'donorId' => $donorId, 'status' => 'Accepted'],
        ['$set' => ['status' => 'Completed', 'completedAt' => new UTCDateTime()]]
    )->getModifiedCount() === 1;

    if ($completed) {
        collection('donors')->updateOne(
            ['_id' => $donorId],
            ['$set' => ['lastDonation' => new UTCDateTime(today())]]
        );
    }
    return $completed;
}

function cancelRequest(ObjectId $requestId, ObjectId $requesterId): bool
{
    return collection('requests')->deleteOne([
        '_id'         => $requestId,
        'requesterId' => $requesterId,
        'status'      => 'Pending',
    ])->getDeletedCount() === 1;
}


// Failed logins. The key is email and IP address together, so a stranger
// guessing passwords cannot lock the real owner out.

function loginKey(string $email): string
{
    return hash('sha256', $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}

function tooManyLogins(string $email): bool
{
    // The cleanup in MongoDB runs about once a minute, so the time is checked here too
    $since = new UTCDateTime((time() - LOGIN_WAIT_MINUTES * 60) * 1000);
    return collection('loginAttempts')->countDocuments([
        'key'       => loginKey($email),
        'createdAt' => ['$gte' => $since],
    ]) >= MAX_LOGIN_ATTEMPTS;
}

function addFailedLogin(string $email): void
{
    collection('loginAttempts')->insertOne(['key' => loginKey($email), 'createdAt' => new UTCDateTime()]);
}

function clearFailedLogins(string $email): void
{
    collection('loginAttempts')->deleteMany(['key' => loginKey($email)]);
}
