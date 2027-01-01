<?php

use PHPUnit\Framework\TestCase;

/**
 * Regression coverage for the "Office of the Registrar" fields on the birth
 * edit form (/birth/edit/{id}).
 *
 * History: BirthService::saveBirth() used to unconditionally overwrite
 * district_office_en / upazila_office_en / union_office_en by parsing
 * office_name_en. Real office names such as "KULLA UNION PARISHAD" (no comma)
 * wiped district/upazila to '', and "ZONE - 7, DHAKA SOUTH CITY CORPORATION"
 * truncated the upazila. Explicit form/MCP values must stay authoritative;
 * name parsing is only a fallback for fields left empty.
 */
final class BirthOfficeFieldsPersistenceTest extends TestCase
{
    public function testExplicitOfficeFieldsAreNotOverwrittenForUnionParishad(): void
    {
        $data = [
            'office_name_en' => 'KULLA UNION PARISHAD',
            'district_office_en' => 'DHAKA',
            'upazila_office_en' => 'DHAMRAI',
            'union_office_en' => 'KULLA',
        ];

        $result = BirthService::applyOfficeNameFallback($data);

        self::assertSame('DHAKA', $result['district_office_en']);
        self::assertSame('DHAMRAI', $result['upazila_office_en']);
        self::assertSame('KULLA', $result['union_office_en']);
    }

    public function testExplicitOfficeFieldsAreNotTruncatedForHyphenatedZone(): void
    {
        $data = [
            'office_name_en' => 'ZONE - 7, DHAKA SOUTH CITY CORPORATION',
            'district_office_en' => 'DHAKA',
            'upazila_office_en' => 'DHAKA SOUTH CITY CORPORATION',
            'union_office_en' => 'ZONE - 7',
        ];

        $result = BirthService::applyOfficeNameFallback($data);

        self::assertSame('DHAKA', $result['district_office_en']);
        self::assertSame('DHAKA SOUTH CITY CORPORATION', $result['upazila_office_en']);
        self::assertSame('ZONE - 7', $result['union_office_en']);
    }

    public function testFallbackDerivesEmptyFieldsForCanonicalZoneFormat(): void
    {
        $data = [
            'office_name_en' => 'ZONE 7, DHAKA SOUTH CITY CORPORATION',
            'district_office_en' => '',
            'upazila_office_en' => '',
            'union_office_en' => '',
        ];

        $result = BirthService::applyOfficeNameFallback($data);

        self::assertSame('DHAKA', $result['district_office_en']);
        self::assertSame('SOUTH CITY CORPORATION', $result['upazila_office_en']);
        self::assertSame('7', $result['union_office_en']);
    }

    public function testFallbackIsPerFieldIndependent(): void
    {
        $data = [
            'office_name_en' => 'ZONE 7, DHAKA SOUTH CITY CORPORATION',
            'district_office_en' => 'CUSTOM DISTRICT',
            'upazila_office_en' => '',
            'union_office_en' => '',
        ];

        $result = BirthService::applyOfficeNameFallback($data);

        // Explicit district kept; empty upazila/union still derived.
        self::assertSame('CUSTOM DISTRICT', $result['district_office_en']);
        self::assertSame('SOUTH CITY CORPORATION', $result['upazila_office_en']);
        self::assertSame('7', $result['union_office_en']);
    }

    public function testWhitespaceOnlyValuesAreTreatedAsEmpty(): void
    {
        $data = [
            'office_name_en' => 'ZONE 7, DHAKA SOUTH CITY CORPORATION',
            'district_office_en' => '   ',
            'upazila_office_en' => "\t",
            'union_office_en' => '  ',
        ];

        $result = BirthService::applyOfficeNameFallback($data);

        self::assertSame('DHAKA', $result['district_office_en']);
        self::assertSame('SOUTH CITY CORPORATION', $result['upazila_office_en']);
        self::assertSame('7', $result['union_office_en']);
    }

    public function testExplicitZeroIsPreserved(): void
    {
        $data = [
            'office_name_en' => 'SOME OFFICE',
            'district_office_en' => '0',
            'upazila_office_en' => '0',
            'union_office_en' => '0',
        ];

        $result = BirthService::applyOfficeNameFallback($data);

        self::assertSame('0', $result['district_office_en']);
        self::assertSame('0', $result['upazila_office_en']);
        self::assertSame('0', $result['union_office_en']);
    }

    public function testEmptyOfficeNameLeavesDataUntouched(): void
    {
        $data = [
            'office_name_en' => '',
            'district_office_en' => 'DHAKA',
            'upazila_office_en' => 'DHAMRAI',
            'union_office_en' => 'KULLA',
        ];

        $result = BirthService::applyOfficeNameFallback($data);

        self::assertSame($data, $result);
    }

    public function testMissingOfficeNameKeyIsSafe(): void
    {
        $data = [
            'district_office_en' => 'DHAKA',
        ];

        $result = BirthService::applyOfficeNameFallback($data);

        self::assertSame('DHAKA', $result['district_office_en']);
    }
}
