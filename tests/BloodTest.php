<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BloodTest extends TestCase
{
    public function testOnlyTheRightGroupsAreCompatible(): void
    {
        foreach (BLOOD_GROUPS as $donor) {
            $this->assertTrue(canDonateTo('O-', $donor), "O- should help $donor");
            $this->assertTrue(canDonateTo($donor, 'AB+'), "AB+ should accept $donor");

            foreach (BLOOD_GROUPS as $patient) {
                $this->assertSame($this->isSafe($donor, $patient), canDonateTo($donor, $patient), "$donor to $patient");
            }
        }
    }

    // Red cells are safe when the patient already has every antigen the donor has.
    private function isSafe(string $donor, string $patient): bool
    {
        $antigens = fn(string $group) => str_split(str_replace(['O', '-'], '', $group));
        return array_diff(array_filter($antigens($donor)), $antigens($patient)) === [];
    }

    public function testUnknownPatientGroupMatchesNobody(): void
    {
        $this->assertFalse(canDonateTo('O-', 'C+'));
    }

    #[DataProvider('donationDays')]
    public function testDonorsRestForNinetyDays(?int $daysAgo, bool $resting): void
    {
        $donor = (object) ['lastDonation' => $daysAgo === null ? null : day(-$daysAgo)];
        $this->assertSame($resting, isResting($donor));
    }

    public static function donationDays(): array
    {
        return [
            'never donated' => [null, false],
            'today'         => [0, true],
            '89 days ago'   => [89, true],
            '90 days ago'   => [90, false],
        ];
    }

    #[DataProvider('requests')]
    public function testRequestStatus(string $saved, ?int $neededInDays, string $shown): void
    {
        $request = (object) ['status' => $saved];
        if ($neededInDays !== null) {
            $request->neededBy = day($neededInDays);
        }
        $this->assertSame($shown, requestStatus($request));
    }

    public static function requests(): array
    {
        return [
            'still open on the last day' => ['Pending', 0, 'Pending'],
            'closed the day after'       => ['Pending', -1, 'Expired'],
            'accepted never expires'     => ['Accepted', -5, 'Accepted'],
            'no date saved'              => ['Pending', null, 'Pending'],
        ];
    }
}
