<?php

use MongoDB\BSON\ObjectId;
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
        foreach (['users', 'donors', 'requests', 'attempts'] as $name) {
            collection($name)->deleteMany([]);
        }
        $this->requester = createUser('Sana Riaz', 'sana@example.com', 'hash', '0300-0000001');
        $this->donorUser = createUser('Bilal Akram', 'bilal@example.com', 'hash', '0300-0000002');
        $this->donor = createDonor($this->donorUser, 'O-', 'Male', 'Lahore', 'Gulberg', null);
    }

    private function request(int $neededInDays = 1): ?ObjectId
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
        $this->assertNull(createUser('Someone Else', 'sana@example.com', 'hash', '0300-0000003'));
        $this->assertNull(createDonor($this->donorUser, 'A+', 'Male', 'Lahore', 'Gulberg', null));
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

    public function testSearchWithoutAGroupShowsTheNewestDonors(): void
    {
        $newest = createDonor(new ObjectId(), 'B+', 'Male', 'Lahore', 'Gulberg', null);
        collection('donors')->updateOne(['_id' => $newest], ['$set' => ['createdAt' => day(1)]]);

        $found = searchDonors([]);
        $this->assertCount(2, $found);
        $this->assertEquals($newest, $found[0]->_id);
        $this->assertSame(2, countSearchResults([]));
    }

    public function testPhoneIsHiddenAgainAWeekAfterTheDate(): void
    {
        $request = $this->request();
        answerRequest($request, $this->donor, 'Accepted');

        foreach ([-PHONE_DAYS => 1, -PHONE_DAYS - 1 => 0] as $neededBy => $phones) {
            collection('requests')->updateOne(['_id' => $request], ['$set' => ['neededBy' => day($neededBy)]]);
            $this->assertCount($phones, findSharedPhones($this->requester));
            $this->assertSame($phones === 1, sharesPhone(collection('requests')->findOne(['_id' => $request])));
        }
    }

    public function testASecondPendingRequestIsRefused(): void
    {
        $first = $this->request();
        $this->assertNull($this->request());
        $this->assertSame(1, countOpenRequests($this->requester));
        $this->assertSame([(string) $this->donor], findPendingDonorIds($this->requester));

        answerRequest($first, $this->donor, 'Rejected');
        $this->assertNotNull($this->request());
    }

    public function testANewRequestReplacesAnExpiredOne(): void
    {
        $this->request(-1);
        $this->assertNotNull($this->request());
        $this->assertCount(1, findSentRequests($this->requester));
    }

    public function testPasswordChangeRaisesTheSessionVersion(): void
    {
        $this->assertSame(1, updatePassword($this->requester, 'new hash'));
        $this->assertSame(2, updatePassword($this->requester, 'newer hash'));
        $this->assertSame(2, findUserById($this->requester)->sessionVersion);
        $this->assertSame('newer hash', findAccount($this->requester)->passwordHash);
    }

    public function testLoginIsBlockedAfterFiveFailures(): void
    {
        for ($i = 0; $i < MAX_PASSWORD_ATTEMPTS; $i++) {
            $this->assertFalse(tooManyLogins('sana@example.com', 'home'));
        }
        $this->assertTrue(tooManyLogins('sana@example.com', 'home'));
        $this->assertFalse(tooManyLogins('sana@example.com', 'office'));
        $this->assertFalse(tooManyLogins('bilal@example.com', 'home'));

        clearLogins('sana@example.com', 'home');
        $this->assertFalse(tooManyLogins('sana@example.com', 'home'));
    }

    public function testOneNetworkCannotTryManyAccounts(): void
    {
        for ($i = 0; $i < MAX_LOGINS_PER_NETWORK; $i++) {
            $this->assertFalse(tooManyLogins("user$i@example.com", 'home'));
        }
        $this->assertTrue(tooManyLogins('another@example.com', 'home'));
        $this->assertFalse(tooManyLogins('another@example.com', 'office'));
    }

    public function testAttemptsStartAgainAfterTheWait(): void
    {
        tooManyAttempts('register', 'home', 1);
        $this->assertTrue(tooManyAttempts('register', 'home', 1));

        collection('attempts')->updateMany([], ['$set' => ['expiresAt' => day(-1)]]);
        $this->assertFalse(tooManyAttempts('register', 'home', 1));
    }
}
