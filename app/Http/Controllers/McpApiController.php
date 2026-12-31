<?php
/**
 * app/Http/Controllers/McpApiController.php
 *
 * Stateless JSON & signed-download endpoints for Model Context Protocol (MCP) servers.
 * Protected by Bearer token authentication (MCP_API_TOKEN) or HMAC signed URLs.
 */

global $mysqli, $twig, $router;

$mcpAppService = new ApplicationService($mysqli);
$mcpAppManager = $mcpAppService->getAppManager();
$mcpBirthService = new BirthService($mysqli);
$mcpGeoService = new GeoService($mysqli);

require_once __DIR__ . '/../../Services/McpOAuthService.php';
$mcpSigningSecret = getMcpSigningSecret();
if ($mcpSigningSecret === '') {
    // Fail early and visibly: no HMAC secret means no secure token operations
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'server_error', 'error_description' => 'MCP signing secret not configured.']);
    exit;
}
$mcpOAuthService = new McpOAuthService(new McpMysqliOAuthStore($mysqli), $mcpSigningSecret);

/**
 * Parse JSON request body or fallback to $_POST.
 */
$parseMcpPayload = function (): array {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
    }

    if (!empty($_POST)) {
        return $_POST;
    }

    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return [];
};

/**
 * Resolve the public base URL for building signed certificate download links.
 */
$resolveMcpBaseUrl = function (): string {
    $configured = getMcpEnvValue('APP_URL');
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    // Fallback: use HTTP_HOST but only if it looks like our expected domain (defense in depth)
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host !== '' && preg_match('/^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $host)) {
        $forwardedProto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $isHttps = $forwardedProto === 'https'
            || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
        $scheme = $isHttps ? 'https' : 'http';
        return $scheme . '://' . $host;
    }

    return 'http://localhost';
};

/**
 * Birth-form office/address option data, mirroring the frontend sources:
 * geo_location cascade (district/upazila/union office) via GeoService::getGeoData
 * and permanent-address autocomplete via BirthApplicationModel::searchAddresses.
 */
$birthOfficeAddressOptions = function ($geoOrder, int $parentGeoId, string $query) use ($mcpGeoService, $mcpBirthService): array {
    $parentGeoId = max(0, $parentGeoId);
    $geo = [];
    if ($geoOrder !== null) {
        if (!(is_int($geoOrder) || (is_string($geoOrder) && preg_match('/^-?\d+$/', trim($geoOrder))))) {
            throw new \InvalidArgumentException('geo_order must be 1 (district), 2 (upazila) or 3 (union).');
        }
        $geoOrder = (int)$geoOrder;
        if (!in_array($geoOrder, [1, 2, 3], true)) {
            throw new \InvalidArgumentException('geo_order must be 1 (district), 2 (upazila) or 3 (union).');
        }
        if ($geoOrder >= 2 && $parentGeoId <= 0) {
            throw new \InvalidArgumentException('parent_geo_id is required for geo_order 2 and 3.');
        }
        $geo = $mcpGeoService->getGeoData($geoOrder, $parentGeoId);
    }
    $query = trim($query);
    $addresses = [];
    if (strlen($query) >= 2) {
        $addresses = $mcpBirthService->getModel()->searchAddresses($query);
    }
    return [
        'geo_order' => $geoOrder,
        'parent_geo_id' => $parentGeoId,
        'geo' => $geo,
        'address_query' => $query,
        'addresses' => $addresses,
        'countries' => [
            ['country_en' => 'Bangladesh', 'country_bn' => 'বাংলাদেশ'],
            ['country_en' => 'India', 'country_bn' => 'ভারত'],
            ['country_en' => 'Pakistan', 'country_bn' => 'পাকিস্তান'],
            ['country_en' => 'Nepal', 'country_bn' => 'নেপাল'],
        ],
    ];
};

// ================================================================
// 1. MCP HEALTH CHECK
// ================================================================
$router->get('/api/mcp/health', function () {
    requireMcpAuth(null, true);
    respondSuccess('MCP API is ready.', [
        'service' => 'CashLessUnionSoft MCP API',
        'timestamp' => date('c'),
    ]);
});


// ================================================================
// BIRTH REGISTRATION RECORDS (same BirthService used by the frontend)
// ================================================================
$router->get('/api/mcp/births', function () use ($mcpBirthService) {
    requireMcpAuth(null, true);
    $search = trim(sanitize_input((string)($_GET['search'] ?? '')));
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $records = $mcpBirthService->formatBirthList($search, $limit, $offset);
    respondSuccess('Birth records retrieved.', [
        'count' => count($records),
        'limit' => $limit,
        'offset' => $offset,
        'records' => $records,
    ]);
});

$router->get('/api/mcp/births/details', function () use ($mcpBirthService) {
    requireMcpAuth(null, true);
    $id = (int)($_GET['id'] ?? 0);
    $record = $mcpBirthService->getBirthDetails($id);
    if (!$record) {
        respondError('Birth record not found.', 404);
    }
    respondSuccess('Birth record retrieved.', ['record' => $record]);
});

$router->get('/api/mcp/births/office-address-options', function () use ($birthOfficeAddressOptions) {
    requireMcpAuth(null, true);
    $geoOrder = isset($_GET['geo_order']) && $_GET['geo_order'] !== '' ? $_GET['geo_order'] : null;
    $parentGeoId = (int)($_GET['parent_geo_id'] ?? 0);
    $query = trim((string)($_GET['q'] ?? ''));
    try {
        $data = $birthOfficeAddressOptions($geoOrder, $parentGeoId, $query);
    } catch (\InvalidArgumentException $e) {
        respondError($e->getMessage(), 422);
    }
    respondSuccess('Birth office and address options retrieved.', $data);
});

$router->get('/api/mcp/births/pdf-link', function () use ($mcpBirthService, $resolveMcpBaseUrl) {
    requireMcpAuth(null, true);
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0 || !$mcpBirthService->getBirthDetails($id)) {
        respondError('Birth record not found.', 404);
    }

    $configuredTtl = (int)getMcpEnvValue('MCP_DOWNLOAD_TTL', '900');
    $ttl = max(60, min(3600, $configuredTtl > 0 ? $configuredTtl : 900));
    $downloadUrl = buildSignedBirthPdfUrl($resolveMcpBaseUrl(), $id, $ttl);
    if ($downloadUrl === '') {
        respondError('Signed birth PDF link could not be generated.', 500);
    }

    respondSuccess('Signed birth PDF download link generated.', [
        'birth_record_id' => $id,
        'expires_in' => $ttl,
        'download_url' => $downloadUrl,
    ]);
});

$router->get('/api/mcp/births/pdf/{id}', function ($id = null) use ($mcpBirthService) {
    $birthId = (int)$id;
    $expiresAt = (int)($_GET['expires'] ?? 0);
    $token = (string)($_GET['token'] ?? '');

    if (!verifySignedBirthPdfToken($birthId, $expiresAt, $token)) {
        respondError('Invalid or expired birth PDF download link.', 403);
    }
    if (!$mcpBirthService->getBirthDetails($birthId)) {
        respondError('Birth record not found.', 404);
    }

    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    $mcpBirthService->generateBirthPdf($birthId, 'D');
});

$router->post('/api/mcp/births/create', function () use ($mcpBirthService, $parseMcpPayload) {
    requireMcpAuth(null, true);
    $payload = $parseMcpPayload();
    unset($payload['id'], $payload['verify_key'], $payload['verify_link']);
    if (empty($payload['name_bn']) || empty($payload['birth_date'])) {
        respondError('name_bn and birth_date are required.', 422);
    }
    try {
        $result = $mcpBirthService->saveBirth($payload);
        respondSuccess('Birth record created.', [
            'id' => $result['id'],
            'pdf_path' => $result['pdf_url'],
            'message' => $result['alert']['message'] ?? 'Birth record created.',
        ], 201);
    } catch (\InvalidArgumentException $e) {
        respondError($e->getMessage(), 422);
    } catch (\Throwable $e) {
        error_log('MCP birth create failed: ' . get_class($e));
        respondError('Birth record could not be created.', 500);
    }
});

$router->post('/api/mcp/births/update', function () use ($mcpBirthService, $parseMcpPayload) {
    requireMcpAuth(null, true);
    $payload = $parseMcpPayload();
    $id = (int)($payload['id'] ?? 0);
    if ($id <= 0) {
        respondError('A valid birth record id is required.', 400);
    }
    if (!$mcpBirthService->getBirthDetails($id)) {
        respondError('Birth record not found.', 404);
    }
    if (empty($payload['name_bn']) || empty($payload['birth_date'])) {
        respondError('name_bn and birth_date are required.', 422);
    }
    unset($payload['verify_key'], $payload['verify_link']);
    // Preserve internal BDRIS verification fields; they are not MCP-editable.
    $existing = $mcpBirthService->getModel()->getById($id);
    $payload['verify_key'] = $existing['verify_key'] ?? '';
    $payload['verify_link'] = $existing['verify_link'] ?? '';
    try {
        $result = $mcpBirthService->saveBirth($payload);
        respondSuccess('Birth record updated.', [
            'id' => $result['id'],
            'pdf_path' => $result['pdf_url'],
            'message' => $result['alert']['message'] ?? 'Birth record updated.',
        ]);
    } catch (\InvalidArgumentException $e) {
        respondError($e->getMessage(), 422);
    } catch (\Throwable $e) {
        error_log('MCP birth update failed: ' . get_class($e));
        respondError('Birth record could not be updated.', 500);
    }
});

$router->post('/api/mcp/births/delete', function () use ($mcpBirthService, $parseMcpPayload) {
    requireMcpAuth(null, true);
    $payload = $parseMcpPayload();
    $id = (int)($payload['id'] ?? 0);
    if ($id <= 0 || ($payload['confirmation'] ?? '') !== 'DELETE') {
        respondError('A valid id and confirmation="DELETE" are required.', 400);
    }
    if (!$mcpBirthService->getBirthDetails($id)) {
        respondError('Birth record not found.', 404);
    }
    try {
        $result = $mcpBirthService->deleteBirth($id);
        respondSuccess('Birth record deleted.', ['id' => $id, 'message' => $result['alert']['message']]);
    } catch (\Throwable $e) {
        error_log('MCP birth delete failed: ' . get_class($e));
        respondError('Birth record could not be deleted.', 404);
    }
});

// ================================================================
// 2. LIST CERTIFICATE TYPES
// ================================================================
$router->get('/api/mcp/certificate-types', function () use ($mcpAppManager) {
    requireMcpAuth(null, true);

    $unionId = isset($_GET['union_id']) && $_GET['union_id'] !== '' ? (int)$_GET['union_id'] : null;
    $types = $mcpAppManager->CertificateTypeLists($unionId);

    respondSuccess('Certificate types retrieved.', [
        'count' => count($types),
        'types' => $types,
    ]);
});

// ================================================================
// 3. SUBMIT NEW APPLICATION
// ================================================================
$router->post('/api/mcp/applications/{certificate_type}/apply', function ($certificate_type = null) use ($mcpAppService, $parseMcpPayload) {
    requireMcpAuth(null, true);

    $certificateType = sanitize_input($certificate_type ?: 'application');
    $payload = $parseMcpPayload();

    if (empty($payload)) {
        respondError('Application payload is required.', 400);
    }

    $missing = [];
    if (empty($payload['union_code'])) {
        $missing[] = 'union_code';
    }
    if (empty($payload['name_bn']) && empty($payload['name_en'])) {
        $missing[] = 'name_bn or name_en';
    }
    if (!empty($missing)) {
        respondError('Missing required fields: ' . implode(', ', $missing), 422, [
            'missing_fields' => $missing,
        ]);
    }

    $result = $mcpAppService->submitApplication($payload, $_FILES ?? [], $certificateType);

    if (($result['status'] ?? '') !== 'success') {
        respondError($result['message'] ?? 'Application submission failed.', 422, $result);
    }

    respondSuccess($result['message'] ?? 'Application submitted successfully.', $result, 201);
});

// ================================================================
// 4. CHECK APPLICATION STATUS
// ================================================================
$router->get('/api/mcp/applications/status', function () use ($mcpAppService, $mcpAppManager) {
    requireMcpAuth(null, true);

    $applicationId = sanitize_input($_GET['application_id'] ?? '');
    $sonodNumber = sanitize_input($_GET['sonod_number'] ?? '');
    $certificateType = sanitize_input($_GET['certificate_type'] ?? '');
    $unionId = isset($_GET['union_id']) && $_GET['union_id'] !== '' ? (int)$_GET['union_id'] : null;
    $identifier = sanitize_input($_GET['identifier'] ?? '');

    if ($applicationId === '' && $sonodNumber === '' && $identifier === '') {
        respondError('Provide application_id, sonod_number, or identifier.', 400);
    }

    $application = null;
    if ($applicationId !== '') {
        $application = $mcpAppService->getApplicationById($applicationId, $unionId);
    } elseif ($sonodNumber !== '') {
        $application = $mcpAppService->getApplicationBySonodNumber($sonodNumber, $certificateType !== '' ? $certificateType : null);
    } else {
        $list = $mcpAppManager->fetchAllApplications(
            $unionId,
            1,
            $identifier,
            5,
            'apply_date',
            'DESC',
            $certificateType !== '' ? $certificateType : null
        );
        if (!empty($list['applications'][0])) {
            $application = $list['applications'][0];
        }
    }

    if (!$application) {
        respondError('No application found matching the provided criteria.', 404);
    }

    respondSuccess('Application status retrieved.', [
        'application_id'   => $application['application_id'] ?? null,
        'applicant_id'     => $application['applicant_id'] ?? null,
        'sonod_number'     => $application['sonod_number'] ?? null,
        'certificate_type' => $application['certificate_type'] ?? null,
        'status'           => $application['status'] ?? null,
        'applicant_name'   => $application['applicant_name'] ?? ($application['name_bn'] ?? ($application['name_en'] ?? null)),
        'union_id'         => $application['union_id'] ?? null,
        'apply_date'       => $application['apply_date'] ?? ($application['created_at'] ?? null),
        'is_approved'      => !empty($application['sonod_number']),
    ]);
});

// ================================================================
// 5. GENERATE SIGNED CERTIFICATE DOWNLOAD LINK
// ================================================================
$router->get('/api/mcp/certificates/download-link', function () use ($mcpAppService, $resolveMcpBaseUrl) {
    requireMcpAuth(null, true);

    $applicationId = sanitize_input($_GET['application_id'] ?? '');
    $sonodNumber = sanitize_input($_GET['sonod_number'] ?? '');
    $certificateType = sanitize_input($_GET['certificate_type'] ?? '');
    $lang = strtolower(sanitize_input($_GET['lang'] ?? 'bangla'));

    if (!in_array($lang, ['bangla', 'english'], true)) {
        respondError('Invalid language. Use "bangla" or "english".', 400);
    }

    $application = null;
    if ($applicationId !== '') {
        $application = $mcpAppService->getApplicationById($applicationId);
    } elseif ($sonodNumber !== '') {
        $application = $mcpAppService->getApplicationBySonodNumber(
            $sonodNumber,
            $certificateType !== '' ? $certificateType : null
        );
    } else {
        respondError('Provide application_id or sonod_number.', 400);
    }

    if (!$application) {
        respondError('Application not found.', 404);
    }

    $resolvedSonodNumber = (string)($application['sonod_number'] ?? '');
    $resolvedCertType = (string)($application['certificate_type'] ?? $certificateType);

    if ($resolvedSonodNumber === '' || $resolvedCertType === '') {
        respondError('Certificate is not ready for download (sonod_number has not been issued yet).', 409, [
            'application_id' => $application['application_id'] ?? null,
            'status'         => $application['status'] ?? null,
        ]);
    }

    $ttl = (int)getMcpEnvValue('MCP_DOWNLOAD_TTL', '900');
    if ($ttl < 60) {
        $ttl = 900;
    }

    $downloadUrl = buildSignedCertificateUrl(
        $resolveMcpBaseUrl(),
        $resolvedCertType,
        $resolvedSonodNumber,
        $lang,
        $ttl
    );

    respondSuccess('Signed certificate download link generated.', [
        'application_id'   => $application['application_id'] ?? null,
        'sonod_number'     => $resolvedSonodNumber,
        'certificate_type' => $resolvedCertType,
        'language'         => $lang,
        'expires_in'       => $ttl,
        'download_url'     => $downloadUrl,
    ]);
});

// ================================================================
// 6. DOWNLOAD SIGNED CERTIFICATE PDF
// ================================================================
$router->get('/api/mcp/certificates/download/{certificate_type}/{lang}/{sonod_number}', function (
    $certificate_type = null,
    $lang = null,
    $sonod_number = null
) use ($twig, $mcpAppService) {
    $certificateType = sanitize_input((string)$certificate_type);
    $language = strtolower(sanitize_input((string)$lang));
    $sonodNumber = sanitize_input((string)$sonod_number);
    $expiresAt = (int)($_GET['expires'] ?? 0);
    $token = (string)($_GET['token'] ?? '');

    if ($certificateType === '' || $sonodNumber === '' || !in_array($language, ['bangla', 'english'], true)) {
        respondError('Invalid certificate download parameters.', 400);
    }

    if (!verifySignedCertificateToken($certificateType, $sonodNumber, $language, $expiresAt, $token)) {
        respondError('Invalid or expired certificate download link.', 403);
    }

    $application = $mcpAppService->getApplicationBySonodNumber($sonodNumber, $certificateType);
    if (!$application) {
        respondError('Certificate not found.', 404);
    }

    $union = !empty($application['union_id']) ? $mcpAppService->getUnionById((int)$application['union_id']) : null;
    $template = $mcpAppService->resolveTemplate(
        'applications/certificate/' . $language,
        $application['certificate_type'] ?? $certificateType
    );

    $viewData = $mcpAppService->buildCertificateViewData($application, $union, [
        'title'            => 'আবেদন সনদ',
        'header_title'     => 'আবেদন সনদ',
        'certificate_type' => $application['certificate_type'] ?? $certificateType,
    ]);

    $htmlContent = $twig->render($template, $viewData);
    $suffix = $language === 'english' ? 'en' : 'bn';
    $filename = ($application['certificate_type'] ?? $certificateType) . '_' . $application['sonod_number'] . '_' . $suffix;
    $mcpAppService->makeCertificatePdf($htmlContent, $filename, 'D');
    // Ensure PDF is sent with correct headers and no further output
    exit;
});

// ================================================================
// 5B. LIST / SEARCH UNIONS
// ================================================================
$normalizeMcpUnionRow = static function (array $row): array {
    return [
        'union_id' => isset($row['union_id']) ? (int)$row['union_id'] : null,
        'union_code' => $row['union_code'] ?? null,
        'union_name_bn' => $row['union_name_bn'] ?? null,
        'union_name_en' => $row['union_name_en'] ?? null,
        'upazila_name_bn' => $row['upazila_name_bn'] ?? null,
        'upazila_name_en' => $row['upazila_name_en'] ?? null,
        'district_name_bn' => $row['district_name_bn'] ?? null,
        'district_name_en' => $row['district_name_en'] ?? null,
        'division_name_bn' => $row['division_name_bn'] ?? null,
        'division_name_en' => $row['division_name_en'] ?? null,
        'ward_count' => isset($row['ward_count']) ? (int)$row['ward_count'] : null,
        'is_active' => isset($row['is_active']) ? (int)$row['is_active'] : null,
    ];
};

$mcpListUnions = static function (array $args) use ($mysqli, $normalizeMcpUnionRow): array {
    $model = new UnionModel($mysqli);
    $search = trim((string)($args['search'] ?? ''));
    $district = trim((string)($args['district'] ?? ''));
    $upazila = trim((string)($args['upazila'] ?? ''));
    $unionCode = trim((string)($args['union_code'] ?? ''));
    $status = isset($args['status']) ? (string)$args['status'] : '';
    $page = max(1, (int)($args['page'] ?? 1));
    $limit = (int)($args['limit'] ?? 10);
    if ($limit <= 0) $limit = 10;
    $limit = min(50, $limit);

    $filters = [];
    if ($district !== '') $filters['district'] = $district;
    if ($upazila !== '') $filters['upazila'] = $upazila;
    if ($status === '0' || $status === '1') $filters['status'] = $status;

    // union_code is not a first-class filter in UnionModel; fold into search when no search given.
    $effectiveSearch = $search;
    if ($effectiveSearch === '' && $unionCode !== '') {
        $effectiveSearch = $unionCode;
    }

    $result = $model->fetchAllUnions($effectiveSearch, 'union_name_en', 'ASC', $page, $limit, $filters);
    $rows = is_array($result['data'] ?? null) ? $result['data'] : [];

    // If union_code was provided alongside other search/filters, enforce a loose match.
    if ($unionCode !== '') {
        $needle = strtolower($unionCode);
        $rows = array_values(array_filter($rows, static function ($row) use ($needle) {
            return str_contains(strtolower((string)($row['union_code'] ?? '')), $needle);
        }));
    }

    return [
        'count' => count($rows),
        'total' => (int)($result['total'] ?? count($rows)),
        'page' => $page,
        'limit' => $limit,
        'unions' => array_map($normalizeMcpUnionRow, $rows),
    ];
};

$mcpResolveUnionFromAddress = static function (array $args) use ($mysqli, $normalizeMcpUnionRow): array {
    $district = trim((string)($args['district'] ?? ''));
    $upazila = trim((string)($args['upazila'] ?? ''));
    $unionName = trim((string)($args['union_name'] ?? ''));
    $unionCode = trim((string)($args['union_code'] ?? ''));
    $postOffice = trim((string)($args['post_office'] ?? ''));
    $village = trim((string)($args['village'] ?? ''));
    $wardNo = trim((string)($args['ward_no'] ?? ''));
    $limit = (int)($args['limit'] ?? 10);
    if ($limit <= 0) $limit = 10;
    $limit = min(20, $limit);

    if ($district === '' && $upazila === '' && $unionName === '' && $unionCode === '' && $postOffice === '') {
        throw new InvalidArgumentException('Provide at least one of: district, upazila, union_name, union_code, post_office.');
    }

    $matches = [];
    $seen = [];

    $addRows = static function (array $rows, string $matchBy) use (&$matches, &$seen, $limit, $normalizeMcpUnionRow) {
        foreach ($rows as $row) {
            $id = (int)($row['union_id'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) continue;
            $seen[$id] = true;
            $normalized = $normalizeMcpUnionRow($row);
            $normalized['match_by'] = $matchBy;
            $matches[] = $normalized;
            if (count($matches) >= $limit) return;
        }
    };

    // 1) Exact union_code
    if ($unionCode !== '' && count($matches) < $limit) {
        $stmt = $mysqli->prepare("SELECT * FROM unions WHERE union_code = ? LIMIT ?");
        $lim = $limit;
        $stmt->bind_param('si', $unionCode, $lim);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $addRows($rows, 'union_code');
    }

    // 2) Post office -> union name (then resolve union)
    if ($postOffice !== '' && count($matches) < $limit) {
        $stmt = $mysqli->prepare("SELECT union_name, upazila_name, en_name, bn_name, post_code FROM post_offices WHERE LOWER(TRIM(en_name)) = LOWER(TRIM(?)) OR bn_name = ? OR LOWER(TRIM(union_name)) = LOWER(TRIM(?)) LIMIT 10");
        $stmt->bind_param('sss', $postOffice, $postOffice, $postOffice);
        $stmt->execute();
        $poRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($poRows as $po) {
            $poUnion = trim((string)($po['union_name'] ?? ''));
            $poUpazila = trim((string)($po['upazila_name'] ?? ''));
            if ($poUnion === '') continue;
            $sql = "SELECT * FROM unions WHERE (LOWER(TRIM(union_name_en)) = LOWER(TRIM(?)) OR union_name_bn = ?) ";
            $params = [$poUnion, $poUnion];
            $types = 'ss';
            if ($poUpazila !== '') { $sql .= " AND (LOWER(TRIM(upazila_name_en)) = LOWER(TRIM(?)) OR upazila_name_bn = ?)"; $params[] = $poUpazila; $params[] = $poUpazila; $types .= 'ss'; }
            $sql .= " LIMIT 10";
            $stmt2 = $mysqli->prepare($sql);
            $stmt2->bind_param($types, ...$params);
            $stmt2->execute();
            $rows = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt2->close();
            $addRows($rows, 'post_office');
            if (count($matches) >= $limit) break;
        }
    }

    // 3) Union name + upazila/district
    if ($unionName !== '' && count($matches) < $limit) {
        $sql = "SELECT * FROM unions WHERE (LOWER(TRIM(union_name_en)) LIKE LOWER(?) OR union_name_bn LIKE ? OR LOWER(TRIM(union_code)) = LOWER(TRIM(?)))";
        $like = '%' . $unionName . '%';
        $params = [$like, $like, $unionName];
        $types = 'sss';
        if ($upazila !== '') { $sql .= " AND (LOWER(TRIM(upazila_name_en)) LIKE LOWER(?) OR upazila_name_bn LIKE ?)"; $params[] = '%' . $upazila . '%'; $params[] = '%' . $upazila . '%'; $types .= 'ss'; }
        if ($district !== '') { $sql .= " AND (LOWER(TRIM(district_name_en)) LIKE LOWER(?) OR district_name_bn LIKE ?)"; $params[] = '%' . $district . '%'; $params[] = '%' . $district . '%'; $types .= 'ss'; }
        $sql .= " ORDER BY union_name_en ASC LIMIT ?";
        $params[] = $limit;
        $types .= 'i';
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $addRows($rows, 'union_name');
    }

    // 4) District + upazila only (list unions in area)
    if (($district !== '' || $upazila !== '') && count($matches) < $limit) {
        $sql = "SELECT * FROM unions WHERE 1=1";
        $params = [];
        $types = '';
        if ($upazila !== '') { $sql .= " AND (LOWER(TRIM(upazila_name_en)) LIKE LOWER(?) OR upazila_name_bn LIKE ?)"; $params[] = '%' . $upazila . '%'; $params[] = '%' . $upazila . '%'; $types .= 'ss'; }
        if ($district !== '') { $sql .= " AND (LOWER(TRIM(district_name_en)) LIKE LOWER(?) OR district_name_bn LIKE ?)"; $params[] = '%' . $district . '%'; $params[] = '%' . $district . '%'; $types .= 'ss'; }
        $sql .= " ORDER BY union_name_en ASC LIMIT ?";
        $params[] = $limit;
        $types .= 'i';
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $addRows($rows, 'district_upazila');
    }

    $suggestions = array_map(static function (array $m): array {
        $bn = (string)($m['union_name_bn'] ?? '');
        $en = (string)($m['union_name_en'] ?? '');
        $code = (string)($m['union_code'] ?? '');
        $up = (string)($m['upazila_name_bn'] ?? $m['upazila_name_en'] ?? '');
        $dist = (string)($m['district_name_bn'] ?? $m['district_name_en'] ?? '');
        $label = trim($bn !== '' ? $bn : $en);
        $area = trim(implode(', ', array_filter([$up, $dist])));
        return [
            'label' => $label . ($area !== '' ? " ({$area})" : '') . ($code !== '' ? " - {$code}" : ''),
            'union_id' => $m['union_id'] ?? null,
            'union_code' => $code,
            'union_name_bn' => $bn,
            'union_name_en' => $en,
            'upazila' => $up,
            'district' => $dist,
            'match_by' => $m['match_by'] ?? null,
        ];
    }, $matches);

    return [
        'count' => count($matches),
        'query' => [
            'district' => $district,
            'upazila' => $upazila,
            'union_name' => $unionName,
            'union_code' => $unionCode,
            'post_office' => $postOffice,
            'village' => $village,
            'ward_no' => $wardNo,
        ],
        'matches' => $matches,
        'suggestions' => $suggestions,
        'selection_hint' => count($matches) > 1
            ? 'Multiple unions matched. Show these suggestions to the user and ask them to select the correct union before submitting.'
            : (count($matches) === 1 ? 'One union matched. Confirm with the user before submitting.' : 'No union matched. Ask user for more address details.'),
        'note' => ($village !== '' || $wardNo !== '') ? 'village/ward_no were accepted as hints but union resolution is based on district/upazila/union/post_office records.' : null,
    ];
};

$normalizeWarishMembersForSubmit = static function ($members): array {
    if (!is_array($members)) {
        throw new InvalidArgumentException('members must be an array.');
    }
    $post = [];
    $serials = [];
    $nameBns = [];
    $nameEns = [];
    $relations = [];
    $birthDates = [];
    $nids = [];
    $marital = [];
    $isDead = [];
    $percentages = [];
    $i = 0;
    foreach ($members as $m) {
        if (!is_array($m)) continue;
        $nameBn = trim((string)($m['name_bn'] ?? ''));
        $relation = trim((string)($m['relation'] ?? ''));
        if ($nameBn === '' || $relation === '') continue;
        $i++;
        $serials[] = isset($m['serial_no']) ? (int)$m['serial_no'] : $i;
        $nameBns[] = $nameBn;
        $nameEns[] = trim((string)($m['name_en'] ?? ''));
        $relations[] = $relation;
        $birthDates[] = trim((string)($m['birth_date'] ?? ''));
        $nids[] = trim((string)($m['nid'] ?? ''));
        $marital[] = trim((string)($m['marital_status'] ?? $m['marrage_state'] ?? ''));
        $alive = $m['is_alive'] ?? null;
        if (is_bool($alive)) {
            $isDead[] = $alive ? '0' : '1';
        } else {
            $rawDead = trim((string)($m['is_dead'] ?? ''));
            $isDead[] = $rawDead;
        }
        $percentages[] = isset($m['percentage']) ? (string)$m['percentage'] : '';
    }
    if (empty($nameBns)) {
        throw new InvalidArgumentException('At least one valid member with name_bn and relation is required.');
    }
    $post['serial_no'] = $serials;
    $post['warish_name_bn'] = $nameBns;
    $post['warish_name_en'] = $nameEns;
    $post['relation'] = $relations;
    $post['member_birth_date'] = $birthDates;
    $post['relation_nid'] = $nids;
    $post['marrage_state'] = $marital;
    $post['is_dead'] = $isDead;
    $post['percentage'] = $percentages;
    return $post;
};

$router->get('/api/mcp/unions', function () use ($mcpListUnions) {
    requireMcpAuth(null, true);
    $result = $mcpListUnions($_GET ?? []);
    respondSuccess('Unions retrieved.', $result);
});

$router->get('/api/mcp/unions/resolve', function () use ($mcpResolveUnionFromAddress) {
    requireMcpAuth(null, true);
    try {
        $result = $mcpResolveUnionFromAddress($_GET ?? []);
        respondSuccess('Union resolution completed.', $result);
    } catch (InvalidArgumentException $e) {
        respondError($e->getMessage(), 400);
    }
});

$router->post('/api/mcp/applications/warish/apply', function () use ($mcpAppService, $parseMcpPayload, $normalizeWarishMembersForSubmit) {
    requireMcpAuth(null, true);
    $payload = $parseMcpPayload();
    if (empty($payload)) {
        respondError('Application payload is required.', 400);
    }
    $missing = [];
    if (empty($payload['union_code'])) $missing[] = 'union_code';
    if (empty($payload['name_bn']) && empty($payload['name_en'])) $missing[] = 'name_bn or name_en';
    if (empty($payload['members']) || !is_array($payload['members'])) $missing[] = 'members[]';
    if (!empty($missing)) {
        respondError('Missing required fields: ' . implode(', ', $missing), 422, ['missing_fields' => $missing]);
    }

    try {
        $memberPost = $normalizeWarishMembersForSubmit($payload['members']);
    } catch (InvalidArgumentException $e) {
        respondError($e->getMessage(), 422);
    }

    $post = $payload;
    unset($post['members']);
    // Merge member arrays into top-level post keys expected by ApplicationService::insertApplicationMembers()
    foreach ($memberPost as $k => $v) {
        $post[$k] = $v;
    }

    $result = $mcpAppService->submitApplication($post, [], 'warish');
    if (($result['status'] ?? '') !== 'success') {
        respondError($result['message'] ?? 'Warish application submission failed.', 422, $result);
    }
    respondSuccess($result['message'] ?? 'Warish application submitted successfully.', $result, 201);
});

$router->get('/api/mcp/applications/details', function () use ($mcpAppService) {
    requireMcpAuth(null, true);
    $applicationId = sanitize_input($_GET['application_id'] ?? '');
    $sonodNumber = sanitize_input($_GET['sonod_number'] ?? '');
    $certificateType = sanitize_input($_GET['certificate_type'] ?? '');
    $unionId = isset($_GET['union_id']) && $_GET['union_id'] !== '' ? (int)$_GET['union_id'] : null;

    if ($applicationId === '' && $sonodNumber === '') {
        respondError('Provide application_id or sonod_number.', 400);
    }

    $application = null;
    if ($applicationId !== '') {
        $application = $mcpAppService->getApplicationById($applicationId, $unionId);
    } else {
        $application = $mcpAppService->getApplicationBySonodNumber($sonodNumber, $certificateType !== '' ? $certificateType : null);
    }

    if (!$application) {
        respondError('Application not found.', 404);
    }

    $application = $mcpAppService->prepareApplicationData($application);
    respondSuccess('Application details retrieved.', ['application' => $application]);
});

$router->get('/api/mcp/applications/search', function () use ($mcpAppManager) {
    requireMcpAuth(null, true);
    $identifier = trim((string)($_GET['identifier'] ?? ''));
    $certificateType = sanitize_input($_GET['certificate_type'] ?? '');
    $unionId = isset($_GET['union_id']) && $_GET['union_id'] !== '' ? (int)$_GET['union_id'] : null;
    $status = sanitize_input($_GET['status'] ?? '');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? 10);
    if ($limit <= 0) $limit = 10;
    $limit = min(50, $limit);

    if ($identifier === '') {
        respondError('identifier is required.', 400);
    }

    // Use existing list/search capability; fetchAllApplications handles name/id/phone-like fields and pagination.
    $list = $mcpAppManager->fetchAllApplications(
        $unionId,
        $page,
        $identifier,
        $limit,
        'apply_date',
        'DESC',
        $certificateType !== '' ? $certificateType : null,
        $status !== '' ? $status : null
    );

    $apps = is_array($list['data'] ?? null) ? $list['data'] : (is_array($list['applications'] ?? null) ? $list['applications'] : []);
    $normalized = array_map(static function ($a) {
        return [
            'application_id' => $a['application_id'] ?? null,
            'applicant_id' => $a['applicant_id'] ?? null,
            'sonod_number' => $a['sonod_number'] ?? null,
            'certificate_type' => $a['certificate_type'] ?? null,
            'certificate_type_bn' => $a['certificate_type_bn'] ?? null,
            'status' => $a['status'] ?? null,
            'applicant_name' => $a['applicant_name'] ?? ($a['name_bn'] ?? ($a['name_en'] ?? null)),
            'applicant_phone' => $a['applicant_phone'] ?? ($a['phone'] ?? null),
            'union_id' => $a['union_id'] ?? null,
            'apply_date' => $a['apply_date'] ?? ($a['created_at'] ?? null),
        ];
    }, $apps);

    respondSuccess('Applications retrieved.', [
        'count' => count($normalized),
        'total' => (int)($list['total_records'] ?? $list['total'] ?? count($normalized)),
        'page' => $page,
        'limit' => $limit,
        'applications' => $normalized,
    ]);
});

// ================================================================
// 7. PURE PHP STATELESS MCP ENDPOINT (/mcp) FOR SHARED HOSTING
// ================================================================
$mcpToolExecutor = function (string $toolName, array $args) use ($mcpAppService, $mcpAppManager, $mcpBirthService, $birthOfficeAddressOptions, $resolveMcpBaseUrl, $mcpListUnions, $mcpResolveUnionFromAddress, $normalizeWarishMembersForSubmit, $mysqli, $normalizeMcpUnionRow): array {
    switch ($toolName) {
        case 'mcp_health_status':
            $dbOk = false;
            $dbError = null;
            try {
                $res = $mysqli->query('SELECT 1');
                $dbOk = $res !== false;
                if ($res instanceof mysqli_result) { $res->free(); }
            } catch (\Throwable $e) {
                $dbError = $e->getMessage();
            }
            $tools = function_exists('mcpToolDefinitions') ? mcpToolDefinitions() : [];
            return [
                'status' => $dbOk ? 'ok' : 'degraded',
                'service' => 'cashless-union-mcp',
                'time_utc' => gmdate('c'),
                'db_connected' => $dbOk,
                'db_error' => $dbOk ? null : 'DB check failed',
                'tools_count' => is_array($tools) ? count($tools) : null,
                'auth_mode' => (!empty($_SESSION['user_id']) ? 'session' : 'token'),
            ];

        case 'list_unions_with_addresses':
            $unions = $mcpAppService->getUnionDirectory();
            return ['count' => count($unions), 'unions' => $unions];

        case 'get_geo_addresses':
            $areas = $mcpAppService->getGeoAreas();
            return ['count' => count($areas), 'areas' => $areas];

        case 'list_addresses':
            $addresses = $mcpAppService->getAllAddresses();
            return ['count' => count($addresses), 'addresses' => $addresses];

        case 'get_fee_info':
            $feeName = trim((string)($args['fee_name'] ?? ''));
            if ($feeName !== '') {
                $stmt = $mysqli->prepare("SELECT fee_name, fee_value FROM fee_manage WHERE fee_name = ? LIMIT 1");
                if (!$stmt) throw new RuntimeException('Failed to query fee.');
                $stmt->bind_param('s', $feeName);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$row) throw new RuntimeException('Fee not found: ' . $feeName);
                return ['fee' => $row];
            }
            $res = $mysqli->query("SELECT fee_name, fee_value FROM fee_manage ORDER BY fee_name ASC LIMIT 200");
            if (!$res) throw new RuntimeException('Failed to list fees.');
            $rows = $res->fetch_all(MYSQLI_ASSOC);
            $res->free();
            return ['count' => count($rows), 'fees' => $rows];

        case 'get_certificate_types':
            $unionId = isset($args['union_id']) && $args['union_id'] !== '' ? (int)$args['union_id'] : null;
            $types = $mcpAppManager->CertificateTypeLists($unionId);
            return ['count' => count($types), 'types' => $types];

        case 'list_birth_records': {
            $search = sanitize_input((string)($args['search'] ?? ''));
            $limit = max(1, min(100, (int)($args['limit'] ?? 50)));
            $offset = max(0, (int)($args['offset'] ?? 0));
            $records = $mcpBirthService->formatBirthList($search, $limit, $offset);
            return ['count' => count($records), 'limit' => $limit, 'offset' => $offset, 'records' => $records];
        }

        case 'get_birth_record': {
            $id = (int)($args['id'] ?? 0);
            $record = $mcpBirthService->getBirthDetails($id);
            if (!$record) throw new RuntimeException('Birth record not found.');
            return ['record' => $record];
        }

        case 'get_birth_pdf_download_link': {
            $id = (int)($args['id'] ?? 0);
            if ($id <= 0 || !$mcpBirthService->getBirthDetails($id)) {
                throw new RuntimeException('Birth record not found.');
            }
            $configuredTtl = (int)getMcpEnvValue('MCP_DOWNLOAD_TTL', '900');
            $ttl = max(60, min(3600, $configuredTtl > 0 ? $configuredTtl : 900));
            $url = buildSignedBirthPdfUrl($resolveMcpBaseUrl(), $id, $ttl);
            if ($url === '') throw new RuntimeException('Signed birth PDF link could not be generated.');
            return [
                'birth_record_id' => $id,
                'expires_in' => $ttl,
                'download_url' => $url,
            ];
        }

        case 'get_birth_office_address_options': {
            $geoOrder = isset($args['geo_order']) && $args['geo_order'] !== '' && $args['geo_order'] !== null ? $args['geo_order'] : null;
            $parentGeoId = (int)($args['parent_geo_id'] ?? 0);
            $query = trim((string)($args['q'] ?? ''));
            return $birthOfficeAddressOptions($geoOrder, $parentGeoId, $query);
        }

        case 'create_birth_record': {
            $record = is_array($args['record'] ?? null) ? $args['record'] : [];
            if (empty($record['name_bn']) || empty($record['birth_date'])) {
                throw new InvalidArgumentException('record.name_bn and record.birth_date are required.');
            }
            unset($record['verify_key'], $record['verify_link'], $record['id']);
            $result = $mcpBirthService->saveBirth($record);
            return ['status' => 'success', 'id' => $result['id'], 'pdf_path' => $result['pdf_url']];
        }

        case 'update_birth_record': {
            $id = (int)($args['id'] ?? 0);
            $record = is_array($args['record'] ?? null) ? $args['record'] : [];
            if ($id <= 0 || empty($record['name_bn']) || empty($record['birth_date'])) {
                throw new InvalidArgumentException('id, record.name_bn and record.birth_date are required.');
            }
            $existing = $mcpBirthService->getModel()->getById($id);
            if (!$existing) throw new RuntimeException('Birth record not found.');
            unset($record['verify_key'], $record['verify_link'], $record['id']);
            $record['id'] = $id;
            $record['verify_key'] = $existing['verify_key'] ?? '';
            $record['verify_link'] = $existing['verify_link'] ?? '';
            $result = $mcpBirthService->saveBirth($record);
            return ['status' => 'success', 'id' => $result['id'], 'pdf_path' => $result['pdf_url']];
        }

        case 'delete_birth_record': {
            $id = (int)($args['id'] ?? 0);
            if ($id <= 0 || ($args['confirmation'] ?? '') !== 'DELETE') {
                throw new InvalidArgumentException('id and confirmation="DELETE" are required.');
            }
            if (!$mcpBirthService->getBirthDetails($id)) throw new RuntimeException('Birth record not found.');
            return ['id' => $id] + $mcpBirthService->deleteBirth($id);
        }

        case 'submit_certificate_application':
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? 'application'));
            // Validate certificate_type against registered certificate types
            $validTypes = $mcpAppManager->CertificateTypeLists();
            $validSlugs = array_column($validTypes, 'certificate_type');
            if (!in_array($certificateType, $validSlugs, true)) {
                throw new \InvalidArgumentException('Invalid certificate_type: ' . $certificateType);
            }
            unset($args['certificate_type']);
            if (empty($args['union_code']) || (empty($args['name_bn']) && empty($args['name_en']))) {
                throw new \InvalidArgumentException('union_code and name_bn (or name_en) are required.');
            }

            // MCP-only normalization (do not alter shared web-form submission path).
            $postData = $args;
            $residentRaw = strtolower(trim((string)($postData['resident'] ?? '')));
            $residentMap = [
                'permanent' => 'permanent', 'temporary' => 'temporary',
                'স্থায়ী' => 'permanent', 'স্থায়ী' => 'permanent', 'permanent resident' => 'permanent',
                'অস্থায়ী' => 'temporary', 'অস্থায়ী' => 'temporary', '' => 'permanent',
            ];
            $postData['resident'] = $residentMap[$residentRaw] ?? 'permanent';

            $maritalRaw = strtolower(trim((string)($postData['marital_status'] ?? '')));
            $maritalMap = [
                'single' => 'Single', 'unmarried' => 'Single', 'অবিবাহিত' => 'Single',
                'married' => 'Married', 'বিবাহিত' => 'Married',
                'divorced' => 'Divorced', 'তালাকপ্রাপ্ত' => 'Divorced',
                'widowed' => 'Widowed', 'বিধবা' => 'Widowed', 'বিপত্নীক' => 'Widowed',
                'other' => 'Other', 'অন্যান্য' => 'Other', '' => 'Single',
            ];
            $postData['marital_status'] = $maritalMap[$maritalRaw] ?? 'Other';

            $result = $mcpAppService->submitApplication($postData, [], $certificateType);
            if (($result['status'] ?? '') !== 'success') {
                throw new \RuntimeException($result['message'] ?? 'Application submission failed.');
            }
            return $result;

        case 'check_application_status':
            $applicationId = sanitize_input((string)($args['application_id'] ?? ''));
            $sonodNumber = sanitize_input((string)($args['sonod_number'] ?? ''));
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? ''));
            $unionId = isset($args['union_id']) && $args['union_id'] !== '' ? (int)$args['union_id'] : null;
            $identifier = sanitize_input((string)($args['identifier'] ?? ''));

            if ($applicationId === '' && $sonodNumber === '' && $identifier === '') {
                throw new \InvalidArgumentException('Provide application_id, sonod_number, or identifier.');
            }

            $application = null;
            if ($applicationId !== '') {
                $application = $mcpAppService->getApplicationById($applicationId, $unionId);
            } elseif ($sonodNumber !== '') {
                $application = $mcpAppService->getApplicationBySonodNumber($sonodNumber, $certificateType !== '' ? $certificateType : null);
            } else {
                $list = $mcpAppManager->fetchAllApplications(
                    $unionId,
                    1,
                    $identifier,
                    5,
                    'apply_date',
                    'DESC',
                    $certificateType !== '' ? $certificateType : null
                );
                $application = $list['applications'][0] ?? null;
            }

            if (!$application) {
                throw new \RuntimeException('No application found matching the provided criteria.');
            }

            return [
                'application_id'   => $application['application_id'] ?? null,
                'applicant_id'     => $application['applicant_id'] ?? null,
                'sonod_number'     => $application['sonod_number'] ?? null,
                'certificate_type' => $application['certificate_type'] ?? null,
                'status'           => $application['status'] ?? null,
                'applicant_name'   => $application['applicant_name'] ?? ($application['name_bn'] ?? ($application['name_en'] ?? null)),
                'union_id'         => $application['union_id'] ?? null,
                'apply_date'       => $application['apply_date'] ?? ($application['created_at'] ?? null),
                'is_approved'      => !empty($application['sonod_number']),
            ];

        case 'get_application_pdf_link':
        case 'get_certificate_download_link':
            $applicationId = sanitize_input((string)($args['application_id'] ?? ''));
            $sonodNumber = sanitize_input((string)($args['sonod_number'] ?? ''));
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? ''));
            $lang = strtolower(sanitize_input((string)($args['lang'] ?? 'bangla')));

            if (!in_array($lang, ['bangla', 'english'], true)) {
                throw new \InvalidArgumentException('Invalid language. Use "bangla" or "english".');
            }

            $application = null;
            if ($applicationId !== '') {
                $application = $mcpAppService->getApplicationById($applicationId);
            } elseif ($sonodNumber !== '') {
                $application = $mcpAppService->getApplicationBySonodNumber($sonodNumber, $certificateType !== '' ? $certificateType : null);
            } else {
                throw new \InvalidArgumentException('Provide application_id or sonod_number.');
            }

            if (!$application) {
                throw new \RuntimeException('Application not found.');
            }

            $resolvedSonodNumber = (string)($application['sonod_number'] ?? '');
            $resolvedCertType = (string)($application['certificate_type'] ?? $certificateType);

            if ($resolvedSonodNumber === '' || $resolvedCertType === '') {
                throw new \RuntimeException('Certificate is not ready for download (sonod_number has not been issued yet).');
            }

            $ttl = max(60, (int)getMcpEnvValue('MCP_DOWNLOAD_TTL', '900'));
            return [
                'application_id'   => $application['application_id'] ?? null,
                'sonod_number'     => $resolvedSonodNumber,
                'certificate_type' => $resolvedCertType,
                'language'         => $lang,
                'expires_in'       => $ttl,
                'download_url'     => buildSignedCertificateUrl(
                    $resolveMcpBaseUrl(),
                    $resolvedCertType,
                    $resolvedSonodNumber,
                    $lang,
                    $ttl
                ),
            ];

        case 'list_unions':
            return $mcpListUnions($args);

        case 'resolve_union_from_address':
            return $mcpResolveUnionFromAddress($args);

        case 'submit_warish_application':
            $payload = $args;
            $members = $payload['members'] ?? null;
            if (empty($payload['union_code']) || (empty($payload['name_bn']) && empty($payload['name_en']))) {
                throw new \InvalidArgumentException('union_code and name_bn (or name_en) are required.');
            }
            if (empty($members) || !is_array($members)) {
                throw new \InvalidArgumentException('members[] is required for warish application.');
            }
            $memberPost = $normalizeWarishMembersForSubmit($members);
            unset($payload['members']);
            foreach ($memberPost as $k => $v) {
                $payload[$k] = $v;
            }
            // MCP-only normalization
            $residentRaw = strtolower(trim((string)($payload['resident'] ?? '')));
            $payload['resident'] = ['permanent'=>'permanent','temporary'=>'temporary','স্থায়ী'=>'permanent','স্থায়ী'=>'permanent','অস্থায়ী'=>'temporary','অস্থায়ী'=>'temporary',''=>'permanent'][$residentRaw] ?? 'permanent';
            $maritalRaw = strtolower(trim((string)($payload['marital_status'] ?? '')));
            $payload['marital_status'] = ['single'=>'Single','unmarried'=>'Single','অবিবাহিত'=>'Single','married'=>'Married','বিবাহিত'=>'Married','divorced'=>'Divorced','তালাকপ্রাপ্ত'=>'Divorced','widowed'=>'Widowed','বিধবা'=>'Widowed','বিপত্নীক'=>'Widowed','other'=>'Other','অন্যান্য'=>'Other',''=>'Single'][$maritalRaw] ?? 'Other';
            $result = $mcpAppService->submitApplication($payload, [], 'warish');
            if (($result['status'] ?? '') !== 'success') {
                throw new \RuntimeException($result['message'] ?? 'Warish application submission failed.');
            }
            return $result;

        case 'get_application_details':
            $applicationId = sanitize_input((string)($args['application_id'] ?? ''));
            $sonodNumber = sanitize_input((string)($args['sonod_number'] ?? ''));
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? ''));
            $unionId = isset($args['union_id']) && $args['union_id'] !== '' ? (int)$args['union_id'] : null;
            if ($applicationId === '' && $sonodNumber === '') {
                throw new \InvalidArgumentException('Provide application_id or sonod_number.');
            }
            $application = null;
            if ($applicationId !== '') {
                $application = $mcpAppService->getApplicationById($applicationId, $unionId);
            } else {
                $application = $mcpAppService->getApplicationBySonodNumber($sonodNumber, $certificateType !== '' ? $certificateType : null);
            }
            if (!$application) {
                throw new \RuntimeException('Application not found.');
            }
            return ['application' => $mcpAppService->prepareApplicationData($application)];

        case 'list_applications_by_phone_or_nid':
        case 'list_applications_by_identifier':
            $identifier = trim((string)($args['identifier'] ?? ''));
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? ''));
            $unionId = isset($args['union_id']) && $args['union_id'] !== '' ? (int)$args['union_id'] : null;
            $status = sanitize_input((string)($args['status'] ?? ''));
            $page = max(1, (int)($args['page'] ?? 1));
            $limit = (int)($args['limit'] ?? 10);
            if ($limit <= 0) $limit = 10;
            $limit = min(50, $limit);
            if ($identifier === '') {
                throw new \InvalidArgumentException('identifier is required.');
            }
            $list = $mcpAppManager->fetchAllApplications(
                $unionId,
                $page,
                $identifier,
                $limit,
                'apply_date',
                'DESC',
                $certificateType !== '' ? $certificateType : null,
                $status !== '' ? $status : null
            );
            $apps = is_array($list['data'] ?? null) ? $list['data'] : (is_array($list['applications'] ?? null) ? $list['applications'] : []);
            $normalized = array_map(static function ($a) {
                return [
                    'application_id' => $a['application_id'] ?? null,
                    'applicant_id' => $a['applicant_id'] ?? null,
                    'sonod_number' => $a['sonod_number'] ?? null,
                    'certificate_type' => $a['certificate_type'] ?? null,
                    'certificate_type_bn' => $a['certificate_type_bn'] ?? null,
                    'status' => $a['status'] ?? null,
                    'applicant_name' => $a['applicant_name'] ?? ($a['name_bn'] ?? ($a['name_en'] ?? null)),
                    'applicant_phone' => $a['applicant_phone'] ?? ($a['phone'] ?? null),
                    'union_id' => $a['union_id'] ?? null,
                    'apply_date' => $a['apply_date'] ?? ($a['created_at'] ?? null),
                ];
            }, $apps);
            return [
                'count' => count($normalized),
                'total' => (int)($list['total_records'] ?? $list['total'] ?? count($normalized)),
                'page' => $page,
                'limit' => $limit,
                'applications' => $normalized,
            ];

        case 'get_union_contacts':
        case 'list_chairman_members': {
            $unionId = isset($args['union_id']) && $args['union_id'] !== '' && $args['union_id'] !== null ? (int)$args['union_id'] : 0;
            $unionCode = trim((string)($args['union_code'] ?? ''));
            if ($unionId <= 0 && $unionCode === '') {
                throw new \InvalidArgumentException('Provide union_id or union_code.');
            }
            $union = $unionId > 0 ? $mcpAppService->getUnionById($unionId) : null;
            if (!$union && $unionCode !== '') {
                $stmt = $mysqli->prepare('SELECT * FROM unions WHERE union_code = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('s', $unionCode);
                    $stmt->execute();
                    $union = $stmt->get_result()->fetch_assoc() ?: null;
                    $stmt->close();
                }
            }
            if (!$union) throw new \InvalidArgumentException('Union not found.');
            $uid = (int)($union['union_id'] ?? 0);
            $personnel = [];
            if ($uid > 0) {
                $stmt = $mysqli->prepare("SELECT user_id, name_bn, name_en, phone_number, email, designation, ward_no, role_id, status FROM users WHERE union_id = ? ORDER BY role_id ASC, user_id ASC LIMIT 100");
                if ($stmt) {
                    $stmt->bind_param('i', $uid);
                    $stmt->execute();
                    $personnel = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();
                }
            }
            return [
                'union' => [
                    'union_id' => $union['union_id'] ?? null,
                    'union_code' => $union['union_code'] ?? null,
                    'union_name_bn' => $union['union_name_bn'] ?? null,
                    'union_name_en' => $union['union_name_en'] ?? null,
                    'upazila_name_bn' => $union['upazila_name_bn'] ?? null,
                    'district_name_bn' => $union['district_name_bn'] ?? null,
                    'phone' => $union['phone'] ?? null,
                    'email' => $union['email'] ?? null,
                    'website' => $union['website'] ?? null,
                    'postcode' => $union['postcode'] ?? null,
                ],
                'personnel_count' => count($personnel),
                'personnel' => $personnel,
            ];
        }

        case 'get_union_details': {
            $unionId = isset($args['union_id']) && $args['union_id'] !== '' && $args['union_id'] !== null ? (int)$args['union_id'] : 0;
            $unionCode = trim((string)($args['union_code'] ?? ''));
            if ($unionId <= 0 && $unionCode === '') {
                throw new \InvalidArgumentException('Provide union_id or union_code.');
            }
            $union = $unionId > 0 ? $mcpAppService->getUnionById($unionId) : null;
            if (!$union && $unionCode !== '') {
                $stmt = $mysqli->prepare('SELECT * FROM unions WHERE union_code = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('s', $unionCode);
                    $stmt->execute();
                    $union = $stmt->get_result()->fetch_assoc() ?: null;
                    $stmt->close();
                }
            }
            if (!$union) {
                throw new \InvalidArgumentException('Union not found.');
            }
            return ['union' => $normalizeMcpUnionRow($union)];
        }

        case 'list_applications': {
            $unionId = isset($args['union_id']) && $args['union_id'] !== '' && $args['union_id'] !== null ? (int)$args['union_id'] : null;
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? ''));
            $status = sanitize_input((string)($args['status'] ?? ''));
            $search = trim((string)($args['search'] ?? ''));
            $page = max(1, (int)($args['page'] ?? 1));
            $limit = (int)($args['limit'] ?? 10);
            if ($limit <= 0) $limit = 10;
            $limit = min(50, $limit);

            $list = $mcpAppManager->fetchAllApplications(
                $unionId,
                $page,
                $search,
                $limit,
                'apply_date',
                'DESC',
                $certificateType !== '' ? $certificateType : null,
                $status !== '' ? $status : null
            );
            $apps = is_array($list['data'] ?? null) ? $list['data'] : (is_array($list['applications'] ?? null) ? $list['applications'] : []);
            $normalized = array_map(static function ($a) {
                return [
                    'application_id' => $a['application_id'] ?? null,
                    'applicant_id' => $a['applicant_id'] ?? null,
                    'sonod_number' => $a['sonod_number'] ?? null,
                    'certificate_type' => $a['certificate_type'] ?? null,
                    'certificate_type_bn' => $a['certificate_type_bn'] ?? null,
                    'status' => $a['status'] ?? null,
                    'applicant_name' => $a['applicant_name'] ?? ($a['name_bn'] ?? ($a['name_en'] ?? null)),
                    'applicant_phone' => $a['applicant_phone'] ?? ($a['phone'] ?? null),
                    'union_id' => $a['union_id'] ?? null,
                    'apply_date' => $a['apply_date'] ?? ($a['created_at'] ?? null),
                ];
            }, $apps);

            return [
                'count' => count($normalized),
                'total' => (int)($list['total_records'] ?? $list['total'] ?? count($normalized)),
                'page' => $page,
                'limit' => $limit,
                'applications' => $normalized,
            ];
        }

        case 'get_dashboard_stats': {
            $byStatus = [];
            $byType = [];
            $total = 0;
            $res = $mysqli->query('SELECT status, COUNT(*) AS c FROM applications GROUP BY status');
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $byStatus[(string)($row['status'] ?? 'unknown')] = (int)$row['c'];
                    $total += (int)$row['c'];
                }
                $res->free();
            }
            $res = $mysqli->query('SELECT certificate_type, COUNT(*) AS c FROM applications GROUP BY certificate_type');
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $byType[(string)($row['certificate_type'] ?? 'unknown')] = (int)$row['c'];
                }
                $res->free();
            }
            return ['total' => $total, 'by_status' => $byStatus, 'by_certificate_type' => $byType];
        }

        case 'review_application': {
            $applicationId = trim((string)($args['application_id'] ?? ''));
            $action = (string)($args['action'] ?? '');
            $reason = trim((string)($args['reason'] ?? ''));
            if ($applicationId === '') {
                throw new \InvalidArgumentException('application_id is required.');
            }
            if (!in_array($action, ['approve', 'reject'], true)) {
                throw new \InvalidArgumentException('action must be "approve" or "reject".');
            }
            if (mb_strlen($reason) < 3) {
                throw new \InvalidArgumentException('reason is required (min 3 characters).');
            }

            if ($action === 'approve') {
                $post = [
                    'approval_date' => (string)($args['approval_date'] ?? date('Y-m-d')),
                    'verification_note' => $reason,
                    'approval_note' => $reason,
                ];
                foreach (['fiscal_year', 'ownership_type_id', 'business_type_id'] as $k) {
                    if (isset($args[$k]) && $args[$k] !== '') {
                        $post[$k] = $args[$k];
                    }
                }
                return $mcpAppService->approveApplication($applicationId, $post, null, true);
            }
            return $mcpAppService->rejectApplicationPost($applicationId, $reason, null);
        }

        case 'approve_application':
        case 'reject_application': {
            $args['action'] = ($toolName === 'approve_application') ? 'approve' : 'reject';
            // fall through to review_application by reusing logic below
            $applicationId = trim((string)($args['application_id'] ?? ''));
            $action = (string)($args['action'] ?? '');
            $reason = trim((string)($args['reason'] ?? ''));
            if ($applicationId === '') throw new \InvalidArgumentException('application_id is required.');
            if (mb_strlen($reason) < 3) throw new \InvalidArgumentException('reason is required (min 3 characters).');
            if ($action === 'approve') {
                $post = [
                    'approval_date' => (string)($args['approval_date'] ?? date('Y-m-d')),
                    'verification_note' => $reason,
                    'approval_note' => $reason,
                ];
                foreach (['fiscal_year', 'ownership_type_id', 'business_type_id'] as $k) {
                    if (isset($args[$k]) && $args[$k] !== '') $post[$k] = $args[$k];
                }
                return $mcpAppService->approveApplication($applicationId, $post, null, true);
            }
            return $mcpAppService->rejectApplicationPost($applicationId, $reason, null);
        }

        case 'submit_family_certificate_application': {
            $payload = $args;
            $members = $payload['members'] ?? null;
            if (empty($payload['union_code']) || (empty($payload['name_bn']) && empty($payload['name_en']))) {
                throw new \InvalidArgumentException('union_code and name_bn (or name_en) are required.');
            }
            if (empty($members) || !is_array($members)) {
                throw new \InvalidArgumentException('members[] is required for family application.');
            }
            $memberPost = $normalizeWarishMembersForSubmit($members);
            unset($payload['members']);
            foreach ($memberPost as $k => $v) { $payload[$k] = $v; }
            $residentRaw = strtolower(trim((string)($payload['resident'] ?? '')));
            $payload['resident'] = ['permanent'=>'permanent','temporary'=>'temporary','স্থায়ী'=>'permanent','স্থায়ী'=>'permanent','অস্থায়ী'=>'temporary','অস্থায়ী'=>'temporary',''=>'permanent'][$residentRaw] ?? 'permanent';
            $maritalRaw = strtolower(trim((string)($payload['marital_status'] ?? '')));
            $payload['marital_status'] = ['single'=>'Single','unmarried'=>'Single','অবিবাহিত'=>'Single','married'=>'Married','বিবাহিত'=>'Married','divorced'=>'Divorced','তালাকপ্রাপ্ত'=>'Divorced','widowed'=>'Widowed','বিধবা'=>'Widowed','বিপত্নীক'=>'Widowed','other'=>'Other','অন্যান্য'=>'Other',''=>'Single'][$maritalRaw] ?? 'Other';
            $result = $mcpAppService->submitApplication($payload, [], 'family');
            if (($result['status'] ?? '') !== 'success') throw new \RuntimeException($result['message'] ?? 'Family application submission failed.');
            return $result;
        }

        case 'submit_character_certificate_application': {
            $payload = $args;
            unset($payload['certificate_type']);
            if (empty($payload['union_code']) || (empty($payload['name_bn']) && empty($payload['name_en']))) {
                throw new \InvalidArgumentException('union_code and name_bn (or name_en) are required.');
            }
            $residentRaw = strtolower(trim((string)($payload['resident'] ?? '')));
            $payload['resident'] = ['permanent'=>'permanent','temporary'=>'temporary','স্থায়ী'=>'permanent','স্থায়ী'=>'permanent','অস্থায়ী'=>'temporary','অস্থায়ী'=>'temporary',''=>'permanent'][$residentRaw] ?? 'permanent';
            $maritalRaw = strtolower(trim((string)($payload['marital_status'] ?? '')));
            $payload['marital_status'] = ['single'=>'Single','unmarried'=>'Single','অবিবাহিত'=>'Single','married'=>'Married','বিবাহিত'=>'Married','divorced'=>'Divorced','তালাকপ্রাপ্ত'=>'Divorced','widowed'=>'Widowed','বিধবা'=>'Widowed','বিপত্নীক'=>'Widowed','other'=>'Other','অন্যান্য'=>'Other',''=>'Single'][$maritalRaw] ?? 'Other';
            $result = $mcpAppService->submitApplication($payload, [], 'character');
            if (($result['status'] ?? '') !== 'success') throw new \RuntimeException($result['message'] ?? 'Character application submission failed.');
            return $result;
        }

        case 'validate_application_payload': {
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? ''));
            $payload = is_array($args['payload'] ?? null) ? $args['payload'] : [];
            $errors = [];
            $warnings = [];
            $validTypes = $mcpAppManager->CertificateTypeLists();
            $validSlugs = array_column($validTypes, 'certificate_type');
            if ($certificateType === '' || !in_array($certificateType, $validSlugs, true)) $errors[] = 'Invalid or missing certificate_type.';
            if (empty($payload['union_code'])) $errors[] = 'union_code is required.';
            if (empty($payload['name_bn']) && empty($payload['name_en'])) $errors[] = 'name_bn or name_en is required.';
            $nid = preg_replace('/\D+/', '', (string)($payload['nid'] ?? ''));
            if ($nid !== '' && !in_array(strlen($nid), [10,13,17], true)) $warnings[] = 'nid should be 10, 13, or 17 digits.';
            $bid = preg_replace('/\D+/', '', (string)($payload['birth_id'] ?? ''));
            if ($bid !== '' && strlen($bid) !== 17) $warnings[] = 'birth_id should be 17 digits.';
            $bd = (string)($payload['birth_date'] ?? '');
            if ($bd !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd)) $warnings[] = 'birth_date should be YYYY-MM-DD.';
            $residentRaw = strtolower(trim((string)($payload['resident'] ?? '')));
            if ($residentRaw !== '' && !in_array($residentRaw, ['permanent','temporary','স্থায়ী','স্থায়ী','অস্থায়ী','অস্থায়ী'], true)) $warnings[] = 'resident will default to permanent (expected permanent/temporary).';
            $maritalRaw = strtolower(trim((string)($payload['marital_status'] ?? '')));
            if ($maritalRaw !== '' && !in_array($maritalRaw, ['single','unmarried','married','divorced','widowed','other','অবিবাহিত','বিবাহিত','তালাকপ্রাপ্ত','বিধবা','বিপত্নীক','অন্যান্য'], true)) $warnings[] = 'marital_status value is uncommon; will be normalized.';
            if ($certificateType === 'trade' && empty($payload['business_name_bn']) && empty($payload['business_name_en'])) $errors[] = 'business_name_bn or business_name_en is required for trade.';
            if (in_array($certificateType, ['warish','family'], true) && (empty($payload['members']) || !is_array($payload['members']))) $errors[] = 'members[] is required for warish/family.';
            return ['valid' => empty($errors), 'errors' => $errors, 'warnings' => $warnings, 'normalized_hint' => ['resident_default' => 'permanent', 'marital_default' => 'Single']];
        }

        case 'bulk_application_status_check': {
            $ids = is_array($args['application_ids'] ?? null) ? $args['application_ids'] : [];
            $sonods = is_array($args['sonod_numbers'] ?? null) ? $args['sonod_numbers'] : [];
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? ''));
            $items = [];
            foreach (array_slice($ids, 0, 50) as $id) {
                $id = sanitize_input((string)$id);
                if ($id === '') continue;
                $app = $mcpAppService->getApplicationById($id);
                $items[] = $app ? ['query'=>$id,'found'=>true,'application_id'=>$app['application_id']??null,'status'=>$app['status']??null,'sonod_number'=>$app['sonod_number']??null,'certificate_type'=>$app['certificate_type']??null] : ['query'=>$id,'found'=>false];
            }
            foreach (array_slice($sonods, 0, 50) as $sn) {
                $sn = sanitize_input((string)$sn);
                if ($sn === '') continue;
                $app = $mcpAppService->getApplicationBySonodNumber($sn, $certificateType !== '' ? $certificateType : null);
                $items[] = $app ? ['query'=>$sn,'found'=>true,'application_id'=>$app['application_id']??null,'status'=>$app['status']??null,'sonod_number'=>$app['sonod_number']??null,'certificate_type'=>$app['certificate_type']??null] : ['query'=>$sn,'found'=>false];
            }
            return ['count'=>count($items),'items'=>$items];
        }

        case 'update_application_draft': {
            $applicationId = sanitize_input((string)($args['application_id'] ?? ''));
            $fields = is_array($args['fields'] ?? null) ? $args['fields'] : [];
            if ($applicationId === '' || empty($fields)) throw new \InvalidArgumentException('application_id and fields are required.');

            // Direct applications columns that are safe to update via MCP.
            $allowed = ['name_bn','name_en','father_name_bn','father_name_en','mother_name_bn','mother_name_en','nid','birth_id','passport_no','birth_date','gender','occupation','resident','educational_qualification','religion','marital_status','spouse_name_en','spouse_name_bn','applicant_name','applicant_phone',
                'present_address_id','permanent_address_id','union_id'];
            $intFields = ['present_address_id','permanent_address_id','union_id'];
            // Address table columns, addressable with present_/permanent_ prefixes.
            $addressColumns = ['village_en','village_bn','rbs_en','rbs_bn','holding_no','ward_no','district_en','district_bn','upazila_en','upazila_bn','union_en','union_bn','postoffice_en','postoffice_bn'];
            $addressAliases = ['post_office_en'=>'postoffice_en','post_office_bn'=>'postoffice_bn'];

            $collected = McpDraftUpdateHelper::collectUpdates($fields, $allowed, $intFields, $addressColumns, $addressAliases);
            $directUpdates = $collected['direct'];
            $addressUpdates = $collected['address'];
            $recognized = $collected['recognized'];
            $ignored = $collected['ignored'];
            if (empty($directUpdates) && empty($addressUpdates['present']) && empty($addressUpdates['permanent'])) {
                throw new \InvalidArgumentException('No supported fields provided for update.');
            }

            $fetchAddressRow = static function (int $addressId) use ($mysqli): ?array {
                $addrStmt = $mysqli->prepare("SELECT type, village_en, village_bn, rbs_en, rbs_bn, holding_no, ward_no, district_en, district_bn, upazila_en, upazila_bn, union_en, union_bn, postoffice_en, postoffice_bn FROM address WHERE id = ? LIMIT 1");
                if (!$addrStmt) throw new \RuntimeException('Failed to prepare address lookup.');
                $addrStmt->bind_param('i', $addressId);
                $addrStmt->execute();
                $row = $addrStmt->get_result()->fetch_assoc();
                $addrStmt->close();
                return $row ?: null;
            };
            $isAddressSharedWithOtherApplication = static function (int $addressId, string $applicationId) use ($mysqli): bool {
                $sharedStmt = $mysqli->prepare("SELECT 1 FROM applications WHERE application_id <> ? AND (present_address_id = ? OR permanent_address_id = ?) LIMIT 1");
                if (!$sharedStmt) throw new \RuntimeException('Failed to prepare address ownership check.');
                $sharedStmt->bind_param('sii', $applicationId, $addressId, $addressId);
                $sharedStmt->execute();
                $shared = $sharedStmt->get_result()->fetch_assoc() !== null;
                $sharedStmt->close();
                return $shared;
            };

            $addressUpdated = [];
            $mysqli->begin_transaction();
            try {
                // Lock and re-check status inside the transaction to prevent racing a web approval.
                $lockStmt = $mysqli->prepare("SELECT status FROM applications WHERE application_id = ? FOR UPDATE");
                if (!$lockStmt) throw new \RuntimeException('Failed to prepare application lock.');
                $lockStmt->bind_param('s', $applicationId);
                $lockStmt->execute();
                $lockRow = $lockStmt->get_result()->fetch_assoc();
                $lockStmt->close();
                if (!$lockRow) throw new \RuntimeException('Application not found.');
                $status = strtolower((string)($lockRow['status'] ?? ''));
                if (in_array($status, ['approved','rejected'], true)) {
                    throw new \RuntimeException('Only pending/draft applications can be updated via MCP draft update.');
                }

                $application = $mcpAppService->getApplicationById($applicationId);
                if (!$application) throw new \RuntimeException('Application not found.');
                $currentAddressIds = [
                    'present' => (int)($application['present_address_id'] ?? 0),
                    'permanent' => (int)($application['permanent_address_id'] ?? 0),
                ];

                foreach (['present', 'permanent'] as $prefix) {
                    if (empty($addressUpdates[$prefix])) continue;
                    $addressIdKey = $prefix . '_address_id';
                    $otherKey = ($prefix === 'present' ? 'permanent' : 'present') . '_address_id';
                    $explicitAddressId = array_key_exists($addressIdKey, $fields);
                    $currentId = $currentAddressIds[$prefix];
                    $requestedId = $explicitAddressId ? (int)$directUpdates[$addressIdKey] : $currentId;
                    $otherId = array_key_exists($otherKey, $directUpdates)
                        ? (int)$directUpdates[$otherKey]
                        : $currentAddressIds[$prefix === 'present' ? 'permanent' : 'present'];

                    $existingRow = $requestedId > 0 ? $fetchAddressRow($requestedId) : null;
                    $shared = ($requestedId > 0 && $existingRow !== null)
                        ? $isAddressSharedWithOtherApplication($requestedId, $applicationId)
                        : false;
                    $plan = McpDraftUpdateHelper::planAddressSave(
                        $prefix,
                        $explicitAddressId,
                        $requestedId,
                        $currentId,
                        $otherId,
                        $existingRow,
                        $shared
                    );

                    // Merge with the existing address row so partial updates preserve untouched columns.
                    $merged = McpDraftUpdateHelper::mergeAddressRow($addressColumns, $existingRow ?? [], $addressUpdates[$prefix]);
                    $savedId = sonod_address(
                        $prefix,
                        $merged['village_en'], $merged['village_bn'],
                        $merged['rbs_en'], $merged['rbs_bn'],
                        $merged['holding_no'], $merged['ward_no'],
                        $merged['district_en'], $merged['district_bn'],
                        $merged['upazila_en'], $merged['upazila_bn'],
                        $merged['union_en'], $merged['union_bn'],
                        $merged['postoffice_en'], $merged['postoffice_bn'],
                        $plan['mode'] === 'update' ? (int)$plan['address_id'] : null
                    );
                    if (!$savedId) {
                        throw new \RuntimeException('Failed to update ' . $prefix . ' address.');
                    }
                    if ($plan['mode'] !== 'update') {
                        $directUpdates[$addressIdKey] = (int)$savedId;
                    }
                    $addressUpdated[$prefix] = ['address_id' => (int)$savedId, 'fields' => array_keys($addressUpdates[$prefix])];
                }

                // Direct-only address ID re-links must also point at an existing row of the right type
                // that is not owned by another application and not shared between present/permanent.
                foreach (['present', 'permanent'] as $prefix) {
                    $addressIdKey = $prefix . '_address_id';
                    if (!array_key_exists($addressIdKey, $directUpdates) || !empty($addressUpdates[$prefix])) continue;
                    $addressId = (int)$directUpdates[$addressIdKey];
                    $currentId = $currentAddressIds[$prefix];
                    $existingRow = $fetchAddressRow($addressId);
                    if ($existingRow === null) {
                        throw new \RuntimeException('Address not found for ' . $addressIdKey . '=' . $addressId . '.');
                    }
                    $rowType = (string)($existingRow['type'] ?? '');
                    if ($rowType !== $prefix) {
                        throw new \RuntimeException($addressIdKey . ' refers to an address row of type "' . $rowType . '", expected "' . $prefix . '".');
                    }
                    $otherKey = ($prefix === 'present' ? 'permanent' : 'present') . '_address_id';
                    $otherId = array_key_exists($otherKey, $directUpdates)
                        ? (int)$directUpdates[$otherKey]
                        : $currentAddressIds[$prefix === 'present' ? 'permanent' : 'present'];
                    if ($addressId === $otherId) {
                        throw new \RuntimeException('present_address_id and permanent_address_id must reference different address rows.');
                    }
                    if ($addressId !== $currentId && $isAddressSharedWithOtherApplication($addressId, $applicationId)) {
                        throw new \RuntimeException($addressIdKey . ' is already linked to another application.');
                    }
                }

                if (empty($directUpdates) && empty($addressUpdated)) {
                    throw new \InvalidArgumentException('No supported fields provided for update.');
                }

                $applicationUpdate = McpDraftUpdateHelper::buildApplicationUpdate($directUpdates, $applicationId);
                $stmt = $mysqli->prepare($applicationUpdate['sql']);
                if (!$stmt) throw new \RuntimeException('Failed to prepare update.');
                $stmt->bind_param($applicationUpdate['types'], ...$applicationUpdate['vals']);
                if (!$stmt->execute()) {
                    $error = $stmt->error;
                    $stmt->close();
                    throw new \RuntimeException('Failed to update application: ' . $error);
                }
                $affected = $stmt->affected_rows;
                $stmt->close();
                $mysqli->commit();
            } catch (\Throwable $e) {
                $mysqli->rollback();
                throw $e;
            }

            $response = [
                'status' => 'success',
                'application_id' => $applicationId,
                'updated_fields' => count($recognized),
                'affected_rows' => $affected,
                'address_updated' => $addressUpdated,
            ];
            if (!empty($ignored)) {
                $response['ignored_fields'] = $ignored;
            }
            return $response;
        }

        case 'set_sonod_number': {
            $applicationId = sanitize_input((string)($args['application_id'] ?? ''));
            $sonodNumber = sanitize_input((string)($args['sonod_number'] ?? ''));
            if ($applicationId === '' || $sonodNumber === '') throw new \InvalidArgumentException('application_id and sonod_number are required.');
            $stmt = $mysqli->prepare("UPDATE applications SET sonod_number = ?, edit_date = NOW() WHERE application_id = ? LIMIT 1");
            if (!$stmt) throw new RuntimeException('Failed to prepare update.');
            $stmt->bind_param('ss', $sonodNumber, $applicationId);
            $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();
            return ['status'=>'success','application_id'=>$applicationId,'sonod_number'=>$sonodNumber,'affected_rows'=>$affected];
        }

        case 'regenerate_certificate_pdf': {
            // Same as download link generation (download endpoint generates PDF output).
            $applicationId = sanitize_input((string)($args['application_id'] ?? ''));
            $sonodNumber = sanitize_input((string)($args['sonod_number'] ?? ''));
            $certificateType = sanitize_input((string)($args['certificate_type'] ?? ''));
            $lang = strtolower(sanitize_input((string)($args['lang'] ?? 'bangla')));
            if (!in_array($lang, ['bangla', 'english'], true)) throw new \InvalidArgumentException('Invalid language. Use "bangla" or "english".');
            $application = null;
            if ($applicationId !== '') $application = $mcpAppService->getApplicationById($applicationId);
            elseif ($sonodNumber !== '') $application = $mcpAppService->getApplicationBySonodNumber($sonodNumber, $certificateType !== '' ? $certificateType : null);
            else throw new \InvalidArgumentException('Provide application_id or sonod_number.');
            if (!$application) throw new \RuntimeException('Application not found.');
            $resolvedSonodNumber = (string)($application['sonod_number'] ?? '');
            $resolvedCertType = (string)($application['certificate_type'] ?? $certificateType);
            if ($resolvedSonodNumber === '' || $resolvedCertType === '') throw new \RuntimeException('Certificate is not ready for download (sonod_number has not been issued yet).');
            $configuredTtl = (int)getMcpEnvValue('MCP_DOWNLOAD_TTL', '900');
            $ttl = max(60, min(3600, $configuredTtl > 0 ? $configuredTtl : 900));
            $url = buildSignedCertificateUrl(
                $resolveMcpBaseUrl(),
                $resolvedCertType,
                $resolvedSonodNumber,
                $lang,
                $ttl
            );
            if ($url === '') throw new RuntimeException('Signed certificate download URL could not be generated.');
            return [
                'certificate_type' => $resolvedCertType,
                'sonod_number' => $resolvedSonodNumber,
                'lang' => $lang,
                'expires_in_seconds' => $ttl,
                'download_url' => $url,
            ];
        }

        case 'suggest_union_and_ward_from_village': {
            $village = trim((string)($args['village'] ?? ''));
            $postOffice = isset($args['post_office']) ? trim((string)$args['post_office']) : '';
            $upazila = isset($args['upazila']) ? trim((string)$args['upazila']) : '';
            $district = isset($args['district']) ? trim((string)$args['district']) : '';
            $unionName = isset($args['union_name']) ? trim((string)$args['union_name']) : '';
            $unionCode = isset($args['union_code']) ? trim((string)$args['union_code']) : '';
            $limit = isset($args['limit']) && is_int($args['limit']) ? (int)$args['limit'] : 10;
            $limit = max(1, min(20, $limit));

            if ($village === '') {
                throw new \InvalidArgumentException('village is required.');
            }

            $suggestions = $mcpAppService->suggestUnionAndWardFromVillage(
                $village,
                $postOffice !== '' ? $postOffice : null,
                $upazila !== '' ? $upazila : null,
                $district !== '' ? $district : null,
                $unionName !== '' ? $unionName : null,
                $unionCode !== '' ? $unionCode : null,
                $limit
            );
            return $suggestions;
        }

        case 'bulk_warish_member_import_preview': {
            $members = is_array($args['members'] ?? null) ? $args['members'] : [];
            if (empty($members)) throw new \InvalidArgumentException('members[] is required.');
            $normalized = $normalizeWarishMembersForSubmit($members);
            $preview = [];
            $count = count($normalized['warish_name_bn'] ?? []);
            for ($i=0; $i<$count; $i++) {
                $preview[] = [
                    'serial_no' => $normalized['serial_no'][$i] ?? ($i+1),
                    'name_bn' => $normalized['warish_name_bn'][$i] ?? '',
                    'name_en' => $normalized['warish_name_en'][$i] ?? '',
                    'relation' => $normalized['relation'][$i] ?? '',
                    'birth_date' => $normalized['member_birth_date'][$i] ?? '',
                    'nid' => $normalized['relation_nid'][$i] ?? '',
                    'marital_status' => $normalized['marrage_state'][$i] ?? '',
                    'is_dead' => $normalized['is_dead'][$i] ?? '',
                    'percentage' => $normalized['percentage'][$i] ?? '',
                ];
            }
            return ['count'=>count($preview),'members'=>$preview];
        }

        case 'list_business_types': {
            $res = $mysqli->query("SELECT business_type_id, ownership_type_id, type_name_bn, type_name_en, license_fee, vat_amount, occupation_tax, income_tax, signboard_tax, surcharge, business_capital_min, business_capital_max FROM business_type ORDER BY type_name_en ASC, type_name_bn ASC LIMIT 500");
            if (!$res) throw new RuntimeException('Failed to list business types.');
            $rows = $res->fetch_all(MYSQLI_ASSOC); $res->free();
            return ['count'=>count($rows),'business_types'=>$rows];
        }

        case 'list_ownership_types': {
            $res = $mysqli->query("SELECT ownership_type_id, name_en, name_bn FROM business_ownership_type ORDER BY name_en ASC, name_bn ASC LIMIT 200");
            if (!$res) throw new RuntimeException('Failed to list ownership types.');
            $rows = $res->fetch_all(MYSQLI_ASSOC); $res->free();
            return ['count'=>count($rows),'ownership_types'=>$rows];
        }

        case 'submit_warish_applications_bulk':
            $apps = $args['applications'] ?? null;
            if (!is_array($apps) || empty($apps)) {
                throw new \InvalidArgumentException('applications[] is required.');
            }
            if (count($apps) > 25) {
                throw new \InvalidArgumentException('Maximum 25 applications allowed per bulk call.');
            }
            $results = [];
            $success = 0;
            $failed = 0;
            foreach ($apps as $idx => $payload) {
                if (!is_array($payload)) {
                    $failed++;
                    $results[] = ['index' => $idx, 'status' => 'error', 'message' => 'Invalid application payload.'];
                    continue;
                }
                try {
                    $members = $payload['members'] ?? null;
                    if (empty($payload['union_code']) || (empty($payload['name_bn']) && empty($payload['name_en']))) {
                        throw new \InvalidArgumentException('union_code and name_bn (or name_en) are required.');
                    }
                    if (empty($members) || !is_array($members)) {
                        throw new \InvalidArgumentException('members[] is required for warish application.');
                    }
                    $memberPost = $normalizeWarishMembersForSubmit($members);
                    unset($payload['members']);
                    foreach ($memberPost as $k => $v) { $payload[$k] = $v; }
                    $residentRaw = strtolower(trim((string)($payload['resident'] ?? '')));
                    $payload['resident'] = ['permanent'=>'permanent','temporary'=>'temporary','স্থায়ী'=>'permanent','স্থায়ী'=>'permanent','অস্থায়ী'=>'temporary','অস্থায়ী'=>'temporary',''=>'permanent'][$residentRaw] ?? 'permanent';
                    $maritalRaw = strtolower(trim((string)($payload['marital_status'] ?? '')));
                    $payload['marital_status'] = ['single'=>'Single','unmarried'=>'Single','অবিবাহিত'=>'Single','married'=>'Married','বিবাহিত'=>'Married','divorced'=>'Divorced','তালাকপ্রাপ্ত'=>'Divorced','widowed'=>'Widowed','বিধবা'=>'Widowed','বিপত্নীক'=>'Widowed','other'=>'Other','অন্যান্য'=>'Other',''=>'Single'][$maritalRaw] ?? 'Other';
                    $result = $mcpAppService->submitApplication($payload, [], 'warish');
                    if (($result['status'] ?? '') !== 'success') {
                        throw new \RuntimeException($result['message'] ?? 'Warish application submission failed.');
                    }
                    $success++;
                    $results[] = ['index' => $idx, 'status' => 'success', 'application_id' => $result['application_id'] ?? null, 'message' => $result['message'] ?? 'Submitted'];
                } catch (\Throwable $e) {
                    $failed++;
                    $results[] = ['index' => $idx, 'status' => 'error', 'message' => $e->getMessage()];
                }
            }
            return ['total' => count($apps), 'success' => $success, 'failed' => $failed, 'results' => $results];

        case 'submit_trade_license_application':
            $certificateType = 'trade';
            if (empty($args['union_code']) || (empty($args['name_bn']) && empty($args['name_en']))) {
                throw new \InvalidArgumentException('union_code and name_bn (or name_en) are required.');
            }
            if (empty($args['business_name_bn']) && empty($args['business_name_en'])) {
                throw new \InvalidArgumentException('business_name_bn (or business_name_en) is required for trade license.');
            }
            $postData = $args;
            unset($postData['certificate_type']);
            $residentRaw = strtolower(trim((string)($postData['resident'] ?? '')));
            $postData['resident'] = ['permanent'=>'permanent','temporary'=>'temporary','স্থায়ী'=>'permanent','স্থায়ী'=>'permanent','অস্থায়ী'=>'temporary','অস্থায়ী'=>'temporary',''=>'permanent'][$residentRaw] ?? 'permanent';
            $maritalRaw = strtolower(trim((string)($postData['marital_status'] ?? '')));
            $postData['marital_status'] = ['single'=>'Single','unmarried'=>'Single','অবিবাহিত'=>'Single','married'=>'Married','বিবাহিত'=>'Married','divorced'=>'Divorced','তালাকপ্রাপ্ত'=>'Divorced','widowed'=>'Widowed','বিধবা'=>'Widowed','বিপত্নীক'=>'Widowed','other'=>'Other','অন্যান্য'=>'Other',''=>'Single'][$maritalRaw] ?? 'Other';
            $result = $mcpAppService->submitApplication($postData, [], $certificateType);
            if (($result['status'] ?? '') !== 'success') {
                throw new \RuntimeException($result['message'] ?? 'Trade license application submission failed.');
            }
            return $result;

        default:
            throw new \InvalidArgumentException("Unknown tool: {$toolName}");
    }
};

/**
 * Audit wrapper: log every MCP tool invocation server-side (sanitized:
 * tool name, actor mode, duration, outcome class only — never arguments).
 */
$mcpAuditedExecutor = function (string $toolName, array $args) use ($mcpToolExecutor, $mysqli): array {
    $started = microtime(true);
    $actorType = !empty($_SESSION['user_id']) ? 'session_admin' : 'bearer_token';
    $actorId = !empty($_SESSION['user_id']) ? (string)(int)$_SESSION['user_id'] : null;
    try {
        $result = $mcpToolExecutor($toolName, $args);
        $ms = (microtime(true) - $started) * 1000;
        error_log(sprintf('MCP_AUDIT tool=%s actor=%s ok=1 ms=%.1f', $toolName, $actorType . ':' . ($actorId ?? 'token'), $ms));
        if (function_exists('mcpAuditLog')) {
            mcpAuditLog($mysqli, ['event_type' => 'tool_call', 'method_name' => 'tools/call', 'tool_name' => $toolName, 'actor_type' => $actorType, 'actor_id' => $actorId, 'ok' => 1, 'http_status' => 200, 'duration_ms' => $ms]);
        }
        return $result;
    } catch (\Throwable $e) {
        $ms = (microtime(true) - $started) * 1000;
        error_log(sprintf('MCP_AUDIT tool=%s actor=%s ok=0 ms=%.1f err=%s', $toolName, $actorType . ':' . ($actorId ?? 'token'), $ms, get_class($e)));
        if (function_exists('mcpAuditLog')) {
            mcpAuditLog($mysqli, ['event_type' => 'tool_call', 'method_name' => 'tools/call', 'tool_name' => $toolName, 'actor_type' => $actorType, 'actor_id' => $actorId, 'ok' => 0, 'http_status' => 200, 'duration_ms' => $ms, 'error_class' => get_class($e), 'error_code' => 'tool_error']);
        }
        throw $e;
    }
};

$router->get('/api/mcp/unions/details', function () use ($mcpToolExecutor) {
    requireMcpAuth(null, true);
    try {
        respondSuccess('Union details retrieved.', $mcpToolExecutor('get_union_details', $_GET));
    } catch (\InvalidArgumentException $e) {
        respondError($e->getMessage(), 400);
    }
});

$router->get('/api/mcp/applications/list', function () use ($mcpToolExecutor) {
    requireMcpAuth(null, true);
    try {
        respondSuccess('Applications retrieved.', $mcpToolExecutor('list_applications', $_GET));
    } catch (\InvalidArgumentException $e) {
        respondError($e->getMessage(), 400);
    }
});

$router->get('/api/mcp/dashboard/stats', function () use ($mcpToolExecutor) {
    requireMcpAuth(null, true);
    respondSuccess('Dashboard statistics retrieved.', $mcpToolExecutor('get_dashboard_stats', []));
});

$router->post('/api/mcp/applications/review', function () use ($mcpToolExecutor, $parseMcpPayload) {
    requireMcpAuth(null, true);
    $payload = $parseMcpPayload();
    if (empty($payload)) {
        respondError('Review payload is required.', 400);
    }
    try {
        respondSuccess('Review action completed.', $mcpToolExecutor('review_application', $payload));
    } catch (\InvalidArgumentException $e) {
        respondError($e->getMessage(), 422);
    }
});

$router->post('/mcp', function () use ($mcpAuditedExecutor, $resolveMcpBaseUrl) {
    requireMcpAuth($resolveMcpBaseUrl() . '/.well-known/oauth-protected-resource', true);

    $declaredLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($declaredLength > 262144) {
        http_response_code(413);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode(mcpJsonRpcError(null, -32600, 'Invalid Request: body too large (max 256KB)'), JSON_UNESCAPED_UNICODE);
        return;
    }

    $raw = file_get_contents('php://input');
    if ($raw !== false && strlen($raw) > 262144) {
        http_response_code(413);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode(mcpJsonRpcError(null, -32600, 'Invalid Request: body too large (max 256KB)'), JSON_UNESCAPED_UNICODE);
        return;
    }
    $decoded = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : null;

    if (!is_array($decoded)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode(mcpJsonRpcError(null, -32700, 'Parse error: Invalid JSON'), JSON_UNESCAPED_UNICODE);
        return;
    }

    // Validate JSON-RPC content type
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') === false) {
        http_response_code(415);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode(mcpJsonRpcError(null, -32600, 'Invalid Request: Content-Type must be application/json'), JSON_UNESCAPED_UNICODE);
        return;
    }

    $response = handleMcpJsonRpcRequest($decoded, $mcpAuditedExecutor);
    http_response_code($response['httpStatus']);
    if ($response['body'] !== null) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode($response['body'], JSON_UNESCAPED_UNICODE);
    }
});

$router->get('/mcp', function () use ($resolveMcpBaseUrl) {
    requireMcpAuth($resolveMcpBaseUrl() . '/.well-known/oauth-protected-resource', true);
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode(mcpJsonRpcError(null, -32000, 'Method Not Allowed: Use POST /mcp for stateless JSON-RPC requests.'), JSON_UNESCAPED_UNICODE);
});

$router->post('/mcp/token', function () use ($resolveMcpBaseUrl) {
    // Return the superadmin's MCP access token if logged in
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    if (empty($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Login required.'], JSON_UNESCAPED_UNICODE);
        return;
    }
    if (!isMcpSessionSuperadmin()) {
        http_response_code(403);
        echo json_encode(['error' => 'Administrator or Superadmin privilege required.'], JSON_UNESCAPED_UNICODE);
        return;
    }
    if (isset($_SESSION['mcp_access_token'])) {
        $token = $_SESSION['mcp_access_token'];
        // Check expiry via signed payload verification
        $now = time();
        $claims = verifySignedMcpPayload($token, 'access', getMcpSigningSecret(), $now);
        if ($claims !== null) {
            echo json_encode([
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => (int)(($claims['exp'] ?? $now) - $now),
                'scope' => $_SESSION['mcp_scopes'] ?? 'mcp:tools',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            return;
        }
    }
    http_response_code(401);
    echo json_encode(['error' => 'No valid MCP access token found. Login first.'], JSON_UNESCAPED_UNICODE);
});

// ================================================================
// 8. MCP OAUTH 2.1 DISCOVERY, DCR, AUTHORIZE & TOKEN (Gemini / ChatGPT)
// ================================================================
$protectedResourceHandler = function () use ($resolveMcpBaseUrl) {
    $base = $resolveMcpBaseUrl();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode([
        'resource'                 => $base . '/mcp',
        'authorization_servers'    => [$base],
        'bearer_methods_supported' => ['header'],
        'scopes_supported'         => ['mcp:tools'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
};

$router->get('/.well-known/oauth-protected-resource', $protectedResourceHandler);
$router->get('/.well-known/oauth-protected-resource/mcp', $protectedResourceHandler);

$router->get('/.well-known/oauth-authorization-server', function () use ($resolveMcpBaseUrl) {
    $base = $resolveMcpBaseUrl();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode([
        'issuer'                                => $base,
        'authorization_endpoint'                => $base . '/oauth/authorize',
        'token_endpoint'                        => $base . '/oauth/token',
        'registration_endpoint'                 => $base . '/oauth/register',
        'response_types_supported'              => ['code'],
        'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
        'token_endpoint_auth_methods_supported' => ['none'],
        'code_challenge_methods_supported'      => ['S256'],
        'scopes_supported'                      => ['mcp:tools'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
});

$router->post('/oauth/register', function () use ($parseMcpPayload, $mcpOAuthService) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $payload = $parseMcpPayload();
        $redirectUris = is_array($payload['redirect_uris'] ?? null) ? $payload['redirect_uris'] : [];
        if ($redirectUris === [] || count($redirectUris) > 10) {
            http_response_code(400);
            echo json_encode(['error' => 'invalid_client_metadata', 'error_description' => 'redirect_uris must contain between 1 and 10 URIs.']);
            return;
        }
        foreach ($redirectUris as $uri) {
            if (!is_string($uri) || !McpOAuthService::isValidRedirectUri($uri)) {
                http_response_code(400);
                echo json_encode(['error' => 'invalid_client_metadata', 'error_description' => 'Every redirect URI must be HTTPS, except loopback HTTP, and contain no fragment or userinfo.']);
                return;
            }
        }
        $clientName = sanitize_input((string)($payload['client_name'] ?? 'MCP Client'));
        $client = $mcpOAuthService->registerClient($clientName, $redirectUris);
        // Best-effort cleanup of stale client rows (older than 24h with no codes/tokens)
        $mcpOAuthService->cleanupEmptyClients(86400);
        http_response_code(201);
        echo json_encode([
            'client_id' => $client['client_id'],
            'client_id_issued_at' => time(),
            'client_name' => $client['client_name'],
            'redirect_uris' => $client['redirect_uris'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid_client_metadata', 'error_description' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('MCP OAuth client registration failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'server_error']);
    }
});

$renderOauthAuthorizePage = function (array $params, string $errorMsg = '') {
    $csrfToken = function_exists('generateCsrfToken') ? generateCsrfToken() : '';
    $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $clientName = $e((string)($params['client_name'] ?? 'MCP Client'));
    $redirectHost = parse_url((string)($params['redirect_uri'] ?? ''), PHP_URL_HOST) ?? '';
    $errorHtml = $errorMsg !== ''
        ? "<div style='background:#fdecea;color:#b71c1c;padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:14px;'>" . $e($errorMsg) . "</div>"
        : '';

    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html>
<html lang='bn'>
<head>
<meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
<title>CashLessUnionSoft MCP Authorization</title>
<style>
  body{font-family:system-ui,-apple-system,sans-serif;background:#f4f6f9;margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:16px;}
  .card{background:#fff;border-radius:12px;box-shadow:0 8px 28px rgba(0,0,0,.08);max-width:420px;width:100%;padding:28px;}
  h2{margin:0 0 8px;color:#1b4332;font-size:20px;}
  p{margin:0 0 18px;color:#4a5568;font-size:14px;line-height:1.5;}
  label{display:block;font-size:13px;font-weight:600;color:#2d3748;margin-bottom:6px;}
  input[type=password]{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #cbd5e0;border-radius:8px;font-size:14px;margin-bottom:16px;}
  button{width:100%;background:#1b4332;color:#fff;border:none;border-radius:8px;padding:11px;font-size:15px;font-weight:600;cursor:pointer;}
  button:hover{background:#2d6a4f;}
  .client-info{background:#e8f5e9;border:1px solid #c8e6c9;border-radius:8px;padding:12px 14px;margin-bottom:16px;font-size:13px;color:#1b5e20;}
  .client-info strong{color:#1b4332;}
</style>
</head>
<body>
  <div class='card'>
    <h2>CashLessUnionSoft MCP সংযোগ</h2>
    <div class='client-info'>
      <strong>ক্লাইন্ট:</strong> {$clientName}<br>
      <strong>রিডাইরেক্ট হোস্ট:</strong> {$redirectHost}
    </div>
    <p>Gemini / ChatGPT-কে আপনার ইউনিয়ন সনদ সেবায় (আবেদন ও সনদ ডাউনলোড) সংযুক্ত করতে অনুমোদন দিন।</p>
    {$errorHtml}
    <form method='POST' action='/oauth/authorize'>
      <input type='hidden' name='csrf_token' value='" . $e($csrfToken) . "'>
      <input type='hidden' name='client_id' value='" . $e((string)($params['client_id'] ?? '')) . "'>
      <input type='hidden' name='redirect_uri' value='" . $e((string)($params['redirect_uri'] ?? '')) . "'>
      <input type='hidden' name='state' value='" . $e((string)($params['state'] ?? '')) . "'>
      <input type='hidden' name='code_challenge' value='" . $e((string)($params['code_challenge'] ?? '')) . "'>
      <input type='hidden' name='code_challenge_method' value='" . $e((string)($params['code_challenge_method'] ?? 'S256')) . "'>
      <input type='hidden' name='scope' value='" . $e((string)($params['scope'] ?? 'mcp:tools')) . "'>
      <label for='access_key'>MCP API Token <small style='color:#666;font-weight:normal'>(Administrator/Superadmin লগইন থাকলে ঐচ্ছিক)</small></label>
      <input id='access_key' name='access_key' type='password' autocomplete='off' placeholder='আপনার MCP_API_TOKEN লিখুন (লগইন থাকলে ফাঁকা রাখা যাবে)'>
      <button type='submit'>অনুমোদন দিন (Authorize)</button>
    </form>
  </div>
</body>
</html>";
};

$router->get('/oauth/authorize', function () use ($renderOauthAuthorizePage, $mcpOAuthService) {
    $clientId = trim((string)($_GET['client_id'] ?? ''));
    $redirectUri = trim((string)($_GET['redirect_uri'] ?? ''));
    if ($clientId === '' || $redirectUri === '' || !$mcpOAuthService->isRegisteredRedirect($clientId, $redirectUri)) {
        http_response_code(400);
        echo 'Invalid client_id or redirect_uri.';
        return;
    }
    $challenge = (string)($_GET['code_challenge'] ?? '');
    $method = (string)($_GET['code_challenge_method'] ?? '');
    if ($method !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge)) {
        http_response_code(400);
        echo 'PKCE S256 is required.';
        return;
    }
    $client = $mcpOAuthService->getClient($clientId);
    $params = $_GET;
    if ($client !== null) {
        $params['client_name'] = $client['client_name'] ?? '';
    }
    $renderOauthAuthorizePage($params);
});

$router->post('/oauth/authorize', function () use ($renderOauthAuthorizePage, $mcpOAuthService) {
    $expected = getMcpEnvValue('MCP_API_TOKEN');
    $providedKey = trim((string)($_POST['access_key'] ?? ''));
    $clientId = trim((string)($_POST['client_id'] ?? ''));
    $redirectUri = trim((string)($_POST['redirect_uri'] ?? ''));
    $state = (string)($_POST['state'] ?? '');
    if (strlen($state) > 4096) {
        http_response_code(400);
        echo 'Invalid state parameter.';
        return;
    }
    $challenge = trim((string)($_POST['code_challenge'] ?? ''));
    $method = trim((string)($_POST['code_challenge_method'] ?? ''));
    $scope = trim((string)($_POST['scope'] ?? 'mcp:tools'));

    $isAuthorizedSession = isMcpSessionSuperadmin();
    $isValidApiToken = ($expected !== '' && $providedKey !== '' && hash_equals($expected, $providedKey));

    if (!$isAuthorizedSession && !$isValidApiToken) {
        http_response_code(401);
        $renderOauthAuthorizePage($_POST, 'Administrator/Superadmin হিসেবে লগইন করুন, অথবা সঠিক MCP API Token দিন।');
        return;
    }
    try {
        $code = $mcpOAuthService->issueAuthorizationCode($clientId, $redirectUri, $challenge, $method, $scope);
        $query = ['code' => $code];
        if ($state !== '') $query['state'] = $state;
        header('Location: ' . $redirectUri . (str_contains($redirectUri, '?') ? '&' : '?') . http_build_query($query), true, 302);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $renderOauthAuthorizePage($_POST, $e->getMessage());
    } catch (Throwable $e) {
        error_log('MCP OAuth authorization failed: ' . $e->getMessage());
        http_response_code(500);
        echo 'OAuth authorization could not be completed.';
    }
});

$router->post('/oauth/token', function () use ($parseMcpPayload, $mcpOAuthService) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    try {
        $payload = $parseMcpPayload();
        $grantType = (string)($payload['grant_type'] ?? '');
        if ($grantType === 'authorization_code') {
            $tokens = $mcpOAuthService->exchangeAuthorizationCode(
                (string)($payload['code'] ?? ''),
                (string)($payload['client_id'] ?? ''),
                (string)($payload['redirect_uri'] ?? ''),
                (string)($payload['code_verifier'] ?? '')
            );
        } elseif ($grantType === 'refresh_token') {
            $tokens = $mcpOAuthService->refresh(
                (string)($payload['refresh_token'] ?? ''),
                (string)($payload['client_id'] ?? '')
            );
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'unsupported_grant_type']);
            return;
        }
        echo json_encode($tokens, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid_grant', 'error_description' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('MCP OAuth token exchange failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'server_error']);
    }
});

$router->get('/mcp/token-callback', function () use ($resolveMcpBaseUrl) {
    // OAuth callback endpoint for MCP token exchange - protected by MCP API token
    header('Content-Type: application/json; charset=utf-8');
    requireMcpAuth(null, true);
    if (isset($_GET['code'])) {
        echo json_encode([
            'status' => 'callback endpoint',
            'message' => 'Exchange authorization code for MCP tokens at /oauth/token',
            'example' => 'POST /oauth/token with code, client_id, redirect_uri, code_verifier'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'no code parameter']);
    }
});