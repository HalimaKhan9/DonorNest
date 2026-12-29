<?php

use MongoDB\BSON\ObjectId;
use MongoDB\Driver\Exception\BulkWriteException;
use PHPUnit\Framework\TestCase;

final class QueriesTest extends TestCase
{
    private ObjectId $requester;
    private ObjectId $donorUser;
    private ObjectId $donor;

    public static function setUpBeforeClass(): void
    {
        createIndexes();
    }

    protected function setUp(): void
    {
        foreach (['users', 'donors', 'requests', 'loginAttempts'] as $name) {
            collection($name)->deleteMany([]);
        }
        $this->requester = createUser('Sana Riaz', 'sana@example.com', 'hash', '0300-0000001');
        $this->donorUser = createUser('Bilal Akram', 'bilal@example.com', 'hash', '0300-0000002');
        $this->donor = createDonor($this->donorUser, 'O-', 'Male', 'Lahore', 'Gulberg', null);
    }

    private function request(int $neededInDays = 1): ObjectId
    {
        return createRequest($this->requester, $this->donor, 'A+', 1, 'City Care Hospital', day($neededInDays), 'Normal');
    }

    public function testSearchLeavesOutRestingAndSwitchedOffDonors(): void
    {
        createDonor(new ObjectId(), 'O-', 'Male', 'Lahore', 'Gulberg', day(-10));
        createDonor(new ObjectId(), 'O-', 'Male', 'Lahore', 'Gulberg', null, false);
        createDonor(new ObjectId(), 'B+', 'Male', 'Lahore', 'Gulberg', null);

        $found = searchDonors(['O-'], 'Lahore');
        $this->assertCount(1, $found);
        $this->assertEquals($this->donor, $found[0]->_id);
        $this->assertSame([], searchDonors(['O-'], 'Islamabad'));

        $counts = countAvailableByGroup();
        $this->assertSame([1, 1, 0], [$counts['O-'], $counts['B+'], $counts['AB+']]);
    }

    public function testSearchShowsThePatientsOwnGroupFirstAndStopsAtTheLimit(): void
    {
        createDonor(new ObjectId(), 'A+', 'Male', 'Lahore', 'Gulberg', null);
        $groups = array_map(fn($donor) => $donor->bloodGroup, searchDonors(COMPATIBLE_DONORS['A+']));
        $this->assertSame(['A+', 'O-'], $groups);

        for ($i = 0; $i < SEARCH_LIMIT; $i++) {
            createDonor(new ObjectId(), 'A+', 'Male', 'Lahore', 'Gulberg', null);
        }
        $this->assertCount(SEARCH_LIMIT, searchDonors(COMPATIBLE_DONORS['A+']));
        $this->assertSame(SEARCH_LIMIT + 2, countSearchResults(COMPATIBLE_DONORS['A+']));
    }

    public function testWomenComeBackToTheSearchLaterThanMen(): void
    {
        collection('donors')->deleteMany([]);
        $man = createDonor(new ObjectId(), 'O-', 'Male', 'Lahore', 'Gulberg', day(-100));
        $woman = createDonor(new ObjectId(), 'O-', 'Female', 'Lahore', 'Gulberg', day(-100));
        $this->assertEquals([$man], array_map(fn($donor) => $donor->_id, searchDonors(['O-'])));

        collection('donors')->updateOne(['_id' => $woman], ['$set' => ['lastDonation' => day(-120)]]);
        $this->assertCount(2, searchDonors(['O-']));
    }

    public function testEmailAndDonorProfileAreUnique(): void
    {
        try {
            createUser('Someone Else', 'sana@example.com', 'hash', '0300-0000003');
            $this->fail('The same email was saved twice.');
        } catch (BulkWriteException $error) {
            $this->assertTrue(isDuplicateKey($error));
        }

        $this->expectException(BulkWriteException::class);
        createDonor($this->donorUser, 'A+', 'Male', 'Lahore', 'Gulberg', null);
    }

    public function testPhoneIsSharedOnlyWhileARequestIsAccepted(): void
    {
        $request = $this->request();
        $this->assertSame([], findSharedPhones($this->requester));

        answerRequest($request, $this->donor, 'Accepted');
        $this->assertSame([(string) $this->donorUser => '0300-0000002'], findSharedPhones($this->requester));
        $this->assertSame([], findSharedPhones(new ObjectId()));

        completeRequest($request, $this->donor);
        $this->assertSame([], findSharedPhones($this->requester));
    }

    public function testOnlyTheAskedDonorCanAnswerAndOnlyOnce(): void
    {
        $request = $this->request();
        $this->assertFalse(answerRequest($request, new ObjectId(), 'Accepted'));
        $this->assertTrue(answerRequest($request, $this->donor, 'Rejected'));
        $this->assertFalse(answerRequest($request, $this->donor, 'Accepted'));
    }

    public function testExpiredRequestsAreClosed(): void
    {
        $expired = $this->request(-1);
        $this->assertFalse(hasPendingRequest($this->requester, $this->donor));
        $this->assertFalse(answerRequest($expired, $this->donor, 'Accepted'));

        $this->request(0);
        $this->assertTrue(hasPendingRequest($this->requester, $this->donor));
    }

    public function testCompletingARequestStartsTheRestPeriod(): void
    {
        $request = $this->request();
        $this->assertFalse(completeRequest($request, $this->donor), 'It is not accepted yet');
        $this->assertFalse(isResting(findDonorById($this->donor)));

        answerRequest($request, $this->donor, 'Accepted');
        $this->assertTrue(completeRequest($request, $this->donor));
        $this->assertTrue(isResting(findDonorById($this->donor)));
        $this->assertSame([], searchDonors(['O-']));
    }

    public function testOnlyTheRequesterCanCancel(): void
    {
        $request = $this->request();
        $this->assertFalse(cancelRequest($request, $this->donorUser));
        $this->assertTrue(cancelRequest($request, $this->requester));
    }

    public function testLoginIsBlockedAfterFiveFailures(): void
    {
        for ($i = 0; $i < MAX_LOGIN_ATTEMPTS; $i++) {
            $this->assertFalse(tooManyLogins('sana@example.com'));
            addFailedLogin('sana@example.com');
        }
        $this->assertTrue(tooManyLogins('sana@example.com'));
        $this->assertFalse(tooManyLogins('bilal@example.com'));

        clearFailedLogins('sana@example.com');
        $this->assertFalse(tooManyLogins('sana@example.com'));
    }
}
