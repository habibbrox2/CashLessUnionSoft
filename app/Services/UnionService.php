<?php
/**
 * modules/Services/UnionService.php
 * 
 * Service layer for union CRUD operations.
 * All database logic is encapsulated here - controllers only call these methods.
 */

class UnionService
{
    private mysqli $mysqli;

    public function __construct(mysqli $mysqli)
    {
        $this->mysqli = $mysqli;
    }

    /**
     * Create a new union
     */
    public function create(array $data): array
    {
        $stmt = $this->mysqli->prepare("
            INSERT INTO unions (
                union_code, division_id, district_id, upazila_id,
                union_name_en, union_name_bn,
                upazila_name_en, upazila_name_bn,
                district_name_en, district_name_bn,
                division_name_en, division_name_bn,
                ward_count, established_year,
                email, phone, website, postcode,
                address_bn, address_en,
                logo_url, stamp_logo_url, latitude, longitude,
                is_active, remarks
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");


        if (!$stmt) {
            throw new RuntimeException("Prepare failed: " . $this->mysqli->error);
        }

        $unionCode      = sanitize_input($data['union_code']);
        $divisionId     = (int) ($data['division_id'] ?? 0);
        $districtId     = (int) ($data['district_id'] ?? 0);
        $upazilaId      = (int) ($data['upazila_id'] ?? 0);
        $unionNameEn    = sanitize_input($data['union_name_en']);
        $unionNameBn    = sanitize_input($data['union_name_bn']);
        $upazilaNameEn  = sanitize_input($data['upazila_name_en']);
        $upazilaNameBn  = sanitize_input($data['upazila_name_bn']);
        $districtNameEn = sanitize_input($data['district_name_en']);
        $districtNameBn = sanitize_input($data['district_name_bn']);
        $divisionNameEn = sanitize_input($data['division_name_en']);
        $divisionNameBn = sanitize_input($data['division_name_bn']);
        $wardCount      = (int) ($data['ward_count'] ?? 9);
        $establishedYear = sanitize_input($data['established_year'] ?? '');
        $email          = sanitize_input($data['email'] ?? '');
        $phone          = sanitize_input($data['phone'] ?? '');
        $website        = sanitize_input($data['website'] ?? '');
        $postcode       = sanitize_input($data['postcode'] ?? '');
        $addressBn      = sanitize_input($data['address_bn'] ?? '');
        $addressEn      = sanitize_input($data['address_en'] ?? '');
        $logoUrl        = sanitize_input($data['logo_url'] ?? '');
        $stampLogoUrl   = sanitize_input($data['stamp_logo_url'] ?? '');
        $latitude       = isset($data['latitude']) && $data['latitude'] !== ''
            ? (float) $data['latitude']
            : null;
        $longitude      = isset($data['longitude']) && $data['longitude'] !== ''
            ? (float) $data['longitude']
            : null;
        $isActive       = isset($data['is_active']) ? ((int)$data['is_active'] ? 1 : 0) : 1;
        $remarks        = sanitize_input($data['remarks'] ?? '');

        $stmt->bind_param(
            "siiissssssssisssssssssddis",
            $unionCode,
            $divisionId,
            $districtId,
            $upazilaId,
            $unionNameEn,
            $unionNameBn,
            $upazilaNameEn,
            $upazilaNameBn,
            $districtNameEn,
            $districtNameBn,
            $divisionNameEn,
            $divisionNameBn,
            $wardCount,
            $establishedYear,
            $email,
            $phone,
            $website,
            $postcode,
            $addressBn,
            $addressEn,
            $logoUrl,
            $stampLogoUrl,
            $latitude,
            $longitude,
            $isActive,
            $remarks
        );

        $success = $stmt->execute();
        $insertId = $success ? (int)$stmt->insert_id : 0;
        $stmt->close();

        return [
            'success' => $success,
            'insert_id' => $insertId,
            'message' => $success ? 'Union created successfully' : 'Failed to create union'
        ];
    }

    /**
     * Update an existing union
     */
    public function update(int $id, array $data): array
    {
        $stmt = $this->mysqli->prepare("
            UPDATE unions SET
                union_code=?, division_id=?, district_id=?, upazila_id=?,
                union_name_en=?, union_name_bn=?,
                upazila_name_en=?, upazila_name_bn=?,
                district_name_en=?, district_name_bn=?,
                division_name_en=?, division_name_bn=?,
                ward_count=?, established_year=?,
                email=?, phone=?, website=?, postcode=?,
                address_bn=?, address_en=?,
                logo_url=?, stamp_logo_url=?, latitude=?, longitude=?,
                is_active=?, remarks=?
            WHERE union_id=?
        ");

        if (!$stmt) {
            throw new RuntimeException("Prepare failed: " . $this->mysqli->error);
        }

        $unionCode      = sanitize_input($data['union_code'] ?? '');
        $divisionId     = (int) ($data['division_id'] ?? 0);
        $districtId     = (int) ($data['district_id'] ?? 0);
        $upazilaId      = (int) ($data['upazila_id'] ?? 0);
        $unionNameEn    = sanitize_input($data['union_name_en'] ?? '');
        $unionNameBn    = sanitize_input($data['union_name_bn'] ?? '');
        $upazilaNameEn  = sanitize_input($data['upazila_name_en'] ?? '');
        $upazilaNameBn  = sanitize_input($data['upazila_name_bn'] ?? '');
        $districtNameEn = sanitize_input($data['district_name_en'] ?? '');
        $districtNameBn = sanitize_input($data['district_name_bn'] ?? '');
        $divisionNameEn = sanitize_input($data['division_name_en'] ?? '');
        $divisionNameBn = sanitize_input($data['division_name_bn'] ?? '');
        $wardCount      = (int) ($data['ward_count'] ?? 9);
        $establishedYear = sanitize_input($data['established_year'] ?? '');
        $email          = sanitize_input($data['email'] ?? '');
        $phone          = sanitize_input($data['phone'] ?? '');
        $website        = sanitize_input($data['website'] ?? '');
        $postcode       = sanitize_input($data['postcode'] ?? '');
        $addressBn      = sanitize_input($data['address_bn'] ?? '');
        $addressEn      = sanitize_input($data['address_en'] ?? '');
        $logoUrl        = sanitize_input($data['logo_url'] ?? '');
        $stampLogoUrl   = sanitize_input($data['stamp_logo_url'] ?? '');
        $latitude       = isset($data['latitude']) && $data['latitude'] !== ''
            ? (float) $data['latitude']
            : null;
        $longitude      = isset($data['longitude']) && $data['longitude'] !== ''
            ? (float) $data['longitude']
            : null;
        $isActive       = isset($data['is_active']) ? ((int)$data['is_active'] ? 1 : 0) : 1;
        $remarks        = sanitize_input($data['remarks'] ?? '');
        $unionId        = (int) $id;

        $stmt->bind_param(
            "siiissssssssisssssssssddisi",
            $unionCode,
            $divisionId,
            $districtId,
            $upazilaId,
            $unionNameEn,
            $unionNameBn,
            $upazilaNameEn,
            $upazilaNameBn,
            $districtNameEn,
            $districtNameBn,
            $divisionNameEn,
            $divisionNameBn,
            $wardCount,
            $establishedYear,
            $email,
            $phone,
            $website,
            $postcode,
            $addressBn,
            $addressEn,
            $logoUrl,
            $stampLogoUrl,
            $latitude,
            $longitude,
            $isActive,
            $remarks,
            $unionId
        );

        $success = $stmt->execute();
        $stmt->close();

        return [
            'success' => $success,
            'message' => $success ? 'Union updated successfully' : 'Update failed'
        ];
    }

    /**
     * Delete a union by ID
     */
    public function delete(int $id): array
    {
        try {
            $stmt = $this->mysqli->prepare("DELETE FROM unions WHERE union_id=?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();

            return [
                'success' => true,
                'message' => 'ইউনিয়ন মুছে ফেলা হয়েছে'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Validate union data before create/update
     */
    public function validate(array $data): array
    {
        $errors = [];
        if (empty($data['union_name_en'])) $errors[] = 'Union name (EN) required';
        if (empty($data['union_code']))    $errors[] = 'Union code required';
        if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email address';
        }
        if (isset($data['latitude']) && $data['latitude'] !== '') {
            if (!is_numeric($data['latitude']) || (float)$data['latitude'] < -90 || (float)$data['latitude'] > 90) {
                $errors[] = 'Latitude must be between -90 and 90';
            }
        }
        if (isset($data['longitude']) && $data['longitude'] !== '') {
            if (!is_numeric($data['longitude']) || (float)$data['longitude'] < -180 || (float)$data['longitude'] > 180) {
                $errors[] = 'Longitude must be between -180 and 180';
            }
        }
        return $errors;
    }

    /**
     * Get validated 7-digit union code
     */
    public function getUnionCode(string $unionCode): string
    {
        if (empty($unionCode)) {
            return '';
        }
        if (!ctype_digit($unionCode)) {
            throw new InvalidArgumentException("Union code must be numeric.");
        }
        return str_pad(substr($unionCode, 0, 7), 7, '0', STR_PAD_RIGHT);
    }

    /**
     * Fetch union row by union_code
     */
    public function getUnionByCode(string $unionCode): ?array
    {
        $stmt = $this->mysqli->prepare("SELECT * FROM unions WHERE union_code = ? LIMIT 1");
        if (!$stmt) {
            throw new RuntimeException("Prepare failed: " . $this->mysqli->error);
        }
        $stmt->bind_param("s", $unionCode);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}
