<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../app/Helpers/McpDraftUpdateHelper.php';

final class McpDraftUpdateHelperTest extends TestCase
{
    private const ALLOWED = ['name_bn', 'resident', 'marital_status', 'present_address_id', 'permanent_address_id', 'union_id'];
    private const INT_FIELDS = ['present_address_id', 'permanent_address_id', 'union_id'];
    private const ADDRESS_COLUMNS = ['village_en', 'village_bn', 'rbs_en', 'rbs_bn', 'holding_no', 'ward_no', 'district_en', 'district_bn', 'upazila_en', 'upazila_bn', 'union_en', 'union_bn', 'postoffice_en', 'postoffice_bn'];
    private const ALIASES = ['post_office_en' => 'postoffice_en', 'post_office_bn' => 'postoffice_bn'];

    private function collect(array $fields): array
    {
        return McpDraftUpdateHelper::collectUpdates(
            $fields,
            self::ALLOWED,
            self::INT_FIELDS,
            self::ADDRESS_COLUMNS,
            self::ALIASES
        );
    }

    public function testCollectsDirectAndPrefixedAddressUpdatesWithAliases(): void
    {
        $result = $this->collect([
            'name_bn' => '  রহিম  ',
            'present_address_id' => '12',
            'union_id' => 7,
            'permanent_ward_no' => ' 4 ',
            'permanent_union_bn' => 'ডেমো ইউনিয়ন',
            'permanent_post_office_bn' => 'ডেমো পোস্ট',
            'permanent_village_en' => 'Demo Village',
            'unknown_field' => 'ignored',
        ]);

        $this->assertSame('রহিম', $result['direct']['name_bn']);
        $this->assertSame(12, $result['direct']['present_address_id']);
        $this->assertSame(7, $result['direct']['union_id']);
        $this->assertSame([
            'ward_no' => '4',
            'union_bn' => 'ডেমো ইউনিয়ন',
            'postoffice_bn' => 'ডেমো পোস্ট',
            'village_en' => 'Demo Village',
        ], $result['address']['permanent']);
        $this->assertSame([], $result['address']['present']);
        $this->assertSame(['unknown_field'], $result['ignored']);
    }

    public function testNormalizesResidentAndMaritalStatusValues(): void
    {
        $result = $this->collect([
            'resident' => 'স্থায়ী',
            'marital_status' => 'বিবাহিত',
        ]);

        $this->assertSame('permanent', $result['direct']['resident']);
        $this->assertSame('Married', $result['direct']['marital_status']);
    }

    public function testRejectsNonScalarFieldValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Field 'permanent_ward_no' must be a scalar value.");
        $this->collect(['permanent_ward_no' => ['3']]);
    }

    public function testRejectsNullFieldValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->collect(['permanent_ward_no' => null]);
    }

    public function testRejectsInvalidIntegerFields(): void
    {
        foreach ([0, -1, '0', 'abc', '1.5', true] as $invalid) {
            try {
                $this->collect(['permanent_address_id' => $invalid]);
                $this->fail('Expected invalid address ID to be rejected: ' . var_export($invalid, true));
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('permanent_address_id must be a positive integer.', $e->getMessage());
            }
        }
    }

    public function testMergeAddressRowPreservesUntouchedColumns(): void
    {
        $existing = [
            'type' => 'permanent',
            'village_en' => 'Old Village',
            'village_bn' => 'পুরাতন গ্রাম',
            'ward_no' => '1',
            'postoffice_bn' => 'পুরাতন পোস্ট',
            'district_en' => 'Dhaka',
        ];

        $merged = McpDraftUpdateHelper::mergeAddressRow(
            self::ADDRESS_COLUMNS,
            $existing,
            ['ward_no' => '9', 'village_bn' => 'নতুন গ্রাম']
        );

        $this->assertSame('Old Village', $merged['village_en']);
        $this->assertSame('নতুন গ্রাম', $merged['village_bn']);
        $this->assertSame('9', $merged['ward_no']);
        $this->assertSame('পুরাতন পোস্ট', $merged['postoffice_bn']);
        $this->assertSame('Dhaka', $merged['district_en']);
        $this->assertSame('', $merged['rbs_en']);
    }

    public function testPlanAddressSaveUpdatesOwnMatchingRowInPlace(): void
    {
        $plan = McpDraftUpdateHelper::planAddressSave('permanent', false, 5, 5, 3, ['type' => 'permanent'], false);

        $this->assertSame(['mode' => 'update', 'address_id' => 5], $plan);
    }

    public function testPlanAddressSaveCreatesWhenApplicationHasNoAddressRow(): void
    {
        $plan = McpDraftUpdateHelper::planAddressSave('present', false, 0, 0, 0, null, false);

        $this->assertSame(['mode' => 'create', 'address_id' => null], $plan);
    }

    public function testPlanAddressSaveRejectsMissingExplicitAddress(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Address not found for permanent_address_id=99.');
        McpDraftUpdateHelper::planAddressSave('permanent', true, 99, 5, 3, null, false);
    }

    public function testPlanAddressSaveRejectsWrongAddressType(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('permanent_address_id refers to an address row of type "present"');
        McpDraftUpdateHelper::planAddressSave('permanent', true, 9, 5, 3, ['type' => 'present'], false);
    }

    public function testPlanAddressSaveRejectsNewExplicitAddressLinkedToAnotherApplication(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('permanent_address_id is already linked to another application.');
        McpDraftUpdateHelper::planAddressSave('permanent', true, 9, 5, 3, ['type' => 'permanent'], true);
    }

    public function testPlanAddressSaveRejectsPresentAndPermanentCollision(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must reference different address rows');
        McpDraftUpdateHelper::planAddressSave('present', true, 3, 5, 3, ['type' => 'present'], false);
    }

    public function testPlanAddressSaveCopiesOnWriteWhenRowIsShared(): void
    {
        $permanentShared = McpDraftUpdateHelper::planAddressSave('permanent', false, 5, 5, 3, ['type' => 'permanent'], true);
        $presentShared = McpDraftUpdateHelper::planAddressSave('present', true, 5, 5, 3, ['type' => 'present'], true);
        $legacyWrongType = McpDraftUpdateHelper::planAddressSave('present', false, 5, 5, 3, ['type' => 'permanent'], false);

        $this->assertSame('copy_on_write', $permanentShared['mode']);
        $this->assertSame('copy_on_write', $presentShared['mode']);
        $this->assertSame('copy_on_write', $legacyWrongType['mode']);
    }

    public function testBuildApplicationUpdateSupportsAddressOnlyChange(): void
    {
        $update = McpDraftUpdateHelper::buildApplicationUpdate([], 'APP-1');

        // Address-only updates must not throw or build an empty SET clause; they touch edit_date.
        $this->assertSame('UPDATE applications SET edit_date = NOW() WHERE application_id = ? LIMIT 1', $update['sql']);
        $this->assertSame('s', $update['types']);
        $this->assertSame(['APP-1'], $update['vals']);
    }

    public function testBuildApplicationUpdateBindsDirectFieldsWithCorrectTypes(): void
    {
        $update = McpDraftUpdateHelper::buildApplicationUpdate([
            'name_bn' => 'রহিম',
            'permanent_address_id' => 5,
        ], 'APP-1');

        $this->assertSame('UPDATE applications SET name_bn = ?, permanent_address_id = ?, edit_date = NOW() WHERE application_id = ? LIMIT 1', $update['sql']);
        $this->assertSame('sis', $update['types']);
        $this->assertSame(['রহিম', 5, 'APP-1'], $update['vals']);
    }
}
