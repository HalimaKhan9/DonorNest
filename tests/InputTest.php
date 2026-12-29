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
        $this->assertNull(passwordError('long enough'));
    }

    public function testShortNameHidesTheSurname(): void
    {
        $this->assertSame('Ayesha S.', shortName('Ayesha Siddiq'));
        $this->assertSame('Ayesha', shortName('Ayesha'));
    }
}
