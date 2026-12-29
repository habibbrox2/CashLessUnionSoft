<?php
/**
 * Pure validation/planning helpers for the MCP `update_application_draft` tool.
 *
 * Kept free of database access so address merge/validation rules can be unit tested.
 */
final class McpDraftUpdateHelper
{
    /**
     * Validate and split raw `fields` into direct application columns and prefixed
     * address column updates.
     *
     * @return array{direct: array<string,mixed>, address: array{present: array<string,string>, permanent: array<string,string>}, recognized: array<string,bool>, ignored: array<int,string>}
     */
    public static function collectUpdates(
        array $fields,
        array $allowed,
        array $intFields,
        array $addressColumns,
        array $addressAliases
    ): array {
        foreach ($fields as $key => $raw) {
            if (!is_scalar($raw)) {
                throw new InvalidArgumentException("Field '$key' must be a scalar value.");
            }
        }

        $recognized = [];
        $direct = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $fields)) {
                continue;
            }
            $recognized[$k] = true;
            $raw = $fields[$k];
            if (in_array($k, $intFields, true)) {
                $direct[$k] = self::positiveInt($raw, $k);
                continue;
            }

            $v = sanitize_input((string)$raw);
            if ($k === 'resident') {
                $rv = strtolower(trim((string)$v));
                $v = ['permanent'=>'permanent','temporary'=>'temporary','স্থায়ী'=>'permanent','স্থায়ী'=>'permanent','অস্থায়ী'=>'temporary','অস্থায়ী'=>'temporary',''=>'permanent'][$rv] ?? 'permanent';
            }
            if ($k === 'marital_status') {
                $mv = strtolower(trim((string)$v));
                $v = ['single'=>'Single','unmarried'=>'Single','অবিবাহিত'=>'Single','married'=>'Married','বিবাহিত'=>'Married','divorced'=>'Divorced','তালাকপ্রাপ্ত'=>'Divorced','widowed'=>'Widowed','বিধবা'=>'Widowed','বিপত্নীক'=>'Widowed','other'=>'Other','অন্যান্য'=>'Other',''=>'Single'][$mv] ?? 'Other';
            }
            $direct[$k] = $v;
        }

        $address = ['present' => [], 'permanent' => []];
        foreach ($fields as $k => $raw) {
            $k = (string)$k;
            if (isset($recognized[$k])) {
                continue;
            }
            foreach (['present', 'permanent'] as $prefix) {
                $prefixWithUnderscore = $prefix . '_';
                if (strpos($k, $prefixWithUnderscore) !== 0) {
                    continue;
                }
                $sub = substr($k, strlen($prefixWithUnderscore));
                if (isset($addressAliases[$sub])) {
                    $sub = $addressAliases[$sub];
                }
                if (in_array($sub, $addressColumns, true)) {
                    $address[$prefix][$sub] = (string)sanitize_input((string)$raw);
                    $recognized[$k] = true;
                }
                break;
            }
        }

        $ignored = array_values(array_diff(array_map('strval', array_keys($fields)), array_keys($recognized)));
        return [
            'direct' => $direct,
            'address' => $address,
            'recognized' => $recognized,
            'ignored' => $ignored,
        ];
    }

    /**
     * Merge partial address overrides onto an existing address row.
     */
    public static function mergeAddressRow(array $addressColumns, array $existing, array $overrides): array
    {
        $merged = [];
        foreach ($addressColumns as $col) {
            $merged[$col] = array_key_exists($col, $overrides)
                ? (string)$overrides[$col]
                : (string)($existing[$col] ?? '');
        }
        return $merged;
    }

    /**
     * Decide whether prefixed address updates can mutate the existing row in place,
     * must copy-on-write to a new row, or are invalid.
     *
     * @param array<string,mixed>|null $existingRow Address row including `type`, or null when not found.
     * @return array{mode: string, address_id: int|null} mode is one of update|copy_on_write|create
     */
    public static function planAddressSave(
        string $prefix,
        bool $explicitId,
        int $requestedId,
        int $currentId,
        int $otherId,
        ?array $existingRow,
        bool $sharedWithOtherApplication
    ): array {
        if ($existingRow === null) {
            if ($explicitId) {
                throw new RuntimeException('Address not found for ' . $prefix . '_address_id=' . $requestedId . '.');
            }
            return ['mode' => 'create', 'address_id' => null];
        }

        $rowType = (string)($existingRow['type'] ?? '');
        if ($explicitId) {
            if ($rowType !== $prefix) {
                throw new RuntimeException($prefix . '_address_id refers to an address row of type "' . $rowType . '", expected "' . $prefix . '".');
            }
            if ($requestedId === $otherId) {
                throw new RuntimeException('present_address_id and permanent_address_id must reference different address rows.');
            }
            if ($requestedId !== $currentId) {
                if ($sharedWithOtherApplication) {
                    throw new RuntimeException($prefix . '_address_id is already linked to another application.');
                }
                return ['mode' => 'update', 'address_id' => $requestedId];
            }
            if ($sharedWithOtherApplication || $requestedId === $otherId || $rowType !== $prefix) {
                return ['mode' => 'copy_on_write', 'address_id' => null];
            }
            return ['mode' => 'update', 'address_id' => $requestedId];
        }

        if ($rowType !== $prefix || $sharedWithOtherApplication || $requestedId === $otherId) {
            return ['mode' => 'copy_on_write', 'address_id' => null];
        }
        return ['mode' => 'update', 'address_id' => $requestedId];
    }

    /**
     * Build the parameterized applications UPDATE statement. With only address-field
     * changes (empty direct updates) this touches edit_date for auditability.
     *
     * @return array{sql: string, types: string, vals: array<int,mixed>}
     */
    public static function buildApplicationUpdate(array $directUpdates, string $applicationId): array
    {
        $intColumns = ['present_address_id', 'permanent_address_id', 'union_id'];
        $set = [];
        $types = '';
        $vals = [];
        foreach ($directUpdates as $k => $v) {
            $set[] = "$k = ?";
            $types .= in_array($k, $intColumns, true) ? 'i' : 's';
            $vals[] = $v;
        }

        if (empty($set)) {
            return [
                'sql' => 'UPDATE applications SET edit_date = NOW() WHERE application_id = ? LIMIT 1',
                'types' => 's',
                'vals' => [$applicationId],
            ];
        }

        return [
            'sql' => 'UPDATE applications SET ' . implode(', ', $set) . ', edit_date = NOW() WHERE application_id = ? LIMIT 1',
            'types' => $types . 's',
            'vals' => array_merge($vals, [$applicationId]),
        ];
    }

    private static function positiveInt(mixed $raw, string $field): int
    {
        if (is_int($raw) && $raw > 0) {
            return $raw;
        }
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if (preg_match('/^[1-9][0-9]*$/', $trimmed) === 1) {
                $value = (int)$trimmed;
                if ($value > 0) {
                    return $value;
                }
            }
        }
        throw new InvalidArgumentException("$field must be a positive integer.");
    }
}
