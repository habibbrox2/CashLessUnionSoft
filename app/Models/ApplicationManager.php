<?php
class ApplicationManager
{
    private $conn;

    public function __construct(mysqli $mysqli)
    {
        $this->conn = $mysqli;
    }

    private static function getTypeUrlExpressionSQL(): string
    {
        return "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(tt.name_bl, ' ', '-'), '/', '-'), '_', '-'), '.', ''))";
    }

    protected static function getCertificateTypeFields(): string
    {
        $typeUrlExpr = self::getTypeUrlExpressionSQL();

        return "
            tt.name_bn AS certificate_type_bn,
            tt.name_en AS certificate_type_en,
            tt.name_bl AS certificate_type_bl,
            CASE
                WHEN tt.is_certificate_type = 1 THEN $typeUrlExpr  
                ELSE NULL 
            END AS type_url
        ";
    }

    /**
     * Returns SELECT fields for applications with address and translation info.
     *
     * @return string
     */
    protected static function getSelectFields()
    {
        return "
                a.*,

                -- Present Address
                pa.village_en AS present_village_en, pa.village_bn AS present_village_bn, 
                pa.district_en AS present_district_en, pa.district_bn AS present_district_bn, 
                pa.upazila_en AS present_upazila_en, pa.upazila_bn AS present_upazila_bn, 
                pa.union_en AS present_union_en, pa.union_bn AS present_union_bn, 
                pa.ward_no AS present_ward_no, pa.holding_no AS present_holding_no,
                pa.postoffice_en AS present_postoffice_en, pa.postoffice_bn AS present_postoffice_bn,
                pa.rbs_en AS present_rbs_en, pa.rbs_bn AS present_rbs_bn,

                -- Permanent Address
                per.village_en AS permanent_village_en, per.village_bn AS permanent_village_bn, 
                per.district_en AS permanent_district_en, per.district_bn AS permanent_district_bn, 
                per.upazila_en AS permanent_upazila_en, per.upazila_bn AS permanent_upazila_bn, 
                per.union_en AS permanent_union_en, per.union_bn AS permanent_union_bn, 
                per.ward_no AS permanent_ward_no, per.holding_no AS permanent_holding_no,
                per.postoffice_en AS permanent_postoffice_en, per.postoffice_bn AS permanent_postoffice_bn,
                per.rbs_en AS permanent_rbs_en, per.rbs_bn AS permanent_rbs_bn,

                -- Business Meta
                bm.business_name_bn AS business_name_bn,
                bm.business_name_en AS business_name_en,
                bm.business_address_id AS business_address_id,

                -- Business Address
                ba.village_en AS business_village_en, ba.village_bn AS business_village_bn, 
                ba.district_en AS business_district_en, ba.district_bn AS business_district_bn, 
                ba.upazila_en AS business_upazila_en, ba.upazila_bn AS business_upazila_bn, 
                ba.union_en AS business_union_en, ba.union_bn AS business_union_bn, 
                ba.ward_no AS business_ward_no, ba.holding_no AS business_holding_no,
                ba.postoffice_en AS business_postoffice_en, ba.postoffice_bn AS business_postoffice_bn,
                ba.rbs_en AS business_rbs_en, ba.rbs_bn AS business_rbs_bn,

                -- Full Union Name (from unions table)
                un.union_name_bn AS union_name_bn,
                un.union_name_en AS union_name_en,

                -- Documents
                a.documents AS existing_documents,
                a.extra_data AS extra_data,

                -- Certificate Info
                " . static::getCertificateTypeFields() . "
            ";
    }

    /**
     * Returns reusable JOIN clauses for address and translation info.
     *
     * @return string
     */
    protected static function getJoinStatements()
    {
        return "
                LEFT JOIN address pa ON a.present_address_id = pa.id AND pa.type = 'present'
                LEFT JOIN address per ON a.permanent_address_id = per.id AND per.type = 'permanent'
                LEFT JOIN term_translations tt  
                ON (a.certificate_type = tt.slug OR a.certificate_type IS NULL OR a.certificate_type = '')  
                AND tt.is_certificate_type = 1
                LEFT JOIN business_meta bm ON a.application_id = bm.application_id
                LEFT JOIN address ba ON bm.business_address_id = ba.id AND ba.type = 'business'
                LEFT JOIN unions un ON a.union_id = un.union_id
            ";
    }

    private static function normalizeTimeValue($time, string $default = '12:00:00'): string
    {
        $time = is_string($time) ? trim($time) : '';
        if ($time === '') {
            return $default;
        }

        $formats = ['H:i:s', 'H:i'];
        foreach ($formats as $format) {
            $dt = DateTime::createFromFormat($format, $time);
            if ($dt instanceof DateTime) {
                return $dt->format('H:i:s');
            }
        }

        return $default;
    }

    private function applicationApprovalsHasIssueTimeColumn(): bool
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $stmt = $this->conn->prepare("SHOW COLUMNS FROM application_approvals LIKE 'issue_time'");
        if (!$stmt) {
            return $cached = false;
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $cached = $result && $result->num_rows > 0;
        $stmt->close();

        return $cached;
    }

    /**
     * Get a distinct list of certificate types used in applications,
     * with translations and a slug for URL.
     *
     * @return array
     */
    public function CertificateTypeLists($union_id = null)
    {
        $types = [];

        $whereClause = "WHERE tt.is_certificate_type = 1";

        if ($union_id !== null) {
            $unionFilter = " AND a.union_id = " . (int)$union_id;
        } else {
            $unionFilter = "";
        }

        $sql = "SELECT 
                        tt.slug AS certificate_type,
                        " . static::getCertificateTypeFields() . ",
                        (
                            SELECT COUNT(*) 
                            FROM applications a2 
                            WHERE a2.certificate_type = tt.slug
                            $unionFilter
                        ) AS total_applications
                    FROM term_translations tt
                    LEFT JOIN applications a ON a.certificate_type = tt.slug $unionFilter
                    $whereClause
                    GROUP BY tt.slug
                    ORDER BY tt.name_bn ASC";

        try {
            if ($result = $this->conn->query($sql)) {
                while ($row = $result->fetch_assoc()) {
                    $types[] = $row;
                }
                $result->free();
            }
        } catch (mysqli_sql_exception $e) {
            if (!$this->isTmpdirError($e)) {
                throw $e;
            }

            $counts = [];
            $countSql = "SELECT certificate_type AS ct FROM applications a WHERE 1=1";
            $countParams = [];
            $countTypes = '';
            if ($union_id !== null) {
                $countSql .= " AND a.union_id = ?";
                $countParams[] = (int)$union_id;
                $countTypes = 'i';
            }
            $countStmt = $this->conn->prepare($countSql);
            if ($countStmt) {
                if ($countParams) {
                    $countStmt->bind_param($countTypes, ...$countParams);
                }
                $countStmt->execute();
                $countStmt->bind_result($ct);
                while ($countStmt->fetch()) {
                    $key = (string)$ct;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
                $countStmt->close();
            }

            $termStmt = $this->conn->prepare("SELECT slug, name_bn, name_en, name_bl FROM term_translations WHERE is_certificate_type = 1");
            if ($termStmt) {
                $termStmt->execute();
                foreach ($termStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $term) {
                    $slug = (string)$term['slug'];
                    $types[] = [
                        'certificate_type'     => $slug,
                        'certificate_type_bn'  => $term['name_bn'],
                        'certificate_type_en'  => $term['name_en'],
                        'certificate_type_bl'  => $term['name_bl'],
                        'type_url'             => strtolower(str_replace(
                            [' ', '/', '_', '.'],
                            ['-', '-', '-', ''],
                            (string)$term['name_bl']
                        )),
                        'total_applications'   => $counts[$slug] ?? 0,
                    ];
                }
                $termStmt->close();
            }
            usort($types, static fn($a, $b) => strcmp((string)($a['certificate_type_bn'] ?? ''), (string)($b['certificate_type_bn'] ?? '')));
        }

        return $types;
    }
        
    // ======================
    // APPLICATIONS CRUD
    // ======================

    /**
     * Fetch all applications with pagination and search
     */

    public function fetchAllApplications($union_id, $page = 1, $search = '', $records_per_page = 10, $sort_by = 'apply_date', $sort_order = 'DESC', $certificate_type = null, $status = null)
    {
        $offset = ($page - 1) * $records_per_page;
        $search_pattern = "%$search%";
        $allowed_sort = [
            'application_id',
            'name_bn',
            'name_en',
            'father_name_bn',
            'father_name_en',
            'mother_name_bn',
            'mother_name_en',
            'spouse_name_bn',
            'spouse_name_en',
            'applicant_name',
            'nid',
            'birth_id',
            'passport_no',
            'sonod_number',
            'apply_date',
            'status'
        ];
        $sort_by = in_array($sort_by, $allowed_sort) ? $sort_by : 'application_id';
        $sort_order = strtoupper($sort_order) === 'ASC' ? 'ASC' : 'DESC';
        $where = [];
        $params = [];
        $types = '';
        // If search is numeric, match any of the key numbers with LIKE (partial match)
        if (is_numeric($search) && $search !== '') {
            $search_where = "(a.application_id LIKE ? OR a.nid LIKE ? OR a.birth_id LIKE ? OR a.passport_no LIKE ? OR a.sonod_number LIKE ?)";
            for ($i = 0; $i < 5; $i++) {
                $params[] = $search_pattern;
                $types .= 's';
            }
        } else {
            $search_where = "(a.name_bn LIKE ? OR a.name_en LIKE ? OR a.father_name_bn LIKE ? OR a.father_name_en LIKE ? OR a.mother_name_bn LIKE ? OR a.mother_name_en LIKE ? OR a.spouse_name_bn LIKE ? OR a.spouse_name_en LIKE ? OR a.applicant_name LIKE ? OR a.nid LIKE ? OR a.birth_id LIKE ? OR a.passport_no LIKE ? OR a.sonod_number LIKE ?)";
            for ($i = 0; $i < 13; $i++) {
                $params[] = $search_pattern;
                $types .= 's';
            }
        }
        // Trade license list: also match business/entity name & type
        // (business_meta bm is already LEFT JOINed; business_type bt is joined below)
        // NOTE: wrap the whole expression in parentheses. Without the outer
        // group, the appended trade ORs fall outside the search group and,
        // because AND binds tighter than OR, they let rows bypass the
        // certificate-type / status filters (e.g. an empty search then matches
        // every application, not just this certificate type).
        if ($certificate_type === 'trade') {
            $search_where .= " OR bm.business_name_bn LIKE ? OR bm.business_name_en LIKE ? OR bt.business_name_bn LIKE ? OR bt.business_name_en LIKE ?";
            for ($i = 0; $i < 4; $i++) {
                $params[] = $search_pattern;
                $types .= 's';
            }
        }
        $where[] = "($search_where)";
        // Status filter (Pending / Approved / Rejected / On Hold / Active)
        if (!empty($status)) {
            $where[] = "a.status = ?";
            $params[] = $status;
            $types .= 's';
        }
        if ($union_id !== null) {
            $where[] = "a.union_id = ?";
            $params[] = $union_id;
            $types .= 'i';
        }
        $slugExpr = self::getTypeUrlExpressionSQL();

        if ($certificate_type) {
            // একই প্যারামিটার দু’বার bind হবে (slug ও type_url—দুটিতেই পরীক্ষা)
            $where[]  = "(a.certificate_type = ? OR $slugExpr = ?)";
            $params[] = $certificate_type;   // slug পরীক্ষা
            $params[] = $certificate_type;   // url‑slug পরীক্ষা
            $types   .= 'ss';
        }


        $where_sql = implode(' AND ', $where);
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();
        // Trade list search references bt (business_type) for business type name matches
        if ($certificate_type === 'trade') {
            $joins .= " LEFT JOIN business_type bt ON bm.business_type_id = bt.id";
        }

        // Two-phase primary path: narrow ID query WITHOUT SQL ORDER BY (sort in
        // PHP), then hydrate only the requested page. ORDER BY apply_date on an
        // unindexed column forces a filesort temp table that spills to a
        // read-only /tmp on shared hosting (Errcode 30).
        $whereTypes = $types;
        $whereParams = $params;
        try {
            $idStmt = $this->conn->prepare("SELECT a.id AS fid, a.$sort_by AS sort_key FROM applications a $joins WHERE $where_sql");
            if (!$idStmt) {
                return ['status' => 'error', 'message' => 'ডাটাবেস কোয়েরি চালাতে সমস্যা হয়েছে। সার্ভার অ্যাডমিনিস্ট্রেটরকে জানান।'];
            }
            $idStmt->bind_param($whereTypes, ...$whereParams);
            $idStmt->execute();
            $idStmt->bind_result($fid, $sortKey);
            $matched = [];
            while ($idStmt->fetch()) {
                $matched[] = [(int)$fid, $sortKey];
            }
            $idStmt->close();

            $total = count($matched);
            $dir = ($sort_order === 'ASC') ? 1 : -1;
            usort($matched, static function ($a, $b) use ($dir) {
                $ka = $a[1];
                $kb = $b[1];
                $cmp = (is_numeric($ka) && is_numeric($kb))
                    ? ((float)$ka <=> (float)$kb)
                    : strcmp((string)$ka, (string)$kb);
                if ($cmp === 0) {
                    $cmp = $a[0] <=> $b[0];
                }
                return $cmp * $dir;
            });
            $safeOffset = max(0, (int)$offset);
            $perPage = max(0, (int)$records_per_page);
            $pageIds = array_map(
                static fn($m) => (int)$m[0],
                array_slice($matched, $safeOffset, $perPage)
            );

            $data = [];
            if (!empty($pageIds)) {
                $placeholders = implode(',', array_fill(0, count($pageIds), '?'));
                $idTypes = str_repeat('i', count($pageIds));
                $dataStmt = $this->conn->prepare("SELECT a.* FROM applications a WHERE a.id IN ($placeholders)");
                if (!$dataStmt) {
                    return ['status' => 'error', 'message' => 'ডাটাবেস কোয়েরি চালাতে সমস্যা হয়েছে। সার্ভার অ্যাডমিনিস্ট্রেটরকে জানান।'];
                }
                $dataStmt->bind_param($idTypes, ...$pageIds);
                $dataStmt->execute();
                $dataResult = $dataStmt->get_result();
                $rows = $dataResult ? $dataResult->fetch_all(MYSQLI_ASSOC) : [];
                $dataStmt->close();

                $byId = [];
                foreach ($rows as $row) {
                    $byId[(int)$row['id']] = $row;
                }
                $orderedRows = [];
                foreach ($pageIds as $pageId) {
                    if (isset($byId[$pageId])) {
                        $orderedRows[] = $byId[$pageId];
                    }
                }
                $data = $this->hydrateApplicationRows($orderedRows);
            }

            // Total comes from the matched ID set above; no separate COUNT needed.
            $total_pages = $records_per_page > 0 ? (int)ceil($total / $records_per_page) : 0;
            return [
                'status' => 'success',
                'data' => $data,
                'total_pages' => $total_pages,
                'total_records' => $total
            ];
        } catch (mysqli_sql_exception $e) {
            // Fallback for hosts with broken MySQL tmpdir (/tmp read-only): avoid joins/temp-heavy sort.
            // Only logged when the fallback also fails (inner catch) or the error is not tmpdir-related.
            $isTmpdirError = stripos($e->getMessage(), 'tmp') !== false || stripos($e->getMessage(), 'Errcode: 30') !== false;
            if (!$isTmpdirError) {
                error_log('[ApplicationManager::fetchAllApplications] ' . $e->getMessage());
                return [
                    'status' => 'error',
                    'message' => 'ডাটাবেস কোয়েরি চালাতে সমস্যা হয়েছে। সার্ভার অ্যাডমিনিস্ট্রেটরকে জানান।'
                ];
            }

            try {
                $fbWhere = [];
                $fbParams = [];
                $fbTypes = '';

                // Basic search on applications table only (no joined columns).
                if (is_numeric($search) && $search !== '') {
                    $fbSearch = "(a.application_id LIKE ? OR a.nid LIKE ? OR a.birth_id LIKE ? OR a.passport_no LIKE ? OR a.sonod_number LIKE ?)";
                    for ($i = 0; $i < 5; $i++) { $fbParams[] = $search_pattern; $fbTypes .= 's'; }
                } else {
                    $fbSearch = "(a.name_bn LIKE ? OR a.name_en LIKE ? OR a.father_name_bn LIKE ? OR a.father_name_en LIKE ? OR a.mother_name_bn LIKE ? OR a.mother_name_en LIKE ? OR a.spouse_name_bn LIKE ? OR a.spouse_name_en LIKE ? OR a.applicant_name LIKE ? OR a.nid LIKE ? OR a.birth_id LIKE ? OR a.passport_no LIKE ? OR a.sonod_number LIKE ?)";
                    for ($i = 0; $i < 13; $i++) { $fbParams[] = $search_pattern; $fbTypes .= 's'; }
                }
                $fbWhere[] = "($fbSearch)";

                if (!empty($status)) {
                    $fbWhere[] = "a.status = ?";
                    $fbParams[] = $status;
                    $fbTypes .= 's';
                }
                if ($union_id !== null) {
                    $fbWhere[] = "a.union_id = ?";
                    $fbParams[] = $union_id;
                    $fbTypes .= 'i';
                }
                if ($certificate_type) {
                    // Fallback: exact certificate_type match only (no tt slug join).
                    $fbWhere[] = "a.certificate_type = ?";
                    $fbParams[] = $certificate_type;
                    $fbTypes .= 's';
                }

                $fbWhereSql = implode(' AND ', $fbWhere);
                $fbIdSql = "SELECT a.id FROM applications a WHERE $fbWhereSql ORDER BY a.id DESC LIMIT ?, ?";
                $fbIdParams = array_merge($fbParams, [$offset, $records_per_page]);
                $fbIdTypes = $fbTypes . 'ii';

                $stmt = $this->conn->prepare($fbIdSql);
                if (!$stmt) {
                    return ['status' => 'error', 'message' => 'ডাটাবেস কোয়েরি চালাতে সমস্যা হয়েছে। সার্ভার অ্যাডমিনিস্ট্রেটরকে জানান (MySQL tmpdir/ডিস্ক সমস্যা হতে পারে)।'];
                }
                $stmt->bind_param($fbIdTypes, ...$fbIdParams);
                $stmt->execute();
                $result = $stmt->get_result();
                $idRows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
                $stmt->close();

                $ids = array_values(array_filter(array_map(static fn($r) => isset($r['id']) ? (int)$r['id'] : 0, $idRows), static fn($v) => $v > 0));
                // Hydrate without JOINs/ORDER BY: those force on-disk temp tables on hosts with read-only /tmp.
                $data = [];
                if (!empty($ids)) {
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $idTypes = str_repeat('i', count($ids));
                    $dataStmt = $this->conn->prepare("SELECT a.* FROM applications a WHERE a.id IN ($placeholders)");
                    if (!$dataStmt) {
                        return ['status' => 'error', 'message' => 'Prepare failed: ' . $this->conn->error];
                    }
                    $dataStmt->bind_param($idTypes, ...$ids);
                    $dataStmt->execute();
                    $dataResult = $dataStmt->get_result();
                    $rows = $dataResult ? $dataResult->fetch_all(MYSQLI_ASSOC) : [];
                    $dataStmt->close();
                    $data = $this->hydrateApplicationRows($rows);
                }

                $countStmt = $this->conn->prepare("SELECT COUNT(*) AS total FROM applications a WHERE $fbWhereSql");
                if (!$countStmt) {
                    return ['status' => 'error', 'message' => 'Prepare failed: ' . $this->conn->error];
                }
                $countStmt->bind_param($fbTypes, ...$fbParams);
                $countStmt->execute();
                $countResult = $countStmt->get_result();
                $totalRow = $countResult ? $countResult->fetch_assoc() : null;
                $total = (int)($totalRow['total'] ?? 0);
                $countStmt->close();

                $total_pages = $records_per_page > 0 ? (int)ceil($total / $records_per_page) : 0;
                return [
                    'status' => 'success',
                    'data' => $data,
                    'total_pages' => $total_pages,
                    'total_records' => $total
                ];
            } catch (mysqli_sql_exception $e2) {
                error_log('[ApplicationManager::fetchAllApplications fallback] ' . $e2->getMessage());
                return [
                    'status' => 'error',
                    'message' => 'ডাটাবেস কোয়েরি চালাতে সমস্যা হয়েছে। সার্ভার অ্যাডমিনিস্ট্রেটরকে জানান (MySQL tmpdir/ডিস্ক সমস্যা হতে পারে)।'
                ];
            }
        }
    }

    /**
     * Temp-table-free fallback: select IDs from applications only, then hydrate.
     * Used by list/search methods on hosts with a read-only MySQL tmpdir.
     */
    private function fetchBySimpleIds(string $whereSql, array $params, string $types, int $offset, int $limit): array
    {
        $sql = "SELECT a.id FROM applications a WHERE $whereSql ORDER BY a.id DESC LIMIT ?, ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $queryParams = array_merge($params, [$offset, $limit]);
        $stmt->bind_param($types . 'ii', ...$queryParams);
        $stmt->execute();
        $result = $stmt->get_result();
        $idRows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();

        $ids = array_values(array_filter(array_map(
            static fn($r) => isset($r['id']) ? (int)$r['id'] : 0,
            $idRows
        ), static fn($v) => $v > 0));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $dataStmt = $this->conn->prepare("SELECT a.* FROM applications a WHERE a.id IN ($placeholders)");
        if (!$dataStmt) {
            return [];
        }
        $dataStmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $dataStmt->execute();
        $dataResult = $dataStmt->get_result();
        $rows = $dataResult ? $dataResult->fetch_all(MYSQLI_ASSOC) : [];
        $dataStmt->close();

        return $this->hydrateApplicationRows($rows);
    }

    private function isTmpdirError(mysqli_sql_exception $e): bool
    {
        return stripos($e->getMessage(), 'tmp') !== false || stripos($e->getMessage(), 'Errcode: 30') !== false;
    }

    /**
     * Hydrate application rows with the same aliases as getSelectFields(), using
     * simple single-table queries only. Used by the read-only-/tmp fallback path
     * where JOIN + ORDER BY would force MySQL to create an on-disk temp table.
     *
     * @param array $rows Rows from `SELECT a.* FROM applications a WHERE id IN (...)`
     * @return array
     */
    public function hydrateApplicationRows(array $rows): array
    {
        if (empty($rows)) {
            return [];
        }

        $addressIds = [];
        $appIds = [];
        $unionIds = [];
        foreach ($rows as $row) {
            foreach (['present_address_id', 'permanent_address_id', 'business_address_id'] as $key) {
                if (!empty($row[$key])) {
                    $addressIds[(int)$row[$key]] = true;
                }
            }
            if (!empty($row['application_id'])) {
                $appIds[(string)$row['application_id']] = true;
            }
            if (!empty($row['union_id'])) {
                $unionIds[(int)$row['union_id']] = true;
            }
        }

        $addresses = [];
        if (!empty($addressIds)) {
            $ph = implode(',', array_fill(0, count($addressIds), '?'));
            $stmt = $this->conn->prepare("SELECT * FROM address WHERE id IN ($ph)");
            if ($stmt) {
                $stmt->bind_param(str_repeat('i', count($addressIds)), ...array_keys($addressIds));
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = ($res ? $res->fetch_assoc() : null)) {
                    $addresses[(int)$r['id']] = $r;
                }
                $stmt->close();
            }
        }

        $businessMeta = [];
        if (!empty($appIds)) {
            $ph = implode(',', array_fill(0, count($appIds), '?'));
            $stmt = $this->conn->prepare("SELECT * FROM business_meta WHERE application_id IN ($ph)");
            if ($stmt) {
                $stmt->bind_param(str_repeat('s', count($appIds)), ...array_keys($appIds));
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = ($res ? $res->fetch_assoc() : null)) {
                    $businessMeta[(string)$r['application_id']] = $r;
                }
                $stmt->close();
            }
        }

        $unions = [];
        if (!empty($unionIds)) {
            $ph = implode(',', array_fill(0, count($unionIds), '?'));
            $stmt = $this->conn->prepare("SELECT union_id, union_name_bn, union_name_en FROM unions WHERE union_id IN ($ph)");
            if ($stmt) {
                $stmt->bind_param(str_repeat('i', count($unionIds)), ...array_keys($unionIds));
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = ($res ? $res->fetch_assoc() : null)) {
                    $unions[(int)$r['union_id']] = $r;
                }
                $stmt->close();
            }
        }

        $terms = [];
        $stmt = $this->conn->prepare("SELECT slug, name_bn, name_en, name_bl FROM term_translations WHERE is_certificate_type = 1");
        if ($stmt) {
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = ($res ? $res->fetch_assoc() : null)) {
                $terms[(string)$r['slug']] = $r;
            }
            $stmt->close();
        }

        $addressPrefixes = [
            'present_'   => 'present_address_id',
            'permanent_' => 'permanent_address_id',
            'business_'  => null, // resolved from business_meta below
        ];
        $addressFields = [
            'village_en', 'village_bn', 'district_en', 'district_bn',
            'upazila_en', 'upazila_bn', 'union_en', 'union_bn',
            'ward_no', 'holding_no', 'postoffice_en', 'postoffice_bn',
            'rbs_en', 'rbs_bn',
        ];

        $out = [];
        foreach ($rows as $row) {
            $present = $addresses[(int)($row['present_address_id'] ?? 0)] ?? null;
            $permanent = $addresses[(int)($row['permanent_address_id'] ?? 0)] ?? null;
            $meta = $businessMeta[(string)($row['application_id'] ?? '')] ?? null;
            $business = $meta ? ($addresses[(int)($meta['business_address_id'] ?? 0)] ?? null) : null;
            $union = $unions[(int)($row['union_id'] ?? 0)] ?? null;
            $term = $terms[(string)($row['certificate_type'] ?? '')] ?? null;

            foreach ($addressFields as $field) {
                foreach ($addressPrefixes as $prefix => $sourceKey) {
                    $source = $prefix === 'business_' ? $business : ($prefix === 'present_' ? $present : $permanent);
                    $row[$prefix . $field] = $source[$field] ?? null;
                }
            }
            $row['business_name_bn'] = $meta['business_name_bn'] ?? null;
            $row['business_name_en'] = $meta['business_name_en'] ?? null;
            $row['business_address_id'] = $meta['business_address_id'] ?? null;
            $row['union_name_bn'] = $union['union_name_bn'] ?? null;
            $row['union_name_en'] = $union['union_name_en'] ?? null;
            $row['existing_documents'] = $row['documents'] ?? null;
            $row['extra_data'] = $row['extra_data'] ?? null;
            $row['certificate_type_bn'] = $term['name_bn'] ?? null;
            $row['certificate_type_en'] = $term['name_en'] ?? null;
            $row['certificate_type_bl'] = $term['name_bl'] ?? null;
            $row['type_url'] = $term
                ? strtolower(str_replace([' ', '/', '_', '.'], ['-', '-', '-', ''], (string)$term['name_bl']))
                : null;

            $out[] = $row;
        }

        return $out;
    }

    /**
     * Example usage inside a method like getApplicationById
     *
     * @param int $id
     * @return array|null
     */
    public function getApplicationById($id)
    {
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();

        $stmt = $this->conn->prepare("
                SELECT $selectFields
                FROM applications a
                $joins
                WHERE a.id = ?
                LIMIT 1
            ");

        $stmt->bind_param('i', $id);
        $stmt->execute();

        $result = $stmt->get_result();
        return $result ? $result->fetch_assoc() : null;
    }

    /**
     * Get application by application_id with optional union_id filter
     * This method allows fetching application details by its ID,
     * optionally filtering by union_id.
     * @param string $application_id The unique identifier for the application.
     * @param int|null $union_id The union ID to filter the application, if applicable.
     * @return array|null Returns the application details as an associative array, or null if not found.
     * */
    public function getApplicationByApplicationId($application_id, $union_id = null)
    {
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();

        $sql = "SELECT $selectFields
                FROM applications a
                $joins
                WHERE a.application_id = ?";

        $params = [$application_id];
        $types = 's';

        // Apply union filter only if union_id is not null
        if ($union_id !== null) {
            $sql .= " AND a.union_id = ?";
            $params[] = $union_id;
            $types .= 'i';
        }

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }

        // Bind parameters dynamically
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        return $result->fetch_assoc();
    }
    /**
     * Get application by applicant_id with status = 'Approved'
     * This method fetches application details by applicant_id,
     * ensuring that only approved applications are returned.
     *
     * @param string $applicant_id The unique identifier for the applicant.
     * @param int|null $union_id   Optional union_id to further filter results.
     * @return array|null Returns the application details as an associative array, or null if not found.
     */
    public function getApprovedApplicationByApplicantId($applicant_id, $union_id = null)
    {
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();

        $sql = "SELECT $selectFields
                FROM applications a
                $joins
                WHERE a.applicant_id = ?";
        //   --   AND a.status = 'Approved'";

        $params = [$applicant_id];
        $types = 's';

        // Optional union filter
        if ($union_id !== null) {
            $sql .= " AND a.union_id = ?";
            $params[] = $union_id;
            $types .= 'i';
        }

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }

        // Bind parameters dynamically
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        return $result->fetch_assoc();
    }

    public function createApplication($data)
    {
        // Normalize birth_date to MySQL DATE format (accepts DD-MM-YYYY, YYYY-MM-DD, etc.)
        $data['birth_date'] = normalizeDateToMysql($data['birth_date'] ?? '');
        // Normalize file paths to prevent malformed URLs
        $data['applicant_photo'] = normalize_file_path($data['applicant_photo'] ?? '');

        // Normalize extra_data to JSON string (arrays/objects become JSON, invalid falls back to {})
        $extra_data = $data['extra_data'] ?? '{}';
        if (is_string($extra_data)) {
            $extra_data = trim($extra_data);
            if ($extra_data === '') {
                $extra_data = '{}';
            } else {
                $decoded = json_decode($extra_data, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $extra_data = '{}';
                } else {
                    $extra_data = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                }
            }
        } elseif (is_array($extra_data)) {
            $extra_data = json_encode($extra_data, JSON_UNESCAPED_UNICODE);
        } else {
            $extra_data = '{}';
        }
        $data['extra_data'] = $extra_data;

        $stmt = $this->conn->prepare("INSERT INTO applications (
            application_id, applicant_id, certificate_type, union_id, sonod_number, name_en, name_bn, nid, birth_id, passport_no, birth_date,
            gender, father_name_en, father_name_bn, mother_name_en, mother_name_bn, occupation, resident, educational_qualification,
            religion, marital_status, spouse_name_en, spouse_name_bn, applicant_name, applicant_phone, applicant_photo, documents,
            present_address_id, permanent_address_id, extra_data
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        if (!$stmt) {
            return [
                'status' => 'error',
                'message' => 'Application creation failed.'
            ];
        }

        $stmt->bind_param(
            "sssisssssssssssssssssssssssiis",
            $data['application_id'],
            $data['applicant_id'],
            $data['certificate_type'],
            $data['union_id'],
            $data['sonod_number'],
            $data['name_en'],
            $data['name_bn'],
            $data['nid'],
            $data['birth_id'],
            $data['passport_no'],
            $data['birth_date'],
            $data['gender'],
            $data['father_name_en'],
            $data['father_name_bn'],
            $data['mother_name_en'],
            $data['mother_name_bn'],
            $data['occupation'],
            $data['resident'],
            $data['educational_qualification'],
            $data['religion'],
            $data['marital_status'],
            $data['spouse_name_en'],
            $data['spouse_name_bn'],
            $data['applicant_name'],
            $data['applicant_phone'],
            $data['applicant_photo'],
            $data['documents'],
            $data['present_address_id'],
            $data['permanent_address_id'],
            $data['extra_data']
        );


        if (!$stmt->execute()) {
            return [
                'status' => 'error',
                'message' => 'Application creation failed.'
            ];
        }

        return [
            'status' => 'success',
            'application_id' => $data['application_id'] // OR: $this->conn->insert_id
        ];
    }    public function addMember($data)
    {
        // Normalize birth_date to MySQL DATE format (accepts DD-MM-YYYY, YYYY-MM-DD, etc.)
        $data['birth_date'] = normalizeDateToMysql($data['birth_date'] ?? '');

        $stmt = $this->conn->prepare("INSERT INTO application_members (
            application_id, certificate_type, name_en, name_bn, relation_en, relation_bn, birth_date,
            nid, gender, occupation, mobile, serial_no, address, marital_status, is_dead
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        if (!$stmt) {
            return [
                'status' => 'error',
                'message' => 'Statement prepare failed: ' . $this->conn->error
            ];
        }

        $stmt->bind_param(
            "sssssssssssisss",
            $data['application_id'],
            $data['certificate_type'],
            $data['name_en'],
            $data['name_bn'],
            $data['relation_en'],
            $data['relation_bn'],
            $data['birth_date'],
            $data['nid'],
            $data['gender'],
            $data['occupation'],
            $data['mobile'],
            $data['serial_no'],
            $data['address'],
            $data['marital_status'],
            $data['is_dead']
        );

        if (!$stmt->execute()) {
            return [
                'status' => 'error',
                'message' => 'Database execution failed: ' . $stmt->error
            ];
        }

        return [
            'status' => 'success',
            'member_id' => $this->conn->insert_id
        ];
    }

    public function insertBusinessMeta($application_id, $data)
    {
        $sql = "INSERT INTO business_meta 
            (application_id, business_name_en, business_name_bn, ownership_type_id, vat_id, tax_id, business_type_id,
            paid_up_capital, license_fee, vat_amount, occupation_tax, income_tax, signboard_tax,
            surcharge, total_fee, business_address_id, expiry_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("[insertBusinessMeta] prepare failed: application_id={$application_id}, error={$this->conn->error}");
            return ['status' => false, 'message' => $this->conn->error];
        }

        $business_name_en    = $data['business_name_en'] ?? '';
        $business_name_bn    = $data['business_name_bn'] ?? '';
        $ownership_type_id   = (int)($data['ownership_type_id'] ?? 0);
        $vat_id              = $data['vat_id'] ?? '';
        $tax_id              = $data['tax_id'] ?? '';
        $business_type_id    = (int)($data['business_type_id'] ?? 0);
        $paid_up_capital     = $data['paid_up_capital'] ?? 0;
        $license_fee         = $data['license_fee'] ?? 0;
        $vat_amount          = $data['vat_amount'] ?? 0;
        $occupation_tax      = $data['occupation_tax'] ?? 0;
        $income_tax          = $data['income_tax'] ?? 0;
        $signboard_tax       = $data['signboard_tax'] ?? 0;
        $surcharge           = $data['surcharge'] ?? 0;
        $total_fee           = $data['total_fee'] ?? 0;
        $business_address_id = (int)($data['business_address_id'] ?? 0);
        $expiry_date         = $data['expiry_date'] ?? null; // optional

        $stmt->bind_param(
            'sssissiddddddddis',
            $application_id,                 // s
            $business_name_en,                // s
            $business_name_bn,                // s
            $ownership_type_id,               // i
            $vat_id,                          // s
            $tax_id,                          // s
            $business_type_id,                // i
            $paid_up_capital,                 // d
            $license_fee,                     // d
            $vat_amount,                      // d
            $occupation_tax,                  // d
            $income_tax,                      // d
            $signboard_tax,                   // d
            $surcharge,                       // d
            $total_fee,                       // d
            $business_address_id,             // i
            $expiry_date                      // s (nullable)
        );


        $exec = $stmt->execute();
        if (!$exec) {
            error_log("[insertBusinessMeta] execute failed: application_id={$application_id}, error={$stmt->error}");
        }

        return $exec
            ? ['status' => true]
            : ['status' => false, 'message' => $stmt->error];
    }

    public function updateBusinessMeta($application_id, $data)
    {
        $sql = "UPDATE business_meta 
                SET 
                    business_name_en = ?,
                    business_name_bn = ?,
                    vat_id = ?,
                    tax_id = ?,
                    paid_up_capital = ?,
                    business_address_id = ?,
                    license_fee = ?, 
                    vat_amount = ?, 
                    occupation_tax = ?, 
                    income_tax = ?, 
                    signboard_tax = ?, 
                    surcharge = ?, 
                    total_fee = ?, 
                    fiscal_year = ?, 
                    ownership_type_id = ?, 
                    business_type_id = ?,
                    expiry_date = ?
                WHERE application_id = ?";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("[updateBusinessMeta] prepare failed: application_id={$application_id}, error={$this->conn->error}");
            return ['status' => false, 'message' => $this->conn->error];
        }

        $business_name_en   = $data['business_name_en'] ?? '';
        $business_name_bn   = $data['business_name_bn'] ?? '';
        $vat_id             = $data['vat_id'] ?? '';
        $tax_id             = $data['tax_id'] ?? '';
        $paid_up_capital    = $data['paid_up_capital'] ?? 0;
        $business_address_id = (int)($data['business_address_id'] ?? 0);
        $license_fee       = $data['license_fee'] ?? 0;
        $vat_amount        = $data['vat_amount'] ?? 0;
        $occupation_tax    = $data['occupation_tax'] ?? 0;
        $income_tax        = $data['income_tax'] ?? 0;
        $signboard_tax     = $data['signboard_tax'] ?? 0;
        $surcharge         = $data['surcharge'] ?? 0;
        $total_fee         = $data['total_fee'] ?? 0;
        $fiscal_year       = $data['fiscal_year'] ?? '';
        $ownership_type_id  = (int)($data['ownership_type_id'] ?? 0);
        $business_type_id  = (int)($data['business_type_id'] ?? 0);
        $expiry_date       = $data['expiry_date'] ?? null;

        $stmt->bind_param(
            'ssssdidddddddsiiss',
            $business_name_en,
            $business_name_bn,
            $vat_id,
            $tax_id,
            $paid_up_capital,
            $business_address_id,
            $license_fee,
            $vat_amount,
            $occupation_tax,
            $income_tax,
            $signboard_tax,
            $surcharge,
            $total_fee,
            $fiscal_year,
            $ownership_type_id,
            $business_type_id,
            $expiry_date,
            $application_id
        );


        $exec = $stmt->execute();
        if (!$exec) {
            error_log("[updateBusinessMeta] execute failed: application_id={$application_id}, error={$stmt->error}");
        }

        return $exec
            ? ['status' => true]
            : ['status' => false, 'message' => $stmt->error];
    }

    public function getBusinessMetaByApplicationId($application_id)
    {
        $sql = "SELECT 
            bm.*, 
            ot.ownership_name_bn AS ownership_name_bn,
            ot.ownership_name_en AS ownership_name_en,
            bt.business_name_bn AS business_type_bn,
            bt.business_name_en AS business_type_en,
            a.village_bn AS business_village_bn,
            a.village_en AS business_village_en,
            a.rbs_bn AS business_rbs_bn,
            a.rbs_en AS business_rbs_en,
            a.holding_no,
            a.holding_no AS business_holding_no,
            a.ward_no AS business_ward_no,
            a.district_bn AS business_district_bn,
            a.district_en AS business_district_en,
            a.upazila_bn AS business_upazila_bn,
            a.upazila_en AS business_upazila_en,
            a.union_bn AS business_union_bn,
            a.union_en AS business_union_en,
            a.postoffice_bn AS business_postoffice_bn,
            a.postoffice_en AS business_postoffice_en
        FROM business_meta bm
        LEFT JOIN ownership_type ot ON bm.ownership_type_id = ot.id
        LEFT JOIN business_type bt ON bm.business_type_id = bt.id
        LEFT JOIN address a ON bm.business_address_id = a.id AND a.type = 'business'
        WHERE bm.application_id = ?";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            // Prepare failed
            throw new Exception("Prepare failed: " . $this->conn->error);
        }

        $stmt->bind_param("s", $application_id);
        $stmt->execute();

        $result = $stmt->get_result();
        if (!$result) {
            throw new Exception("Getting result failed: " . $stmt->error);
        }

        $data = $result->fetch_assoc();

        $stmt->close();

        return $data;
    }

    public function getMembersByApplication($application_id)
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM application_members WHERE application_id = ? ORDER BY serial_no ASC"
        );
        if (!$stmt) return [];
        $stmt->bind_param("s", $application_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }


    public function deleteMembersByApplication($application_id)
    {
        $stmt = $this->conn->prepare("DELETE FROM application_members WHERE application_id = ?");
        if (!$stmt) {
            return false; // preparation failed
        }

        $stmt->bind_param("s", $application_id);
        $result = $stmt->execute();
        $stmt->close();

        return $result ? true : false;
    }

    public function deleteMember($member_id)
    {
        $stmt = $this->conn->prepare("DELETE FROM application_members WHERE id = ?");
        if (!$stmt) return false;
        $stmt->bind_param("i", $member_id);
        return $stmt->execute();
    }

    public function updateMember($member_id, $data) {}


    public function getApplication($application_id, $union_id = null)
    {
        if ($union_id === null) {
            $stmt = $this->conn->prepare(
                "SELECT * FROM applications WHERE application_id = ?"
            );
            $stmt->bind_param("s", $application_id);
        } else {
            $stmt = $this->conn->prepare(
                "SELECT * FROM applications WHERE application_id = ? AND union_id = ?"
            );
            $stmt->bind_param("si", $application_id, $union_id);
        }
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }


    public function updateApplicationFixed($application_id, $data, $union_id)
    {
        // ---------------- Main fields ----------------
        $name_en    = $data['name_en'] ?? '';
        $name_bn    = $data['name_bn'] ?? '';
        $nid        = $data['nid'] ?? '';
        $birth_id   = $data['birth_id'] ?? '';
        $passport_no = $data['passport_no'] ?? '';        $birth_date = $data['birth_date'] ?? '';
        // Normalize birth_date to MySQL DATE format (accepts DD-MM-YYYY, YYYY-MM-DD, etc.)
        $birth_date = normalizeDateToMysql($birth_date);
        $gender     = $data['gender'] ?? '';
        $father_name_en = $data['father_name_en'] ?? '';
        $father_name_bn = $data['father_name_bn'] ?? '';
        $mother_name_en = $data['mother_name_en'] ?? '';
        $mother_name_bn = $data['mother_name_bn'] ?? '';
        $occupation = $data['occupation'] ?? '';
        $resident   = $data['resident'] ?? 'permanent';
        $educational_qualification = $data['educational_qualification'] ?? '';
        $religion   = $data['religion'] ?? '';
        $marital_status = $data['marital_status'] ?? 'Single';
        $spouse_name_en = $data['spouse_name_en'] ?? '';
        $spouse_name_bn = $data['spouse_name_bn'] ?? '';
        $applicant_name = $data['applicant_name'] ?? '';
        $applicant_phone = $data['applicant_phone'] ?? '';
        $applicant_photo = normalize_file_path($data['applicant_photo'] ?? '');
        $documents = isset($data['documents']) ? json_encode($data['documents'], JSON_UNESCAPED_UNICODE) : '[]';

        // ---------------- Extra Data Handling ----------------
        $extra_data = $data['extra_data'] ?? '{}';

        if (is_string($extra_data)) {
            $extra_data = trim($extra_data);
            if ($extra_data === '') {
                $extra_data = '{}';
            } else {
                // Try to decode and re-encode to ensure valid JSON
                $decoded = json_decode($extra_data, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $extra_data = '{}'; // invalid JSON fallback
                } else {
                    $extra_data = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                }
            }
        } elseif (is_array($extra_data)) {
            $extra_data = json_encode($extra_data, JSON_UNESCAPED_UNICODE);
        } else {
            $extra_data = '{}';
        }

        // ---------------- Addresses ----------------
        $present_address_id   = isset($data['present_address_id']) ? (int)$data['present_address_id'] : null;
        $permanent_address_id = isset($data['permanent_address_id']) ? (int)$data['permanent_address_id'] : null;

        // ---------------- Update Query ----------------
        $sql = "
            UPDATE applications SET
                name_en=?, name_bn=?, nid=?, birth_id=?, passport_no=?, birth_date=?,
                gender=?, father_name_en=?, father_name_bn=?, mother_name_en=?, mother_name_bn=?,
                occupation=?, resident=?, educational_qualification=?, religion=?, marital_status=?,
                spouse_name_en=?, spouse_name_bn=?, applicant_name=?, applicant_phone=?, applicant_photo=?,
                documents=?, extra_data=?, edit_date=NOW(), present_address_id=?, permanent_address_id=?
            WHERE application_id=?
        ";

        $params = [
            $name_en,
            $name_bn,
            $nid,
            $birth_id,
            $passport_no,
            $birth_date,
            $gender,
            $father_name_en,
            $father_name_bn,
            $mother_name_en,
            $mother_name_bn,
            $occupation,
            $resident,
            $educational_qualification,
            $religion,
            $marital_status,
            $spouse_name_en,
            $spouse_name_bn,
            $applicant_name,
            $applicant_phone,
            $applicant_photo,
            $documents,
            $extra_data,
            $present_address_id,
            $permanent_address_id,
            $application_id,
        ];
        $types = str_repeat('s', 23) . 'iis';

        if ($union_id !== null) {
            $sql .= " AND union_id = ?";
            $params[] = (int)$union_id;
            $types .= 'i';
        }

        $stmt = $this->conn->prepare($sql);

        if (!$stmt) throw new Exception("Prepare failed: " . $this->conn->error);

        $stmt->bind_param($types, ...$params);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception("Execute failed: " . $error);
        }

        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected === 0) {
            throw new Exception("No rows updated! Check application_id and union_id. (AppID: $application_id, UnionID: $union_id)");
        }

        return true;
    }




    /**
     * Get submitted application details by application_id (for viewSubmittedApplication)
     */

    public function getSubmittedApplicationDetails($application_id, $union_id = null)
    {
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();

        $sql = "SELECT $selectFields
                FROM applications a
                $joins
                WHERE a.application_id = ?";

        // ✅ যদি সুপার অ্যাডমিন না হয়, তাহলে ইউনিয়ন চেক করবো
        if ($union_id !== null) {
            $sql .= " AND a.union_id = ?";
        }

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }

        if ($union_id !== null) {
            $stmt->bind_param('si', $application_id, $union_id);
        } else {
            $stmt->bind_param('s', $application_id);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row;
    }

    public function deleteApplication($application_id, $union_id = null)
    {
        try {
            $sql = "DELETE FROM applications WHERE application_id = ?";
        if ($union_id !== null) {
            $sql .= " AND union_id = ?";
        }

            $stmt = $this->conn->prepare($sql);
            if ($union_id !== null) {
                $stmt->bind_param("si", $application_id, $union_id);
            } else {
                $stmt->bind_param("s", $application_id);
            }

            $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();

            return ($affected > 0); // true if deleted, false otherwise

        } catch (Exception $e) {
            return false;
        }
    }


    public function getApprovalByApplication($application_id)
    {
        $stmt = $this->conn->prepare("SELECT * FROM application_approvals WHERE application_id = ?");
        $stmt->bind_param("s", $application_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public function updateApprovalStatus($application_id, $status, $note = null)
    {
        $hasIssueTime = $this->applicationApprovalsHasIssueTimeColumn();
        $sql = "UPDATE application_approvals SET approval_status = ?, approval_note = ?, approval_date = NOW()";
        if ($hasIssueTime) {
            $sql .= ", issue_time = TIME(NOW())";
        }
        $sql .= " WHERE application_id = ?";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("sss", $status, $note, $application_id);
        return $stmt->execute();
    }

    public function deleteApproval($id)
    {
        $stmt = $this->conn->prepare("DELETE FROM application_approvals WHERE id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }

    // ======================
    // APPLICATION LOGIC (fetch, approve, reject, etc.)
    // ======================

    public function getApplicationBySonodNumber($sonod_number, $certificate_type = null)
    {
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();

        $sql = "SELECT $selectFields
                FROM applications a
                $joins
                WHERE a.sonod_number = ?";

        $params = [$sonod_number];
        $types  = "s";

        if (!empty($certificate_type)) {
            $sql .= " AND a.certificate_type = ?";
            $params[] = $certificate_type;
            $types .= "s";
        }

        try {
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            return $result->fetch_assoc();
        } catch (mysqli_sql_exception $e) {
            if (!$this->isTmpdirError($e)) {
                throw $e;
            }
            $fallbackSql = "SELECT * FROM applications WHERE sonod_number = ?";
            $fbParams = [$sonod_number];
            $fbTypes = 's';
            if (!empty($certificate_type)) {
                $fallbackSql .= " AND certificate_type = ?";
                $fbParams[] = $certificate_type;
                $fbTypes .= 's';
            }
            $stmt = $this->conn->prepare($fallbackSql);
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param($fbTypes, ...$fbParams);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $stmt->close();
            return $row ? ($this->hydrateApplicationRows([$row])[0] ?? null) : null;
        }
    }


    public function getApprovalByApplicationId($application_id)
    {
        $stmt = $this->conn->prepare("SELECT * FROM application_approvals WHERE application_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("s", $application_id);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }




    public function approveApplication($application_id, $data, $sonod_number, $union_id, $certificate_type = null)
    {
        try {
            // Auto fetch certificate_type if not provided 
            if (empty($certificate_type)) {
                $cert_stmt = $this->conn->prepare("SELECT certificate_type FROM applications WHERE application_id = ? AND union_id = ? LIMIT 1");
                $cert_stmt->bind_param("si", $application_id, $union_id);
                $cert_stmt->execute();
                $cert_stmt->bind_result($certificate_type);
                $cert_stmt->fetch();
                $cert_stmt->close();
            }

            if (empty($certificate_type)) {
                throw new Exception("Certificate type not found for application ID: $application_id");
            }

            // Check if approval exists
            $check_stmt = $this->conn->prepare("SELECT id FROM application_approvals WHERE application_id = ? LIMIT 1");
            $check_stmt->bind_param("s", $application_id);
            $check_stmt->execute();
            $check_stmt->store_result();
            $hasApproval = $check_stmt->num_rows > 0;
            $check_stmt->close();

            if (!empty($data['approval_date'])) {
                $approval_date = substr((string)$data['approval_date'], 0, 10); // Store as DATE
            } else {
                $approval_date = null;
            }

            $issue_time = self::normalizeTimeValue($data['issue_time'] ?? null); // Store as TIME

            if (!empty($data['verification_date'])) {
                $verification_date = substr((string)$data['verification_date'], 0, 10); // Store as DATE
            } else {
                $verification_date = null;
            }

            // Common data
            $verifier_id = $data['verifier_id'] ?? null;
            $verifier_designation = $data['verifier_designation'] ?? null;
            $verifier_contact = $data['verifier_contact'] ?? null;
            $verifier_name_bn = $data['verifier_name_bn'] ?? null;
            $verifier_name_en = $data['verifier_name_en'] ?? null;
            $verifier_ward_no = $data['verifier_ward_no'] ?? null;
            $verification_note = $data['verification_note'] ?? null;
            $approver_id = $data['approver_id'] ?? null;
            $approver_name_bn = $data['approver_name_bn'] ?? null;
            $approver_name_en = $data['approver_name_en'] ?? null;
            $approver_ward_no = $data['approver_ward_no'] ?? null;
            //$approval_date = $data['approval_date'] ?? null;
            $approval_note = $data['approval_note'] ?? null;
            $approval_status = 'Approved';
            $certificate_fee = $data['certificate_fee'] ?? null;
            $payment_method = $data['payment_method'] ?? null;
            $payment_status = $data['payment_status'] ?? 'Unpaid';
            $approvalHasIssueTime = $this->applicationApprovalsHasIssueTimeColumn();


            if ($hasApproval) {
                // Update
                if ($approvalHasIssueTime) {
                    $update_stmt = $this->conn->prepare("
                        UPDATE application_approvals SET
                            certificate_type = ?, verifier_id = ?, verifier_designation = ?, verifier_contact = ?,
                            verifier_name_bn = ?, verifier_name_en = ?, verifier_ward_no = ?,
                            verification_date = ?, verification_note = ?, approver_id = ?, approver_name_bn = ?,
                            approver_name_en = ?, approver_ward_no = ?, approval_date = ?, issue_time = ?,
                            approval_note = ?, approval_status = ?, certificate_fee = ?, payment_method = ?, payment_status = ?
                        WHERE application_id = ?
                    ");
                    if (!$update_stmt) {
                        throw new Exception("Failed to prepare approval update: " . $this->conn->error);
                    }
                    $updateTypes = 'si' . str_repeat('s', 15) . 'dsss';
                    $update_stmt->bind_param(
                        $updateTypes,
                        $certificate_type,
                        $verifier_id,
                        $verifier_designation,
                        $verifier_contact,
                        $verifier_name_bn,
                        $verifier_name_en,
                        $verifier_ward_no,
                        $verification_date,
                        $verification_note,
                        $approver_id,
                        $approver_name_bn,
                        $approver_name_en,
                        $approver_ward_no,
                        $approval_date,
                        $issue_time,
                        $approval_note,
                        $approval_status,
                        $certificate_fee,
                        $payment_method,
                        $payment_status,
                        $application_id
                    );
                } else {
                    $update_stmt = $this->conn->prepare("
                        UPDATE application_approvals SET
                            certificate_type = ?, verifier_id = ?, verifier_designation = ?, verifier_contact = ?,
                            verifier_name_bn = ?, verifier_name_en = ?, verifier_ward_no = ?,
                            verification_date = ?, verification_note = ?, approver_id = ?, approver_name_bn = ?,
                            approver_name_en = ?, approver_ward_no = ?, approval_date = ?,
                            approval_note = ?, approval_status = ?, certificate_fee = ?, payment_method = ?, payment_status = ?
                        WHERE application_id = ?
                    ");
                    if (!$update_stmt) {
                        throw new Exception("Failed to prepare approval update: " . $this->conn->error);
                    }
                    $updateTypes = 'si' . str_repeat('s', 14) . 'dsss';
                    $update_stmt->bind_param(
                        $updateTypes,
                        $certificate_type,
                        $verifier_id,
                        $verifier_designation,
                        $verifier_contact,
                        $verifier_name_bn,
                        $verifier_name_en,
                        $verifier_ward_no,
                        $verification_date,
                        $verification_note,
                        $approver_id,
                        $approver_name_bn,
                        $approver_name_en,
                        $approver_ward_no,
                        $approval_date,
                        $approval_note,
                        $approval_status,
                        $certificate_fee,
                        $payment_method,
                        $payment_status,
                        $application_id
                    );
                }
                if (!$update_stmt->execute()) {
                    error_log("[approveApplication] approval update failed: application_id={$application_id}, error={$update_stmt->error}");
                    throw new Exception("Failed to update application approval: " . $update_stmt->error);
                }
                $update_stmt->close();
            } else {
                // Insert
                if ($approvalHasIssueTime) {
                    $insert_stmt = $this->conn->prepare("
                        INSERT INTO application_approvals (
                            application_id, certificate_type, verifier_id, verifier_designation, verifier_contact,
                            verifier_name_bn, verifier_name_en, verifier_ward_no,
                            verification_date, verification_note, approver_id, approver_name_bn,
                            approver_name_en, approver_ward_no, approval_date, issue_time,
                            approval_note, approval_status, certificate_fee, payment_method, payment_status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    if (!$insert_stmt) {
                        throw new Exception("Failed to prepare approval insert: " . $this->conn->error);
                    }
                    $insertTypes = 'ssi' . str_repeat('s', 15) . 'dss';
                    $insert_stmt->bind_param(
                        $insertTypes,
                        $application_id,
                        $certificate_type,
                        $verifier_id,
                        $verifier_designation,
                        $verifier_contact,
                        $verifier_name_bn,
                        $verifier_name_en,
                        $verifier_ward_no,
                        $verification_date,
                        $verification_note,
                        $approver_id,
                        $approver_name_bn,
                        $approver_name_en,
                        $approver_ward_no,
                        $approval_date,
                        $issue_time,
                        $approval_note,
                        $approval_status,
                        $certificate_fee,
                        $payment_method,
                        $payment_status
                    );
                } else {
                    $insert_stmt = $this->conn->prepare("
                        INSERT INTO application_approvals (
                            application_id, certificate_type, verifier_id, verifier_designation, verifier_contact,
                            verifier_name_bn, verifier_name_en, verifier_ward_no,
                            verification_date, verification_note, approver_id, approver_name_bn,
                            approver_name_en, approver_ward_no, approval_date,
                            approval_note, approval_status, certificate_fee, payment_method, payment_status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    if (!$insert_stmt) {
                        throw new Exception("Failed to prepare approval insert: " . $this->conn->error);
                    }
                    $insertTypes = 'ssi' . str_repeat('s', 14) . 'dss';
                    $insert_stmt->bind_param(
                        $insertTypes,
                        $application_id,
                        $certificate_type,
                        $verifier_id,
                        $verifier_designation,
                        $verifier_contact,
                        $verifier_name_bn,
                        $verifier_name_en,
                        $verifier_ward_no,
                        $verification_date,
                        $verification_note,
                        $approver_id,
                        $approver_name_bn,
                        $approver_name_en,
                        $approver_ward_no,
                        $approval_date,
                        $approval_note,
                        $approval_status,
                        $certificate_fee,
                        $payment_method,
                        $payment_status
                    );
                }
                if (!$insert_stmt->execute()) {
                    error_log("[approveApplication] approval insert failed: application_id={$application_id}, error={$insert_stmt->error}");
                    throw new Exception("Failed to insert application approval: " . $insert_stmt->error);
                }
                $insert_stmt->close();
            }
            $issue_by = $_SESSION['user_id'] ?? 'system';
            $issue_date = $approval_date;
            $status = 'Approved';

            if ($union_id !== null) {
                $update_app_stmt = $this->conn->prepare("
                    UPDATE applications 
                    SET issue_by = ?, issue_date = ?, status = ?, sonod_number = ?
                    WHERE application_id = ? AND union_id = ?
                ");
                if (!$update_app_stmt) {
                    throw new Exception("Failed to prepare application update: " . $this->conn->error);
                }
                $update_app_stmt->bind_param(
                    "sssssi",
                    $issue_by,
                    $issue_date,
                    $status,
                    $sonod_number,
                    $application_id,
                    $union_id
                );
            } else {
                $update_app_stmt = $this->conn->prepare("
                    UPDATE applications 
                    SET issue_by = ?, issue_date = ?, status = ?, sonod_number = ?
                    WHERE application_id = ?
                ");
                if (!$update_app_stmt) {
                    throw new Exception("Failed to prepare application update: " . $this->conn->error);
                }
                $update_app_stmt->bind_param(
                    "sssss",
                    $issue_by,
                    $issue_date,
                    $status,
                    $sonod_number,
                    $application_id
                );
            }

            if (!$update_app_stmt->execute()) {
                error_log("[approveApplication] application update failed: application_id={$application_id}, error={$update_app_stmt->error}");
                throw new Exception("Failed to update application row: " . $update_app_stmt->error);
            }
            $update_app_stmt->close();

            return [
                'status' => 'success',
                'message' => 'Application approved successfully.'
            ];
        } catch (Exception $e) {
            throw $e;
        }
    }



    // union_id দিয়ে ফিল্টার শুধুমাত্র applications table-এ
    public function rejectApplication($application_id, $reject_reason, $union_id, $certificate_type = null)
    {
        $reject_date = date('Y-m-d H:i:s');
        $this->conn->begin_transaction();
        try {
            // Check if rejection already exists (union-scoped when union_id is available)
            $check_rejection_sql = "SELECT COUNT(*) FROM application_approvals WHERE application_id = ?";
            $check_bind    = [$application_id];
            $check_types   = 's';
            if ($union_id !== null) {
                $check_rejection_sql .= " AND union_id = ?";
                $check_bind[]  = (int)$union_id;
                $check_types  .= 'i';
            }
            $stmt = $this->conn->prepare($check_rejection_sql);
            $stmt->bind_param($check_types, ...$check_bind);
            $stmt->execute();
            $stmt->bind_result($rejection_count);
            $stmt->fetch();
            $stmt->close();
            if ($rejection_count > 0) {
                return ['status' => 'error', 'message' => 'This applicant has already been rejected.'];
            }
            // Insert rejection into application_approvals table
            $sql_rejection = "INSERT INTO application_approvals (
                                application_id, 
                                approval_status, 
                                reject_reason, 
                                reject_date,
                                certificate_type
                            ) VALUES (?, 'Rejected', ?, ?, ?)";
            $stmt = $this->conn->prepare($sql_rejection);
            $stmt->bind_param("ssss", $application_id, $reject_reason, $reject_date, $certificate_type);
            if (!$stmt->execute()) {
                throw new Exception("Error inserting rejection record: " . $stmt->error);
            }
            $stmt->close();
            // Update the status of the applicant in applications table (union-scoped when union_id is available)
            $sql_update = "UPDATE applications SET status = 'Rejected', issue_date = NOW() WHERE application_id = ?";
            $update_bind    = [$application_id];
            $update_types   = 's';
            if ($union_id !== null) {
                $sql_update .= " AND union_id = ?";
                $update_bind[]  = (int)$union_id;
                $update_types  .= 'i';
            }
            $stmt = $this->conn->prepare($sql_update);
            $stmt->bind_param($update_types, ...$update_bind);
            if (!$stmt->execute()) {
                throw new Exception("Error updating application status: " . $stmt->error);
            }
            $stmt->close();
            $this->conn->commit();
            return ['status' => 'success', 'message' => '✅ Application has been rejected successfully!'];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    // union_id দিয়ে ফিল্টার শুধুমাত্র applications table-এ
    public function setApplicationOnHold($application_id, $note, $union_id)
    {
        $sql = "UPDATE applications SET status = 'On Hold', hold_note = ?, hold_date = NOW() WHERE application_id = ?";
        $params = [$note, $application_id];
        $types  = 'si';
        if ($union_id !== null) {
            $sql .= " AND union_id = ?";
            $params[]  = (int)$union_id;
            $types    .= 'i';
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $result = $stmt->execute();
        $stmt->close();

        if ($result) {
            return ['status' => 'success', 'message' => 'Application placed on hold successfully.'];
        } else {
            return ['status' => 'error', 'message' => 'Failed to place application on hold.'];
        }
    }

    // union_id দিয়ে ফিল্টার শুধুমাত্র applications table-এ
    public function reactivateApplication($application_id, $union_id)
    {
        $sql = "UPDATE applications SET status = 'Active', hold_note = NULL, hold_date = NULL WHERE application_id = ?";
        $params = [$application_id];
        $types  = 's';
        if ($union_id !== null) {
            $sql .= " AND union_id = ?";
            $params[]  = (int)$union_id;
            $types    .= 'i';
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $result = $stmt->execute();
        $stmt->close();

        if ($result) {
            return ['status' => 'success', 'message' => 'Application reactivated successfully.'];
        } else {
            return ['status' => 'error', 'message' => 'Failed to reactivate application.'];
        }
    }


    public function updateSonodStatus($application_id, $union_id, $sonod_number, $status)
    {
        // 🔒 Validate sonod_number is exactly 17 digits
        $digitsOnly = preg_replace('/\D/', '', (string)$sonod_number);
        if (strlen($digitsOnly) !== 17) {
            throw new \InvalidArgumentException("Sonod number must be exactly 17 digits. Got: {$digitsOnly} (" . strlen($digitsOnly) . " digits)");
        }
        $sonod_number = $digitsOnly;

        $sql = "UPDATE applications SET sonod_number = ?, status = ? WHERE application_id = ?";
        $params = [$sonod_number, $status, $application_id];
        $types = 'sss';

        // union_id is optional so superadmin lookups / forced updates still work.
        if ($union_id !== null && $union_id !== '') {
            $sql .= " AND union_id = ?";
            $params[] = $union_id;
            $types .= 'i';
        }

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param($types, ...$params);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }


    public function getApplicationsByApplicantId($applicant_id, $offset = 0, $limit = 10, ?int $union_id = null)
    {
        $unionModel = new UnionModel($this->conn);
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();

        $where = "a.applicant_id = ?";
        $params = [$applicant_id];
        $types = "s";
        if ($union_id !== null) {
            $where .= " AND a.union_id = ?";
            $params[] = $union_id;
            $types .= "i";
        }

        // ডেটা আনা
        try {
            $stmt = $this->conn->prepare("
                SELECT $selectFields
                FROM applications a
                $joins
                WHERE $where
                ORDER BY a.apply_date DESC
                LIMIT ?, ?
            ");
            $queryParams = array_merge($params, [$offset, $limit]);
            $stmt->bind_param($types . "ii", ...$queryParams);
            $stmt->execute();
            $result = $stmt->get_result();
            $applications = $result->fetch_all(MYSQLI_ASSOC);

            $countStmt = $this->conn->prepare("
                SELECT COUNT(*) AS total
                FROM applications a
                $joins
                WHERE $where
            ");
            $countStmt->bind_param($types, ...$params);
            $countStmt->execute();
            $totalRes = $countStmt->get_result();
            $total = (int)$totalRes->fetch_assoc()['total'];
        } catch (mysqli_sql_exception $e) {
            if (!$this->isTmpdirError($e)) {
                throw $e;
            }
            $applications = $this->fetchBySimpleIds($where, $params, $types, $offset, $limit);
            $countStmt = $this->conn->prepare("SELECT COUNT(*) AS total FROM applications a WHERE $where");
            $countStmt->bind_param($types, ...$params);
            $countStmt->execute();
            $total = (int)$countStmt->get_result()->fetch_assoc()['total'];
        }
        $total_pages = $limit > 0 ? (int)ceil($total / $limit) : 0;

        // Attach union details for each application.
        foreach ($applications as &$app) {
            if (!empty($app['union_id'])) {
                $app['union'] = $unionModel->getById($app['union_id']);
            }
        }
        unset($app);

        return [
            'applications' => $applications,
            'total' => $total,
            'total_pages' => $total_pages
        ];
    }

    /**
     * Get the most recent application by applicant ID
     */
    public function getLatestApplicationByApplicantId($applicant_id)
    {
        $stmt = $this->conn->prepare("SELECT * FROM applications WHERE applicant_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->bind_param("s", $applicant_id);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc() ?: null;
    }

    public function getAllCertificateTypes()
    {
        $types = [];

        $whereClause = "WHERE tt.is_certificate_type = 1";

        $query = "SELECT 
                    tt.slug AS certificate_type,
                    " . static::getCertificateTypeFields() . "
                FROM term_translations tt
                $whereClause
                GROUP BY tt.slug
                ORDER BY tt.name_bn ASC";

        $result = $this->conn->query($query);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $types[] = [
                    'slug'      => $row['certificate_type'],
                    'name_bn'   => $row['certificate_type_bn'] ?? '',
                    'name_en'   => $row['certificate_type_en'] ?? '',
                    'name_bl'   => $row['certificate_type_bl'] ?? '',
                    'type_url'  => $row['type_url'] ?? '' // ✅ নতুন লাইন
                ];
            }
            $result->free();
        }

        return $types;
    }

    /**
     * Find an application by identifier (NID, Birth ID, Passport, PIN/Application ID)
     *
     * @param string $identifier The search value entered by user.
     * @param int|null $union_id Optional union filter.
     * @return array|null Application data if found, else null.
     */
    public function findApplicationByIdentifier($identifier, $union_id = null)
    {
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();

        $sql = "SELECT $selectFields
                FROM applications a
                $joins
                WHERE (a.nid = ?
                       OR a.birth_id = ?
                       OR a.passport_no = ?
                       OR a.application_id = ?
                       OR a.applicant_id = ?)";

        $params = [$identifier, $identifier, $identifier, $identifier, $identifier];
        $types  = 'sssss';

        // যদি ইউনিয়ন ফিল্টার ব্যবহার করতে চান
        if ($union_id !== null) {
            $sql .= " AND a.union_id = ?";
            $params[] = $union_id;
            $types   .= 'i';
        }

        $sql .= " LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        return $result->fetch_assoc() ?: null;
    }

    /**
     * Search applications with LIKE on name/id fields — returns multiple results.
     * Used by the v2 search API for broader queries (name search, not just exact ID match).
     *
     * @param string   $query    The search term
     * @param int|null $unionId  Optional union filter
     * @param int      $limit    Max results to return
     * @return array Array of application result rows
     */
    public function searchApplications(string $query, ?int $unionId = null, int $limit = 20): array
    {
        $selectFields = self::getSelectFields();
        $joins = self::getJoinStatements();

        $searchPattern = '%' . $query . '%';

        // Broader search: match IDs exactly OR match name fields via LIKE
        $sql = "SELECT $selectFields
                FROM applications a
                $joins
                WHERE (
                    a.nid = ?
                    OR a.birth_id = ?
                    OR a.passport_no = ?
                    OR a.application_id = ?
                    OR a.applicant_id = ?
                    OR a.name_bn LIKE ?
                    OR a.name_en LIKE ?
                    OR a.father_name_bn LIKE ?
                    OR a.father_name_en LIKE ?
                    OR a.mother_name_bn LIKE ?
                    OR a.mother_name_en LIKE ?
                    OR a.spouse_name_bn LIKE ?
                    OR a.spouse_name_en LIKE ?
                    OR a.sonod_number LIKE ?
                    OR a.applicant_name LIKE ?
                )";

        $params = [
            $query, $query, $query, $query, $query,
            $searchPattern, $searchPattern, $searchPattern, $searchPattern,
            $searchPattern, $searchPattern, $searchPattern, $searchPattern,
            $searchPattern, $searchPattern
        ];
        $types = 'sssssssssssssss';

        if ($unionId !== null) {
            $sql .= " AND a.union_id = ?";
            $params[] = $unionId;
            $types .= 'i';
        }

        $sql .= " ORDER BY a.apply_date DESC LIMIT ?";
        $params[] = $limit;
        $types .= 'i';

        try {
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                return [];
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $rows;
        } catch (mysqli_sql_exception $e) {
            if (!$this->isTmpdirError($e)) {
                throw $e;
            }
            $whereSql = "(a.nid = ? OR a.birth_id = ? OR a.passport_no = ? OR a.application_id = ? OR a.applicant_id = ? OR a.name_bn LIKE ? OR a.name_en LIKE ? OR a.father_name_bn LIKE ? OR a.father_name_en LIKE ? OR a.mother_name_bn LIKE ? OR a.mother_name_en LIKE ? OR a.spouse_name_bn LIKE ? OR a.spouse_name_en LIKE ? OR a.sonod_number LIKE ? OR a.applicant_name LIKE ?)";
            if ($unionId !== null) {
                $whereSql .= " AND a.union_id = " . (int)$unionId;
            }
            return $this->fetchBySimpleIds($whereSql, array_slice($params, 0, 15), 'sssssssssssssss', 0, $limit);
        }
    }

    /**
     * Renew a Trade License
     * Updates application status, generates new fiscal year, updates expiry date
     * Tracks renewal history
     */
    public function renewLicense($application_id, $renewalData, $union_id = null)
    {
        $this->conn->begin_transaction();

        try {
            // Get current application
            $app = $this->getApplicationByApplicationId($application_id, $union_id);
            if (!$app) {
                throw new Exception("আবেদন খুঁজে পাওয়া যায়নি। Application not found.");
            }

            // Only trade licenses can be renewed
            if ($app['certificate_type'] !== 'trade') {
                throw new Exception("শুধুমাত্র ট্রেড লাইসেন্স নবায়ন করা যায়। Only trade licenses can be renewed.");
            }

            // Get business meta
            $businessMeta = $this->getBusinessMetaByApplicationId($application_id);
            if (!$businessMeta) {
                throw new Exception("ব্যবসায়িক তথ্য খুঁজে পাওয়া যায়নি। Business information not found.");
            }

            // Calculate new expiry date based on fiscal year
            $fiscalYear = $renewalData['fiscal_year'] ?? '';
            if (!preg_match('/^\d{4}-\d{4}$/', $fiscalYear)) {
                throw new Exception("অর্থবছর ফর্ম্যাট অবৈধ। Invalid fiscal year format.");
            }

            // Extract year from fiscal year (e.g., "2024-2025" => 2025)
            $yearParts = explode('-', $fiscalYear);
            $expiryYear = end($yearParts);
            $newExpiryDate = "$expiryYear-06-30"; // Bangladeshi fiscal year ends on June 30

            // Get current approval date for new issue
            $issueDate = date('Y-m-d');
            if (!empty($renewalData['issue_date'])) {
                $issueDate = $renewalData['issue_date'];
            }

            // Step 1: Track renewal history before updating
            $this->trackRenewalHistory([
                'application_id' => $application_id,
                'old_sonod_number' => $app['sonod_number'],
                'old_fiscal_year' => $businessMeta['fiscal_year'] ?? 'N/A',
                'old_expiry_date' => $businessMeta['expiry_date'],
                'renewal_date' => $issueDate,
                'renewed_by' => $renewalData['renewed_by'] ?? $_SESSION['user_id'] ?? 'system',
                'renewal_notes' => $renewalData['renewal_notes'] ?? null
            ]);

            // Step 2: Update business meta with new expiry date and fiscal year
            // IMPORTANT: Include ALL fields that updateBusinessMeta() sets,
            // falling back to existing values to prevent data loss on renewal.
            // NOTE: For fee fields the ?? operator is NOT used because the
            // controller defaults empty POST fields to 0 (which is not null),
            // causing 0 to overwrite the existing value. Instead we use !empty()
            // so that only genuinely provided values replace the existing data.
            $updateBusinessData = [
                'business_name_en'    => $businessMeta['business_name_en'] ?? '',
                'business_name_bn'    => $businessMeta['business_name_bn'] ?? '',
                'vat_id'              => $businessMeta['vat_id'] ?? '',
                'tax_id'              => $businessMeta['tax_id'] ?? '',
                'paid_up_capital'     => $businessMeta['paid_up_capital'] ?? 0,
                'business_address_id' => $businessMeta['business_address_id'] ?? null,
                'license_fee'        => !empty($renewalData['license_fee']) ? (float)$renewalData['license_fee'] : ($businessMeta['license_fee'] ?? 0),
                'vat_amount'         => !empty($renewalData['vat_amount']) ? (float)$renewalData['vat_amount'] : ($businessMeta['vat_amount'] ?? 0),
                'occupation_tax'     => !empty($renewalData['occupation_tax']) ? (float)$renewalData['occupation_tax'] : ($businessMeta['occupation_tax'] ?? 0),
                'income_tax'         => !empty($renewalData['income_tax']) ? (float)$renewalData['income_tax'] : ($businessMeta['income_tax'] ?? 0),
                'signboard_tax'      => !empty($renewalData['signboard_tax']) ? (float)$renewalData['signboard_tax'] : ($businessMeta['signboard_tax'] ?? 0),
                'surcharge'          => !empty($renewalData['surcharge']) ? (float)$renewalData['surcharge'] : ($businessMeta['surcharge'] ?? 0),
                'total_fee'          => !empty($renewalData['total_fee']) ? (float)$renewalData['total_fee'] : ($businessMeta['total_fee'] ?? 0),
                'fiscal_year'        => $fiscalYear,
                'ownership_type_id'  => !empty($renewalData['ownership_type_id']) ? (int)$renewalData['ownership_type_id'] : ($businessMeta['ownership_type_id'] ?? null),
                'business_type_id'   => !empty($renewalData['business_type_id']) ? (int)$renewalData['business_type_id'] : ($businessMeta['business_type_id'] ?? null),
                'expiry_date'        => $newExpiryDate,
            ];

            $businessUpdateResult = $this->updateBusinessMeta($application_id, $updateBusinessData);
            if (!$businessUpdateResult['status']) {
                throw new Exception("ব্যবসায়িক তথ্য আপডেট ব্যর্থ। Failed to update business meta: " . $businessUpdateResult['message']);
            }

            // Step 3: Update application approval record
            $approval = $this->getApprovalByApplicationId($application_id);
            if ($approval) {
                // Update existing approval
                $hasIssueTime = $this->applicationApprovalsHasIssueTimeColumn();
                $sql = "
                    UPDATE application_approvals 
                    SET 
                        approval_status = 'Approved',
                        renewal_count = COALESCE(renewal_count, 0) + 1,
                        last_renewal_date = NOW(),";
                if ($hasIssueTime) {
                    $sql .= "
                        issue_time = TIME(NOW()),";
                }
                $sql .= "
                        approval_note = CONCAT(COALESCE(approval_note, ''), '\nRenewal: ', ?, ' - FY: ', ?)
                    WHERE application_id = ?
                ";
                $stmt = $this->conn->prepare($sql);
                $renewalNotes = $renewalData['renewal_notes'] ?? 'Renewed via system';
                $stmt->bind_param("sss", $renewalNotes, $fiscalYear, $application_id);
                $stmt->execute();
                $stmt->close();
            }

            // Step 4: Update application status to Active (if was Expired)
            $stmt = $this->conn->prepare("
                UPDATE applications 
                SET 
                    status = 'Approved',
                    issue_date = ?
                WHERE application_id = ?
            ");
            $stmt->bind_param("ss", $issueDate, $application_id);
            if (!$stmt->execute()) {
                throw new Exception("আবেদন স্ট্যাটাস আপডেট ব্যর্থ। Failed to update application status: " . $stmt->error);
            }
            $stmt->close();

            $this->conn->commit();

            return [
                'status' => 'success',
                'message' => 'লাইসেন্স সফলভাবে নবায়িত হয়েছে। License renewed successfully.',
                'new_expiry_date' => $newExpiryDate,
                'fiscal_year' => $fiscalYear,
                'sonod_number' => $app['sonod_number']
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return [
                'status' => 'error',
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Track license renewal history in license_renewal_history table
     */
    public function trackRenewalHistory($historyData)
    {
        $sql = "INSERT INTO license_renewal_history (
            application_id, old_sonod_number, old_fiscal_year, old_expiry_date,
            renewal_date, renewed_by, renewal_notes, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            // Table might not exist yet - return gracefully
            return ['status' => false, 'message' => 'History table not found'];
        }

        $stmt->bind_param(
            "sssssss",
            $historyData['application_id'],
            $historyData['old_sonod_number'],
            $historyData['old_fiscal_year'],
            $historyData['old_expiry_date'],
            $historyData['renewal_date'],
            $historyData['renewed_by'],
            $historyData['renewal_notes']
        );

        $result = $stmt->execute();
        $stmt->close();

        return [
            'status' => $result,
            'message' => $result ? 'History tracked' : 'Failed to track history'
        ];
    }

    /**
     * Get license renewal history for an application
     */
    public function getLicenseHistory($application_id)
    {
        $sql = "SELECT * FROM license_renewal_history 
                WHERE application_id = ? 
                ORDER BY renewal_date DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param("s", $application_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $history = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $history;
    }

    /**
     * Check if a license is expired
     */
    public function isLicenseExpired($application_id)
    {
        $businessMeta = $this->getBusinessMetaByApplicationId($application_id);
        if (!$businessMeta) {
            return false;
        }

        if (empty($businessMeta['expiry_date'])) {
            return false;
        }

        $expiryDate = new DateTime($businessMeta['expiry_date']);
        $today = new DateTime();

        return $today > $expiryDate;
    }

    /**
     * Get license expiry info
     */
    public function getLicenseExpiryInfo($application_id)
    {
        $businessMeta = $this->getBusinessMetaByApplicationId($application_id);
        if (!$businessMeta) {
            return null;
        }

        if (empty($businessMeta['expiry_date'])) {
            return null;
        }

        $expiryDate = new DateTime($businessMeta['expiry_date']);
        $today = new DateTime();
        $daysUntilExpiry = $today->diff($expiryDate)->days;
        $isExpired = $today > $expiryDate;

        return [
            'expiry_date' => $businessMeta['expiry_date'],
            'fiscal_year' => $businessMeta['fiscal_year'],
            'days_until_expiry' => $isExpired ? 0 : $daysUntilExpiry,
            'is_expired' => $isExpired,
            'status_text' => $isExpired ? 'মেয়াদোত্তীর্ণ (Expired)' : ($daysUntilExpiry <= 30 ? 'শীঘ্রই মেয়াদোত্তীর্ণ হবে (Expiring Soon)' : 'সক্রিয় (Active)')
        ];
    }
}
