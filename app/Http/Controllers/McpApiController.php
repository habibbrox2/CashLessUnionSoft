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
    $mcpAppService->makeCertificatePdf(
        $htmlContent,
        ($application['certificate_type'] ?? $certificateType) . '_' . $application['sonod_number'] . '_' . $suffix
    );
});

// ================================================================
// 7. PURE PHP STATELESS MCP ENDPOINT (/mcp) FOR SHARED HOSTING
// ================================================================
$mcpToolExecutor = function (string $toolName, array $args) use ($mcpAppService, $mcpAppManager, $resolveMcpBaseUrl): array {
    switch ($toolName) {
        case 'list_unions_with_addresses':
            $unions = $mcpAppService->getUnionDirectory();
            return ['count' => count($unions), 'unions' => $unions];

        case 'get_geo_addresses':
            $areas = $mcpAppService->getGeoAreas();
            return ['count' => count($areas), 'areas' => $areas];

        case 'list_addresses':
            $addresses = $mcpAppService->getAllAddresses();
            return ['count' => count($addresses), 'addresses' => $addresses];

        case 'get_certificate_types':
            $unionId = isset($args['union_id']) && $args['union_id'] !== '' ? (int)$args['union_id'] : null;
            $types = $mcpAppManager->CertificateTypeLists($unionId);
            return ['count' => count($types), 'types' => $types];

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
            $result = $mcpAppService->submitApplication($args, [], $certificateType);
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

        default:
            throw new \InvalidArgumentException("Unknown tool: {$toolName}");
    }
};

$router->post('/mcp', function () use ($mcpToolExecutor, $resolveMcpBaseUrl) {
    requireMcpAuth($resolveMcpBaseUrl() . '/.well-known/oauth-protected-resource', true);

    $raw = file_get_contents('php://input');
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

    $response = handleMcpJsonRpcRequest($decoded, $mcpToolExecutor);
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
        echo json_encode(['error' => 'Superadmin privilege required.'], JSON_UNESCAPED_UNICODE);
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
      <label for='access_key'>MCP API Token</label>
      <input id='access_key' name='access_key' type='password' required autocomplete='off' placeholder='আপনার MCP_API_TOKEN লিখুন'>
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
    if (strlen($state) > 512) {
        http_response_code(400);
        echo 'Invalid state parameter.';
        return;
    }
    $challenge = trim((string)($_POST['code_challenge'] ?? ''));
    $method = trim((string)($_POST['code_challenge_method'] ?? ''));
    $scope = trim((string)($_POST['scope'] ?? 'mcp:tools'));

    if ($expected === '' || $providedKey === '' || !hash_equals($expected, $providedKey)) {
        http_response_code(401);
        $renderOauthAuthorizePage($_POST, 'ভুল MCP API Token! অনুগ্রহ করে সঠিক টোকেন দিন।');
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