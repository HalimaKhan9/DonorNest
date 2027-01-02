<?php
/*
 * Every database query lives in this file. The pages only call these functions.
 */

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Operation\FindOneAndUpdate;

const SEARCH_LIMIT = 48;
const MAX_OPEN_REQUESTS = 10;

const ATTEMPT_MINUTES = 15;
const WAIT_ERROR = 'Too many attempts. Please wait ' . ATTEMPT_MINUTES . ' minutes and try again.';
const MAX_PASSWORD_ATTEMPTS = 5;
const MAX_LOGINS_PER_NETWORK = 30;
const MAX_ACCOUNTS_PER_NETWORK = 20;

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
    // These match the sort order of the search, so it can stop after the first page of results
    collection('donors')->createIndex(['createdAt' => -1, '_id' => 1]);
    collection('donors')->createIndex(['bloodGroup' => 1, 'createdAt' => -1, '_id' => 1]);
    collection('donors')->createIndex(['city' => 1, 'bloodGroup' => 1, 'createdAt' => -1, '_id' => 1]);
    collection('requests')->createIndex(['requesterId' => 1, 'createdAt' => -1]);
    collection('requests')->createIndex(['donorId' => 1, 'createdAt' => -1]);
    collection('requests')->createIndex(['status' => 1]);
    // One pending request per donor, even if the form is sent twice at the same moment
    collection('requests')->createIndex(
        ['requesterId' => 1, 'donorId' => 1],
        ['unique' => true, 'partialFilterExpression' => ['status' => 'Pending']]
    );
    // MongoDB deletes old attempts by itself
    collection('attempts')->createIndex(['expiresAt' => 1], ['expireAfterSeconds' => 0]);
}

// Returns null when a unique index refuses the document because it already exists.
function insertUnique(string $collection, array $document): ?ObjectId
{
    try {
        return collection($collection)->insertOne($document)->getInsertedId();
    } catch (BulkWriteException $error) {
        if ($error->getCode() === 11000) {
            return null;
        }
        throw $error;
    }
}


// Users

// Returns null if the email already has an account.
function createUser(string $name, string $email, string $passwordHash, string $phone): ?ObjectId
{
    return insertUnique('users', [
        'name'         => $name,
        'email'        => $email,
        'passwordHash' => $passwordHash,
        'phone'        => $phone,
        'createdAt'    => new UTCDateTime(),
    ]);
}

function findUserByEmail(string $email): ?object
{
    return collection('users')->findOne(['email' => $email]);
}

function findUserById(ObjectId $userId): ?object
{
    return collection('users')->findOne(['_id' => $userId], ['projection' => ['name' => 1, 'sessionVersion' => 1]]);
}

function findAccount(ObjectId $userId): ?object
{
    return collection('users')->findOne(['_id' => $userId]);
}

function updateUser(ObjectId $userId, string $name, string $phone): void
{
    collection('users')->updateOne(['_id' => $userId], ['$set' => ['name' => $name, 'phone' => $phone]]);
}

// Also ends the sessions on other devices, see currentUserId(). Returns the new session version.
function updatePassword(ObjectId $userId, string $passwordHash): int
{
    return collection('users')->findOneAndUpdate(
        ['_id' => $userId],
        ['$set' => ['passwordHash' => $passwordHash], '$inc' => ['sessionVersion' => 1]],
        ['returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
    )->sessionVersion;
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

// Phone numbers keyed by user id, limited to donors who accepted a request from this person
// and hidden again a few days after the blood was needed.
// This is the only query that reads someone else's phone number.
function findSharedPhones(ObjectId $requesterId): array
{
    $donorIds = collection('requests')->distinct('donorId', [
        'requesterId' => $requesterId,
        'status'      => 'Accepted',
        '$or'         => [
            ['neededBy' => null],
            ['neededBy' => ['$gte' => daysAgo(PHONE_DAYS)]],
        ],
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

// Returns null if this user already has a donor profile.
function createDonor(ObjectId $userId, string $bloodGroup, string $gender, string $city, string $area, ?UTCDateTime $lastDonation, bool $available = true): ?ObjectId
{
    return insertUnique('donors', [
        'userId'       => $userId,
        'bloodGroup'   => $bloodGroup,
        'gender'       => $gender,
        'city'         => $city,
        'area'         => $area,
        'lastDonation' => $lastDonation,
        'available'    => $available,
        'createdAt'    => new UTCDateTime(),
    ]);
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

// An empty $bloodGroups means any group, and an empty city or area means everywhere.
function searchFilter(array $bloodGroups, string $city, string $area): array
{
    $filter = availableDonorFilter();
    if ($bloodGroups !== []) {
        $filter['bloodGroup'] = ['$in' => $bloodGroups];
    }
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
    $newestFirst = fn(array $groups, int $limit): array => collection('donors')->find(
        searchFilter($groups, $city, $area),
        ['sort' => ['createdAt' => -1, '_id' => 1], 'limit' => $limit]
    )->toArray();

    if ($bloodGroups === []) {
        return $newestFirst([], SEARCH_LIMIT);
    }

    // One indexed query per group is much faster than sorting all matching donors at once
    $donors = [];
    foreach ($bloodGroups as $group) {
        if (count($donors) === SEARCH_LIMIT) {
            break;
        }
        array_push($donors, ...$newestFirst([$group], SEARCH_LIMIT - count($donors)));
    }
    return $donors;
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
    return collection('donors')->estimatedDocumentCount();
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

// Returns null if this person already has a pending request with the donor.
// An expired one is replaced, because it can no longer be answered.
function createRequest(
    ObjectId $requesterId,
    ObjectId $donorId,
    string $bloodGroup,
    int $units,
    string $hospital,
    UTCDateTime $neededBy,
    string $urgency,
    string $note = ''
): ?ObjectId {
    collection('requests')->deleteOne([
        'requesterId' => $requesterId,
        'donorId'     => $donorId,
        'status'      => 'Pending',
        'neededBy'    => ['$lt' => new UTCDateTime(today())],
    ]);

    return insertUnique('requests', [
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
    ]);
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

function countOpenRequests(ObjectId $requesterId): int
{
    return collection('requests')->countDocuments(['requesterId' => $requesterId] + openRequestFilter());
}

// Ids of the donors who still have to answer this person.
function findPendingDonorIds(ObjectId $requesterId): array
{
    $ids = collection('requests')->distinct('donorId', ['requesterId' => $requesterId] + openRequestFilter());
    return array_map(strval(...), $ids);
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


// Attempts at things that can be guessed or flooded. Each one is counted before it is
// checked, so sending many at the same moment does not get around the limit.

function attemptId(string $action, string $who): string
{
    return hash('sha256', $action . '|' . $who);
}

function tooManyAttempts(string $action, string $who, int $limit): bool
{
    $id = attemptId($action, $who);
    $now = new UTCDateTime();

    // The cleanup in MongoDB runs about once a minute, so an old counter can still be here
    collection('attempts')->deleteOne(['_id' => $id, 'expiresAt' => ['$lte' => $now]]);

    $attempt = collection('attempts')->findOneAndUpdate(
        ['_id' => $id],
        [
            '$inc'         => ['count' => 1],
            '$setOnInsert' => ['expiresAt' => new UTCDateTime((time() + ATTEMPT_MINUTES * 60) * 1000)],
        ],
        ['upsert' => true, 'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
    );
    return $attempt->count > $limit;
}

function clearAttempts(string $action, string $who): void
{
    collection('attempts')->deleteOne(['_id' => attemptId($action, $who)]);
}

// Takes back one attempt, so people who share a network are not blocked by each other's logins.
function forgiveAttempt(string $action, string $who): void
{
    collection('attempts')->updateOne(['_id' => attemptId($action, $who)], ['$inc' => ['count' => -1]]);
}

// The email is counted together with the network, so a stranger guessing
// passwords cannot lock the real owner out.
function tooManyLogins(string $email, string $network): bool
{
    return tooManyAttempts('login', $email . '|' . $network, MAX_PASSWORD_ATTEMPTS)
        || tooManyAttempts('login-network', $network, MAX_LOGINS_PER_NETWORK);
}

function clearLogins(string $email, string $network): void
{
    clearAttempts('login', $email . '|' . $network);
    forgiveAttempt('login-network', $network);
}
