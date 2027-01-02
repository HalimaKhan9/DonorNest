<?php

use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase
{
    public function testArraysAreNotAcceptedAsText(): void
    {
        $this->assertSame('', inputText(['email' => ['$ne' => '1']], 'email'));
        $this->assertSame('a@b.pk', inputText(['email' => ' a@b.pk '], 'email'));
    }

    public function testObjectIds(): void
    {
        $this->assertNull(toObjectId('not-an-id'));
        $this->assertSame('665f1c2e8a1b2c3d4e5f6a01', (string) toObjectId('665f1c2e8a1b2c3d4e5f6a01'));
    }

    public function testImpossibleDatesAreRefused(): void
    {
        $this->assertNull(dateFromInput('2026-02-31'));
        $this->assertNull(dateFromInput('tomorrow'));
        $this->assertNotNull(dateFromInput('2028-02-29'));
    }

    public function testPhoneNumbers(): void
    {
        $this->assertSame('0300-1234567', formatPhone('0300 1234567'));
        $this->assertNull(formatPhone('0421234567'));
        $this->assertNull(formatPhone('+923001234567'));
    }

    public function testNamesAndPasswords(): void
    {
        $this->assertNull(nameError("Zoë D'Souza"));
        $this->assertNotNull(nameError('<script>'));
        $this->assertNotNull(passwordError('short'));
        $this->assertNotNull(passwordError(str_repeat('a', 73)));
        $this->assertNotNull(passwordError("nul\0byte inside"));
        $this->assertNull(passwordError('long enough'));
    }

    public function testUnknownUsersNeverMatchAPassword(): void
    {
        $user = (object) ['passwordHash' => hashPassword('Demo@1234')];
        $this->assertTrue(passwordMatches('Demo@1234', $user));
        $this->assertFalse(passwordMatches('wrong', $user));
        $this->assertFalse(passwordMatches('Demo@1234', null));
        $this->assertFalse(password_needs_rehash(UNKNOWN_USER_HASH, PASSWORD_BCRYPT, ['cost' => PASSWORD_COST]));
    }

    public function testIpv6AddressesAreGroupedByNetwork(): void
    {
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::1';
        $network = visitorNetwork();
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::9';
        $this->assertSame($network, visitorNetwork());

        $_SERVER['REMOTE_ADDR'] = '203.0.113.5';
        $this->assertSame('203.0.113.5', visitorNetwork());
        unset($_SERVER['REMOTE_ADDR']);
    }

    public function testLineBreaksAreRemovedFromOneLineFields(): void
    {
        $this->assertSame('City Care Hospital', inputLine(['hospital' => " City\r\n Care   Hospital "], 'hospital'));
    }

    public function testShortNameHidesTheSurname(): void
    {
        $this->assertSame('Ayesha S.', shortName('Ayesha Siddiq'));
        $this->assertSame('Ayesha', shortName('Ayesha'));
    }
}
