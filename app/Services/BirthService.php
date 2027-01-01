<?php
/**
 * modules/Services/BirthService.php
 * 
 * Service layer for birth and death registration business logic.
 * Handles data preparation, validation, PDF generation, and BDRIS integration.
 * Database CRUD is delegated to BirthApplicationModel.
 */

require_once __DIR__ . '/../Helpers/qrCode.php';
require_once __DIR__ . '/../Helpers/pdfGenarate.php';
require_once __DIR__ . '/../Helpers/bdris_helper.php';

class BirthService
{
    private mysqli $mysqli;
    private BirthApplicationModel $birthModel;

    public function __construct(mysqli $mysqli)
    {
        $this->mysqli = $mysqli;
        $this->birthModel = new BirthApplicationModel($mysqli);
    }

    public function getModel(): BirthApplicationModel
    {
        return $this->birthModel;
    }

    // ================================================================
    // BIRTH SAVE
    // ================================================================

    /**
     * Save a birth record (create or update)
     * Handles field mapping, date conversion, date-to-words, validation
     */
    public function saveBirth(array $postData): array
    {
        $id = (int)($postData['id'] ?? 0);
        $data = [];
        $fields = [
            'registration_number', 'date_of_registration', 'date_of_issuance',
            'name_bn', 'name_en', 'sex', 'birth_date',
            'father_name_bn', 'father_name_en', 'father_nationality_bn', 'father_nationality_en',
            'mother_name_bn', 'mother_name_en', 'mother_nationality_bn', 'mother_nationality_en',
            'district_office_bn', 'district_office_en', 'upazila_office_bn', 'upazila_office_en',
            'union_office_bn', 'union_office_en',
            'office_name_bn', 'office_name_en', 'country_en', 'country_bn',
            'district_bn', 'district_en', 'permanent_address_bn', 'permanent_address_en',
            'verify_key', 'verify_link'
        ];

        foreach ($fields as $f) {
            $data[$f] = sanitize_input($postData[$f] ?? '');
        }

        // Office fields submitted explicitly by the form/MCP are authoritative.
        // The office_name_en parser is a best-effort fallback for omitted fields.
        $data = self::applyOfficeNameFallback($data);

        if (empty($data['name_bn']) || empty($data['birth_date'])) {
            throw new \Exception('নাম ও জন্মতারিখ প্রদান বাধ্যতামূলক।');
        }

        // Normalize date fields to MySQL DATE format (accepts DD-MM-YYYY, YYYY-MM-DD, etc.)
        $data['birth_date']           = normalizeDateToMysql($data['birth_date']);
        $data['date_of_registration'] = normalizeDateToMysql($data['date_of_registration']);
        $data['date_of_issuance']     = normalizeDateToMysql($data['date_of_issuance']);

        // ── Fallback logic for MCP create/update ──────────────────────────
        // If Date of Issuance is empty, use Date of Registration for both.
        // If Date of Registration is empty, use Date of Issuance for both.
        if (empty($data['date_of_issuance']) && !empty($data['date_of_registration'])) {
            $data['date_of_issuance'] = $data['date_of_registration'];
        }
        if (empty($data['date_of_registration']) && !empty($data['date_of_issuance'])) {
            $data['date_of_registration'] = $data['date_of_issuance'];
        }

        // Generate date words
        $dateWords = dateToWords($data['birth_date']);
        $data['birth_date_words_bn'] = $dateWords['bn'] ?? '';
        $data['birth_date_words_en'] = $dateWords['en'] ?? '';

        if ($id > 0) {
            $updated = $this->birthModel->update($id, $data);
            if (!$updated) {
                throw new \Exception('আপডেট ব্যর্থ হয়েছে!');
            }
            return [
                'status' => 'success',
                'id' => $id,
                'alert' => ['type' => 'success', 'message' => '✅ তথ্য সফলভাবে আপডেট হয়েছে।'],
                'pdf_url' => '/birth/pdf/' . $id
            ];
        } else {
            $newId = $this->birthModel->create($data);
            if (!$newId) {
                throw new \Exception('ডাটাবেজে তথ্য সংরক্ষণ ব্যর্থ হয়েছে!');
            }
            return [
                'status' => 'success',
                'id' => $newId,
                'alert' => ['type' => 'success', 'message' => '✅ নতুন তথ্য সফলভাবে সংরক্ষিত হয়েছে।'],
                'pdf_url' => '/birth/pdf/' . $newId
            ];
        }
    }

    /**
     * Best-effort derivation of registrar office fields from office_name_en.
     *
     * The edit form and MCP clients submit district/upazila/union office fields
     * explicitly via cascading dropdowns. Those explicit values are authoritative
     * and must never be overwritten by name parsing. Parsing only fills fields
     * the caller left empty (e.g. an MCP payload containing just office_name_en).
     *
     * Expected office_name format: "ZONE 7, DHAKA SOUTH CITY CORPORATION".
     *
     * @param array<string,mixed> $data Whitelisted birth payload.
     * @return array<string,mixed>
     */
    public static function applyOfficeNameFallback(array $data): array
    {
        $officeName = trim((string)($data['office_name_en'] ?? ''));
        if ($officeName === '') {
            return $data;
        }

        $parts = explode(',', $officeName, 2);
        $zonePart = trim($parts[0] ?? '');
        $namePart = trim($parts[1] ?? '');

        // Extract Union/Zone from the first part (e.g. "ZONE 7").
        $parsedUnion = '';
        if (preg_match('/^[A-Z]+\s*(\d+)/i', $zonePart, $m)) {
            $parsedUnion = $m[1];
        }

        // District = first word of the name part (e.g. "DHAKA");
        // Upazila = remaining words.
        $parsedDistrict = '';
        $parsedUpazila = '';
        if ($namePart !== '') {
            $nameWords = explode(' ', $namePart);
            $parsedDistrict = $nameWords[0] ?? '';
            if (strlen($namePart) > strlen($parsedDistrict)) {
                $parsedUpazila = implode(' ', array_slice($nameWords, 1));
            }
        }

        if (trim((string)($data['union_office_en'] ?? '')) === '' && $parsedUnion !== '') {
            $data['union_office_en'] = $parsedUnion;
        }
        if (trim((string)($data['district_office_en'] ?? '')) === '' && $parsedDistrict !== '') {
            $data['district_office_en'] = $parsedDistrict;
        }
        if (trim((string)($data['upazila_office_en'] ?? '')) === '' && $parsedUpazila !== '') {
            $data['upazila_office_en'] = $parsedUpazila;
        }

        return $data;
    }

    // ================================================================
    // DEATH SAVE
    // ================================================================

    /**
     * Save a death record (create or update)
     * Handles field mapping, date conversion, validation
     */
    public function saveDeath(array $postData): array
    {
        $id = (int)($postData['id'] ?? 0);
        $data = [];

        $fields = [
            'registration_number', 'date_of_registration', 'date_of_issuance',
            'name_bn', 'name_en', 'sex', 'death_date',
            'father_name_bn', 'father_name_en',
            'mother_name_bn', 'mother_name_en',
            'district_office_bn', 'district_office_en',
            'upazila_office_bn', 'upazila_office_en',
            'union_office_bn', 'union_office_en',
            'office_name_bn', 'office_name_en',
            'district_bn', 'district_en',
            'verify_key', 'verify_link'
        ];

        foreach ($fields as $f) {
            $data[$f] = sanitize_input($postData[$f] ?? '');
        }

        if (empty($data['name_bn']) || empty($data['death_date'])) {
            throw new \Exception('নাম ও মৃত্যুর তারিখ বাধ্যতামূলক।');
        }

        // Normalize date fields to MySQL DATE format (accepts DD-MM-YYYY, YYYY-MM-DD, etc.)
        $data['death_date']            = normalizeDateToMysql($data['death_date']);
        $data['date_of_registration']  = normalizeDateToMysql($data['date_of_registration']);
        $data['date_of_issuance']      = normalizeDateToMysql($data['date_of_issuance']);

        if ($id > 0) {
            $updated = $this->birthModel->update($id, $data);
            if (!$updated) {
                throw new \Exception('আপডেট ব্যর্থ হয়েছে!');
            }
            return [
                'alert' => ['type' => 'success', 'message' => '✅ তথ্য আপডেট হয়েছে'],
                'pdf_url' => '/death/pdf/' . $id
            ];
        } else {
            $newId = $this->birthModel->create($data);
            if (!$newId) {
                throw new \Exception('সংরক্ষণ ব্যর্থ হয়েছে!');
            }
            return [
                'alert' => ['type' => 'success', 'message' => '✅ নতুন মৃত্যু নিবন্ধন সংরক্ষিত'],
                'pdf_url' => '/death/pdf/' . $newId
            ];
        }
    }

    // ================================================================
    // DATA FORMATTING
    // ================================================================

    /**
     * Format birth records for JSON API response
     */
    public function formatBirthList(string $search = '', int $limit = 0, int $offset = 0): array
    {
        // Preserve the existing frontend behavior: no arguments means the full list.
        $records = ($search === '' && $limit <= 0 && $offset <= 0)
            ? $this->birthModel->getAll()
            : $this->birthModel->searchBirths($search, $limit > 0 ? $limit : 50, $offset);
        return array_map(function($b) {
            return [
                'id'                   => $b['id'],
                'registration_number'  => $b['registration_number'],
                'name_bn'              => $b['name_bn'],
                'father_name_bn'       => $b['father_name_bn'],
                'mother_name_bn'       => $b['mother_name_bn'],
                'birth_date'           => $b['birth_date'],
                'office_name_en'       => $b['office_name_en'],
                'office_name_bn'       => $b['office_name_bn'],
                'district_bn'          => $b['district_bn'],
                'country_bn'           => $b['country_bn'],
                'permanent_address_bn' => $b['permanent_address_bn'],
            ];
        }, $records);
    }

    /**
     * Return a single birth record without internal verification secrets.
     */
    public function getBirthDetails(int $id): ?array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('A valid birth record ID is required.');
        }
        $record = $this->birthModel->getById($id);
        if (!$record) {
            return null;
        }
        unset($record['verify_key'], $record['verify_link']);
        return $record;
    }

    /**
     * Format death records for JSON API response
     */
    public function formatDeathList(): array
    {
        $records = $this->birthModel->getAll();
        return array_map(function($d) {
            return [
                'id'                     => $d['id'],
                'registration_number'    => $d['registration_number'],
                'name_bn'                => $d['name_bn'],
                'death_date'             => $d['death_date'],
                'father_name_bn'         => $d['father_name_bn'],
                'mother_name_bn'         => $d['mother_name_bn'],
                'office_name_bn'         => $d['office_name_bn'],
                'district_bn'            => $d['district_bn'],
            ];
        }, $records);
    }

    // ================================================================
    // BIRTH DELETE
    // ================================================================

    /**
     * Delete a birth/death record
     */
    public function deleteBirth(int $id): array
    {
        if ($id <= 0) {
            throw new \Exception('অবৈধ আইডি প্রদান করা হয়েছে।');
        }

        $deleted = $this->birthModel->delete($id);
        if (!$deleted) {
            throw new \Exception('রেকর্ড মুছে ফেলা ব্যর্থ হয়েছে।');
        }

        return ['alert' => ['type' => 'success', 'message' => '✅ রেকর্ড সফলভাবে মুছে ফেলা হয়েছে।']];
    }

    // ================================================================
    // PDF GENERATION
    // ================================================================

    /**
     * Generate birth certificate PDF
     */
    public function generateBirthPdf(int $id, string $mode = 'I'): void
    {
        $app = $this->birthModel->getById($id);
        if (!$app) {
            echo "Record not found.";
            return;
        }

        $tmpDir = __DIR__ . '/../../storage/tmp/';
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0777, true);
        }

        $qrPath = $tmpDir . "qr-{$id}.png";
        $barcodePath = $tmpDir . "barcode-{$id}.png";

        $verifyLink = $app['verify_link'] ?? "https://lgdhaka.co/verify/birth/{$app['id']}";
        generate_qr($verifyLink, $qrPath);

        $registrationNumber = $app['registration_number'] ?? 'UNKNOWN';
        generate_barcode($registrationNumber, $barcodePath);

        // This is called from the controller which has $twig
        // So we use a global reference pattern
        global $twig;
        $html = $twig->render('pdf/birth/birth_certificate.twig', [
            'data' => $app,
            'qr' => $qrPath,
            'barcode' => $barcodePath,
            'title' => 'জন্ম নিবন্ধন সনদ',
            'header_title' => 'জন্ম নিবন্ধন সনদ'
        ]);

        birthPdf($html, $app['registration_number'], '', __DIR__ . '/../../public/assets/birth-bg.png', false, $mode);
    }

    /**
     * Generate death certificate PDF
     */
    public function generateDeathPdf(int $id): void
    {
        $app = $this->birthModel->getById($id);
        if (!$app) {
            echo "Record not found.";
            return;
        }

        $tmpDir = __DIR__ . '/../../storage/tmp/';
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0777, true);
        }

        $qrPath = $tmpDir . "death-qr-{$id}.png";
        $barcodePath = $tmpDir . "death-barcode-{$id}.png";

        $verifyLink = $app['verify_link'] ?? "https://lgdhaka.co/verify/death/{$id}";
        generate_qr($verifyLink, $qrPath);
        generate_barcode($app['registration_number'], $barcodePath);

        global $twig;
        $html = $twig->render('pdf/death/death_certificate.twig', [
            'data' => $app,
            'qr' => $qrPath,
            'barcode' => $barcodePath,
            'title' => 'মৃত্যু নিবন্ধন সনদ',
            'header_title' => 'মৃত্যু নিবন্ধন সনদ'
        ]);

        birthPdf($html, $app['registration_number']);
    }
}
