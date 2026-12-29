<?php
/*
 * Every database query lives in this file. The pages only call these functions.
 */

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Driver\Exception\BulkWriteException;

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

function createDonor(ObjectId $userId, string $bloodGroup, string $city, string $area, ?UTCDateTime $lastDonation, bool $available = true): ObjectId
{
    return collection('donors')->insertOne([
        'userId'       => $userId,
        'bloodGroup'   => $bloodGroup,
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
            ['lastDonation' => ['$lte' => ninetyDaysAgo()]],
        ],
    ];
}

function searchDonors(array $bloodGroups, string $city = '', string $area = ''): array
{
    $filter = availableDonorFilter();
    $filter['bloodGroup'] = ['$in' => $bloodGroups];
    if ($city !== '') {
        $filter['city'] = $city;
    }
    if ($area !== '') {
        $filter['area'] = $area;
    }

    return collection('donors')->find($filter, ['sort' => ['createdAt' => -1]])->toArray();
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

function updateDonor(ObjectId $userId, string $bloodGroup, string $city, string $area, ?UTCDateTime $lastDonation): void
{
    collection('donors')->updateOne(
        ['userId' => $userId],
        ['$set' => [
            'bloodGroup'   => $bloodGroup,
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

function createRequest(ObjectId $requesterId, ObjectId $donorId, string $bloodGroup, string $hospital, string $urgency): ObjectId
{
    return collection('requests')->insertOne([
        'requesterId' => $requesterId,
        'donorId'     => $donorId,
        'bloodGroup'  => $bloodGroup,
        'hospital'    => $hospital,
        'urgency'     => $urgency,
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
        'status'      => 'Pending',
    ]) !== null;
}

function countAcceptedRequests(): int
{
    return collection('requests')->countDocuments(['status' => 'Accepted']);
}

// The filter makes sure donors can only answer their own requests, and only once.
function answerRequest(ObjectId $requestId, ObjectId $donorId, string $status): bool
{
    return collection('requests')->updateOne(
        ['_id' => $requestId, 'donorId' => $donorId, 'status' => 'Pending'],
        ['$set' => ['status' => $status]]
    )->getModifiedCount() === 1;
}

function cancelRequest(ObjectId $requestId, ObjectId $requesterId): bool
{
    return collection('requests')->deleteOne([
        '_id'         => $requestId,
        'requesterId' => $requesterId,
        'status'      => 'Pending',
    ])->getDeletedCount() === 1;
}
