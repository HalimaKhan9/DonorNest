<?php
/*
 * ALL database queries of DonorNest are in this one file.
 *
 * Database:    donornest
 * Collections: users, donors, requests
 * Operations:  insertOne, find, findOne, updateOne, deleteOne
 */

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Collection;

// Connect to MongoDB once and return the collection we ask for.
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


/* ---------------------------- users ---------------------------- */

// INSERT: save a new user when someone registers.
function createUser(string $name, string $email, string $passwordHash, string $phone): ObjectId
{
    $result = collection('users')->insertOne([
        'name'         => $name,
        'email'        => $email,
        'passwordHash' => $passwordHash,
        'phone'        => $phone,
        'createdAt'    => new UTCDateTime(),
    ]);

    return $result->getInsertedId();
}

// FIND ONE: get a user by email (used for login and to check for a duplicate email).
function findUserByEmail(string $email): ?object
{
    return collection('users')->findOne(['email' => $email]);
}

// FIND ONE: get the name of one user (the password and phone are not loaded).
function findUserById(ObjectId $userId): ?object
{
    return collection('users')->findOne(
        ['_id' => $userId],
        ['projection' => ['name' => 1]]
    );
}

// FIND: get the names of many users at once with $in (phone numbers are not loaded).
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

// FIND ONE: get a phone number, only if this requester has an accepted request with this donor.
function findDonorPhone(ObjectId $requestId, ObjectId $requesterId): ?string
{
    $request = collection('requests')->findOne([
        '_id'         => $requestId,
        'requesterId' => $requesterId,
        'status'      => 'Accepted',
    ]);
    if ($request === null) {
        return null;
    }

    $donor = findDonorById($request->donorId);
    if ($donor === null) {
        return null;
    }

    $user = collection('users')->findOne(
        ['_id' => $donor->userId],
        ['projection' => ['phone' => 1]]
    );
    return $user->phone ?? null;
}


/* ---------------------------- donors --------------------------- */

// INSERT: save a donor profile. userId is a reference to users._id.
function createDonor(ObjectId $userId, string $bloodGroup, string $city, string $area, ?UTCDateTime $lastDonation, bool $available = true): ObjectId
{
    $result = collection('donors')->insertOne([
        'userId'       => $userId,
        'bloodGroup'   => $bloodGroup,
        'city'         => $city,
        'area'         => $area,
        'lastDonation' => $lastDonation,
        'available'    => $available,
        'createdAt'    => new UTCDateTime(),
    ]);

    return $result->getInsertedId();
}

// FIND ONE: get a donor profile by its own _id.
function findDonorById(ObjectId $donorId): ?object
{
    return collection('donors')->findOne(['_id' => $donorId]);
}

// FIND ONE: get the donor profile that belongs to a user.
function findDonorByUser(ObjectId $userId): ?object
{
    return collection('donors')->findOne(['userId' => $userId]);
}

// FIND: get many donor profiles at once with $in (used on the dashboard).
function findDonorsByIds(array $donorIds): array
{
    $donors = [];
    foreach (collection('donors')->find(['_id' => ['$in' => $donorIds]]) as $donor) {
        $donors[(string) $donor->_id] = $donor;
    }
    return $donors;
}

// FIND: search donors who are available and have not donated in the last 90 days.
// $in keeps only the compatible blood groups. $or and $lte apply the 90-day rule.
function searchDonors(array $bloodGroups, string $city = '', string $area = ''): array
{
    $filter = [
        'available'  => true,
        'bloodGroup' => ['$in' => $bloodGroups],
        '$or'        => [
            ['lastDonation' => null],
            ['lastDonation' => ['$lte' => ninetyDaysAgo()]],
        ],
    ];
    if ($city !== '') {
        $filter['city'] = $city;
    }
    if ($area !== '') {
        $filter['area'] = $area;
    }

    return collection('donors')->find($filter, ['sort' => ['createdAt' => -1]])->toArray();
}

// FIND: get only the _id of every donor, so the home page can show how many there are.
function countAllDonors(): int
{
    return count(collection('donors')->find([], ['projection' => ['_id' => 1]])->toArray());
}

// UPDATE: the owner edits the donor profile ($set changes only these fields).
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

// UPDATE: the owner switches availability on or off.
function updateAvailability(ObjectId $userId, bool $available): void
{
    collection('donors')->updateOne(
        ['userId' => $userId],
        ['$set' => ['available' => $available]]
    );
}

// DELETE: the owner deletes the donor profile. Old requests stay in the database.
function deleteDonor(ObjectId $userId): bool
{
    return collection('donors')->deleteOne(['userId' => $userId])->getDeletedCount() === 1;
}


/* --------------------------- requests -------------------------- */

// INSERT: save a blood request. requesterId and donorId are references.
function createRequest(ObjectId $requesterId, ObjectId $donorId, string $bloodGroup, string $hospital, string $urgency): ObjectId
{
    $result = collection('requests')->insertOne([
        'requesterId' => $requesterId,
        'donorId'     => $donorId,
        'bloodGroup'  => $bloodGroup,
        'hospital'    => $hospital,
        'urgency'     => $urgency,
        'status'      => 'Pending',
        'createdAt'   => new UTCDateTime(),
    ]);

    return $result->getInsertedId();
}

// FIND: requests that I sent, newest first.
function findSentRequests(ObjectId $requesterId): array
{
    return collection('requests')->find(
        ['requesterId' => $requesterId],
        ['sort' => ['createdAt' => -1]]
    )->toArray();
}

// FIND: requests that my donor profile received, newest first.
function findReceivedRequests(ObjectId $donorId): array
{
    return collection('requests')->find(
        ['donorId' => $donorId],
        ['sort' => ['createdAt' => -1]]
    )->toArray();
}

// FIND ONE: check if I already have a pending request with this donor.
function hasPendingRequest(ObjectId $requesterId, ObjectId $donorId): bool
{
    return collection('requests')->findOne([
        'requesterId' => $requesterId,
        'donorId'     => $donorId,
        'status'      => 'Pending',
    ]) !== null;
}

// FIND: get only the _id of accepted requests, so the home page can show how many there are.
function countAcceptedRequests(): int
{
    return count(collection('requests')->find(
        ['status' => 'Accepted'],
        ['projection' => ['_id' => 1]]
    )->toArray());
}

// UPDATE: the donor accepts or rejects. It only works on a pending request sent to this donor.
function answerRequest(ObjectId $requestId, ObjectId $donorId, string $status): bool
{
    $result = collection('requests')->updateOne(
        ['_id' => $requestId, 'donorId' => $donorId, 'status' => 'Pending'],
        ['$set' => ['status' => $status]]
    );
    return $result->getModifiedCount() === 1;
}

// DELETE: the requester cancels. It only works on their own request while it is pending.
function cancelRequest(ObjectId $requestId, ObjectId $requesterId): bool
{
    $result = collection('requests')->deleteOne([
        '_id'         => $requestId,
        'requesterId' => $requesterId,
        'status'      => 'Pending',
    ]);
    return $result->getDeletedCount() === 1;
}
