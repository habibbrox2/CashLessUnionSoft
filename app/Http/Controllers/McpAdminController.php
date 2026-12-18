<?php
/**
 * MCP Admin Controller - MCP connector clients + audit/activity logs (Superadmin/Administrator).
 */
global $router, $twig, $mysqli;

$authService = new AuthService($mysqli);

$ensureMcpAdmin = static function () use ($authService, $mysqli): array {
    $authService->checkSessionValidity();
    $authService->requireLogin();
    $user = $authService->getSessionUserData();
    $uid = (int)($user['user_id'] ?? 0);
    $roleId = 0;
    if ($uid > 0) {
        $stmt = $mysqli->prepare("SELECT role_id FROM users WHERE user_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $roleId = (int)($row['role_id'] ?? 0);
        }
    }
    if ($roleId > 2) {
        renderError(403, "Unauthorized (MCP admin only).");
    }
    return ['user_id' => $uid, 'role_id' => $roleId];
};

$router->get('/admin/mcp/clients', function () use ($twig, $mysqli, $ensureMcpAdmin) {
    $ensureMcpAdmin();
    $clients = [];
    $res = $mysqli->query("SELECT client_id, client_name, redirect_uris, created_at FROM mcp_oauth_clients ORDER BY created_at DESC LIMIT 500");
    if ($res) { $clients = $res->fetch_all(MYSQLI_ASSOC); $res->free(); }
    echo $twig->render('admin/mcp_clients.twig', [
        'title' => 'MCP Connector Clients',
        'header_title' => 'MCP Connector Clients',
        'clients' => $clients,
    ]);
});

$router->get('/admin/mcp/logs', function () use ($twig, $mysqli, $ensureMcpAdmin) {
    $ensureMcpAdmin();
    $filters = [
        'event_type' => trim((string)($_GET['event_type'] ?? '')),
        'tool_name' => trim((string)($_GET['tool_name'] ?? '')),
        'actor_type' => trim((string)($_GET['actor_type'] ?? '')),
        'ok' => trim((string)($_GET['ok'] ?? '')),
        'q' => trim((string)($_GET['q'] ?? '')),
    ];
    $where = [];
    $types = '';
    $vals = [];
    if ($filters['event_type'] !== '') { $where[] = 'event_type = ?'; $types .= 's'; $vals[] = $filters['event_type']; }
    if ($filters['tool_name'] !== '') { $where[] = 'tool_name = ?'; $types .= 's'; $vals[] = $filters['tool_name']; }
    if ($filters['actor_type'] !== '') { $where[] = 'actor_type = ?'; $types .= 's'; $vals[] = $filters['actor_type']; }
    if ($filters['ok'] !== '' && ($filters['ok'] === '0' || $filters['ok'] === '1')) { $where[] = 'ok = ?'; $types .= 'i'; $vals[] = (int)$filters['ok']; }
    if ($filters['q'] !== '') { $where[] = '(client_id LIKE ? OR actor_id LIKE ? OR method_name LIKE ? OR tool_name LIKE ? OR error_code LIKE ? OR error_class LIKE ?)'; $like = '%' . $filters['q'] . '%'; $types .= 'ssssss'; array_push($vals, $like,$like,$like,$like,$like,$like); }
    $sql = "SELECT id, created_at, event_type, method_name, tool_name, actor_type, actor_id, client_id, ip_address, ok, http_status, duration_ms, error_code, error_class, meta_json FROM mcp_audit_logs";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY id DESC LIMIT 200";
    $logs = [];
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        if ($types !== '') $stmt->bind_param($types, ...$vals);
        $stmt->execute();
        $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    $stats = ['total' => 0, 'ok' => 0, 'failed' => 0];
    $res = $mysqli->query("SELECT COUNT(*) total, SUM(ok=1) ok_count, SUM(ok=0) fail_count FROM mcp_audit_logs");
    if ($res) { $r = $res->fetch_assoc(); $res->free(); $stats['total']=(int)($r['total']??0); $stats['ok']=(int)($r['ok_count']??0); $stats['failed']=(int)($r['fail_count']??0); }

    echo $twig->render('admin/mcp_logs.twig', [
        'title' => 'MCP Activity Logs',
        'header_title' => 'MCP Activity Logs',
        'logs' => $logs,
        'filters' => $filters,
        'stats' => $stats,
    ]);
});
