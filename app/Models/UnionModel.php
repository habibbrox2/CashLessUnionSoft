<?php
// classes/UnionModel.php

class UnionModel {
    protected $mysqli;

    public function __construct($mysqli) {
        $this->mysqli = $mysqli;
    }

    // Fetch all unions (simple)
    public function getAllUnions() {
        $sql = "SELECT * FROM unions ORDER BY union_name_en ASC";
        $result = $this->mysqli->query($sql);
        return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    /** Fetch public union directory details for MCP clients. */
    public function getUnionDirectory(): array {
        $sql = "SELECT union_id, union_code, union_name_en, union_name_bn,
                       division_name_en, division_name_bn,
                       district_name_en, district_name_bn,
                       upazila_name_en, upazila_name_bn,
                       address_en, address_bn, postcode, ward_count,
                       phone, email, website, latitude, longitude
                FROM unions
                ORDER BY union_name_en ASC";
        $result = $this->mysqli->query($sql);
        return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    /** Fetch geographic areas (divisions/districts/upazilas) with union counts and coordinates. */
    public function getGeoAreas(): array {
        $sql = "SELECT";
                    CASE WHEN division_name_en IS NOT NULL THEN 'division'
                         WHEN district_name_en IS NOT NULL THEN 'district'
                         WHEN upazila_name_en IS NOT NULL THEN 'upazila'
                    END AS level,
                    division_name_en, division_name_bn,
                    district_name_en, district_name_bn,
                    upazila_name_en, upazila_name_bn,
                    COUNT(union_id) AS union_count,
                    GROUP_CONCAT(union_code) AS union_codes,
                    MIN(latitude) AS latitude,
                    MIN(longitude) AS longitude
                FROM unions
                WHERE division_name_en IS NOT NULL OR district_name_en IS NOT NULL OR upazila_name_en IS NOT NULL
                GROUP BY level, division_name_en, district_name_en, upazila_name_en
                ORDER BY level, division_name_en, district_name_en, upazila_name_en";
        $result = $this->mysqli->query($sql);
        return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    // Fetch unions with search, filters, sort, pagination
    public function fetchAllUnions($search = '', $sortBy = 'union_name_en', $sortDir = 'ASC', $page = 1, $limit = 10, array $filters = []) {
        $validSortColumns = [
            'union_name_en','union_name_bn','union_code',
            'upazila_name_en','district_name_en',
            'division_name_en','ward_count','is_active',
            'established_year','created_at',
            'email','phone','website'
        ];

        if (!in_array($sortBy, $validSortColumns, true)) {
            $sortBy = 'union_name_en';
        }

        $sortDir = strtoupper($sortDir) === 'DESC' ? 'DESC' : 'ASC';

        $page   = max((int)$page, 1);
        $limit  = max((int)$limit, 1);
        $offset = ($page - 1) * $limit;

        $sql    = "FROM unions WHERE 1=1 ";
        $params = [];
        $types  = '';

        $search = trim((string)$search);
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= " AND (
                union_code LIKE ? OR union_name_en LIKE ? OR union_name_bn LIKE ?
                OR upazila_name_en LIKE ? OR upazila_name_bn LIKE ?
                OR district_name_en LIKE ? OR district_name_bn LIKE ?
                OR division_name_en LIKE ? OR division_name_bn LIKE ?
                OR postcode LIKE ? OR address_bn LIKE ? OR address_en LIKE ?
                OR email LIKE ? OR phone LIKE ? OR website LIKE ?
            ) ";
            for ($i = 0; $i < 15; $i++) {
                $params[] = $like;
                $types   .= 's';
            }
        }

        if (!empty($filters['division'])) {
            $sql .= " AND division_name_en = ? ";
            $params[] = (string)$filters['division'];
            $types   .= 's';
        }
        if (!empty($filters['district'])) {
            $sql .= " AND district_name_en = ? ";
            $params[] = (string)$filters['district'];
            $types   .= 's';
        }
        if (!empty($filters['upazila'])) {
            $sql .= " AND upazila_name_en = ? ";
            $params[] = (string)$filters['upazila'];
            $types   .= 's';
        }
        if (isset($filters['status']) && ($filters['status'] === '0' || $filters['status'] === '1')) {
            $sql .= " AND is_active = ? ";
            $params[] = (int)$filters['status'];
            $types   .= 'i';
        }
        if (!empty($filters['ward_count']) && (int)$filters['ward_count'] > 0) {
            $sql .= " AND ward_count = ? ";
            $params[] = (int)$filters['ward_count'];
            $types   .= 'i';
        }

        // count
        $stmt = $this->mysqli->prepare("SELECT COUNT(*) total {$sql}");
        if ($params) $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();

        // data
        $stmt = $this->mysqli->prepare(
            "SELECT * {$sql} ORDER BY {$sortBy} {$sortDir} LIMIT ? OFFSET ?"
        );

        if ($params) {
            $params[] = $limit;
            $params[] = $offset;
            $types   .= 'ii';
            $stmt->bind_param($types, ...$params);
        } else {
            $stmt->bind_param('ii', $limit, $offset);
        }

        $stmt->execute();
        $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return ['data' => $data, 'total' => $total];
    }

    /**
     * Fetch distinct filter options and summary counts for /unions
     */
    public function getFilterOptions(): array {
        $divisions = [];
        $res = $this->mysqli->query("SELECT DISTINCT division_name_en, division_name_bn FROM unions WHERE division_name_en IS NOT NULL AND division_name_en <> '' ORDER BY division_name_en ASC");
        if ($res) $divisions = $res->fetch_all(MYSQLI_ASSOC);

        $districts = [];
        $res = $this->mysqli->query("SELECT DISTINCT district_name_en, district_name_bn, division_name_en FROM unions WHERE district_name_en IS NOT NULL AND district_name_en <> '' ORDER BY district_name_en ASC");
        if ($res) $districts = $res->fetch_all(MYSQLI_ASSOC);

        $upazilas = [];
        $res = $this->mysqli->query("SELECT DISTINCT upazila_name_en, upazila_name_bn, district_name_en FROM unions WHERE upazila_name_en IS NOT NULL AND upazila_name_en <> '' ORDER BY upazila_name_en ASC");
        if ($res) $upazilas = $res->fetch_all(MYSQLI_ASSOC);

        $wardCounts = [];
        $res = $this->mysqli->query("SELECT DISTINCT ward_count FROM unions WHERE ward_count IS NOT NULL AND ward_count > 0 ORDER BY ward_count ASC");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $wardCounts[] = (int)$row['ward_count'];
            }
        }

        $summary = ['total' => 0, 'active' => 0, 'inactive' => 0];
        $res = $this->mysqli->query("SELECT COUNT(*) AS total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active, SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive FROM unions");
        if ($res && ($row = $res->fetch_assoc())) {
            $summary = [
                'total'    => (int)($row['total'] ?? 0),
                'active'   => (int)($row['active'] ?? 0),
                'inactive' => (int)($row['inactive'] ?? 0),
            ];
        }

        return [
            'divisions'   => $divisions,
            'districts'   => $districts,
            'upazilas'    => $upazilas,
            'ward_counts' => $wardCounts,
            'summary'     => $summary,
        ];
    }

    // Get union by ID
    public function getById($id) {
        $stmt = $this->mysqli->prepare("SELECT * FROM unions WHERE union_id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        return ($res && $res->num_rows === 1) ? $res->fetch_assoc() : null;
    }

    // Get union info helper
    public function getInfo($union_id) {
        if (!is_numeric($union_id) || $union_id <= 0) {
            return [null, null];
        }

        $union = $this->getById((int)$union_id);
        $union_code = $union['union_code'] ?? null;

        return [$union, $union_code];
    }

    // Union condition helper (permission-based)
    public function getUnionCondition(&$params, &$types, $alias = '', $withWhere = false) {
        $prefix = $alias ? "{$alias}." : '';
        $auth   = new AuthManager($this->mysqli);
        $user   = $auth->getUserData(false);

        if (!empty($user['union_id']) && $user['union_id'] != 0) {
            $params[] = $user['union_id'];
            $types   .= 'i';
            return ($withWhere ? 'WHERE' : '') . " {$prefix}union_id = ?";
        }
        return $withWhere ? 'WHERE 1=1' : '';
    }

    public function setActiveStatus(int $id, int $isActive): bool
    {
        $stmt = $this->mysqli->prepare("UPDATE unions SET is_active = ? WHERE union_id = ?");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('ii', $isActive, $id);
        $ok = $stmt->execute();
        $stmt->close();

        return (bool)$ok;
    }
}
