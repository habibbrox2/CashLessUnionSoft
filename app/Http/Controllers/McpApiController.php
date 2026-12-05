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

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    return $scheme . '://' . $host;
};

// ================================================================
// 1. MCP HEALTH CHECK
// ================================================================
$router->get('/api/mcp/health', function () {
    requireMcpAuth();
    respondSuccess('MCP API is ready.', [
        'service' => 'CashLessUnionSoft MCP API',
        'timestamp' => date('c'),
    ]);
});

// ================================================================
// 2. LIST CERTIFICATE TYPES
// ================================================================
$router->get('/api/mcp/certificate-types', function () use ($mcpAppManager) {
    requireMcpAuth();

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
    requireMcpAuth();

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
    requireMcpAuth();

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
    requireMcpAuth();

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
    $mcpAppService->makeCertificatePdf(
        $htmlContent,
        ($application['certificate_type'] ?? $certificateType) . '_' . $application['sonod_number'] . '_' . $suffix
    );
});
