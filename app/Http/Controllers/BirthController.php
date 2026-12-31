<?php
/**
 * controllers/BirthController.php
 * 
 * Birth and Death registration routes.
 * All business logic is handled by BirthService.
 * No inline data processing, no helper function definitions.
 */

global $router, $twig, $mysqli;

$authService = new AuthService($mysqli);
$birthService = new BirthService($mysqli);
$birthModel = $birthService->getModel();

// ================================================================
// BIRTH ROUTES
// ================================================================

$router->get('/birth', function() use ($twig, $authService) {
    $authService->ensureCan('manage_births');
    echo $twig->render('pdf/birth/list.twig', [
        'title' => 'জন্ম নিবন্ধন তালিকা',
        'header_title' => 'জন্ম নিবন্ধন তালিকা'
    ]);
});

$router->get('/api/births', function() use ($birthService, $authService) {
    $authService->ensureCan('manage_births');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($birthService->formatBirthList(), JSON_UNESCAPED_UNICODE);
});

$router->get('/api/birth/addresses', function() use ($birthModel, $authService) {
    $authService->ensureCan('manage_births');
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($_GET['q'] ?? '');
    if (strlen($q) < 2) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode($birthModel->searchAddresses($q), JSON_UNESCAPED_UNICODE);
});

$router->get('/birth/form', function() use ($twig, $authService) {
    $authService->ensureCan('manage_births');
    echo $twig->render('pdf/birth/form.twig', [
        'title' => 'নতুন জন্ম নিবন্ধন ফরম',
        'header_title' => 'নতুন জন্ম নিবন্ধন ফরম',
        'birth' => []
    ]);
});

$router->get('/birth/edit/{id}', function($id) use ($twig, $birthModel, $authService) {
    $authService->ensureCan('manage_births');
    $birth = $birthModel->getById((int)$id);
    if (!$birth) {
        echo "<div class='alert alert-danger text-center my-5'>❌ জন্ম নিবন্ধন রেকর্ড পাওয়া যায়নি।</div>";
        return;
    }
    echo $twig->render('pdf/birth/form.twig', [
        'title' => 'জন্ম নিবন্ধন সম্পাদনা',
        'header_title' => 'জন্ম নিবন্ধন সম্পাদনা',
        'birth' => $birth
    ]);
});

// POST : Birth save - all processing delegated to BirthService
$router->post('/birth/save', function() use ($birthService, $authService) {
    $authService->ensureCan('manage_births');
    header('Content-Type: application/json; charset=utf-8');

    try {
        $result = $birthService->saveBirth($_POST);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log('Birth save error: ' . $e->getMessage());
        echo json_encode([
            'alert' => ['type' => 'danger', 'message' => '⚠️ সার্ভার ত্রুটি ঘটেছে।']
        ], JSON_UNESCAPED_UNICODE);
    }
});

// GET : Birth PDF - all processing delegated to BirthService
$router->get('/birth/pdf/{id}', function($id) use ($birthService, $authService, $mysqli) {
    $authService->ensureCan('manage_births');
    $settingService = new \app\Services\SettingService($mysqli);
    $systemSettings = $settingService->getSystemSettings();
    $pdfOutputMode = $systemSettings['pdf_output_mode'] ?? 'I';
    $birthService->generateBirthPdf((int)$id, $pdfOutputMode);
});

// POST : Birth delete
$router->post('/birth/delete/{id}', function($id) use ($birthService, $authService) {
    $authService->ensureCan('manage_births');
    header('Content-Type: application/json; charset=utf-8');

    try {
        $result = $birthService->deleteBirth((int)$id);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log('Birth/Death operation error: ' . $e->getMessage());
        echo json_encode([
            'alert' => ['type' => 'danger', 'message' => '⚠️ সার্ভার ত্রুটি ঘটেছে।']
        ], JSON_UNESCAPED_UNICODE);
    }
});

// ================================================================
// BDRIS Integration (new everify.bdris.gov.bd contract)
// Portal is now a React SPA: /altcha/v1/challenge for ALTCHA, then POST
// /birth-death-verification-service/api/verification returning a PDF.
// ALTCHA is solved manually by the user (frontend/ALTCHA widget), not in PHP.
// ================================================================

/**
 * Shared handler for /birth/bdris/submit and /death/bdris/submit.
 * The route prefix selects recordType; the payload still carries it explicitly.
 * RBAC: enforce manage_births / manage_deaths per recordType.
 */
$bdrisVerificationHandler = function(string $recordType) use ($authService) {
    $authService->ensureCan($recordType === 'DEATH' ? 'manage_deaths' : 'manage_births');
    header('Content-Type: application/json; charset=utf-8');
    $ubrn       = $_POST['ubrn'] ?? '';
    // Input may be DD-MM-YYYY or YYYY-MM-DD; helper normalizes to YYYY-MM-DD
    $date       = $_POST['birthdate'] ?? '';
    $altcha     = $_POST['altcha'] ?? '';
    $nameEn     = $_POST['nameEn'] ?? '';
    $mobileNo   = $_POST['mobileNo'] ?? '';
    $email      = $_POST['email'] ?? '';
    $accountType = $_POST['accountType'] ?? 'BANGLADESH';

    if (!$ubrn || !$date || !$altcha) {
        echo json_encode(['ok' => false, 'error' => 'Missing required fields (record number, date, ALTCHA token)']);
        return;
    }

    try {
        $token = bdris_obtain_oauth_token(); // null when OAuth not configured
        $res = $recordType === 'DEATH'
            ? bdris_fetch_death_data($ubrn, $date, $altcha, $nameEn, $mobileNo, $email, $accountType, $token)
            : bdris_fetch_birth_data($ubrn, $date, $altcha, $nameEn, $mobileNo, $email, $accountType, $token);
        if (!$res || ($res['status'] ?? '') === 'error') {
            echo json_encode(['ok' => false, 'error' => $res['message'] ?? 'Fetch failed']);
            return;
        }
        echo json_encode([
            'ok'             => true,
            'pdf_data_uri'   => $res['pdf_data_uri'] ?? '',
            'pdf_bytes'      => $res['pdf_bytes'] ?? 0,
            'fields'         => $res['fields'] ?? [],
            'extracted_text' => $res['extracted_text'] ?? '',
        ]);
    } catch (\Throwable $e) {
        error_log('BDRIS submit error: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'সার্ভার ত্রুটি ঘটেছে।']);
    }
};

$router->get('/birth/bdris/init', function() use ($authService) {
    $authService->ensureCan('manage_births');
    header('Content-Type: application/json; charset=utf-8');
    try {
        $res = bdris_get_altcha_challenge();
        if (!$res || ($res['status'] ?? 'error') === 'error') {
            echo json_encode(['ok' => false, 'error' => $res['message'] ?? 'ALTCHA challenge fetch failed']);
            return;
        }
        echo json_encode([
            'ok'        => true,
            'challenge' => $res['challenge'] ?? []
        ]);
    } catch (\Throwable $e) {
        error_log('BDRIS init error: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'সার্ভার ত্রুটি ঘটেছে।']);
    }
});

$router->post('/birth/bdris/submit', function() use ($bdrisVerificationHandler) {
    $bdrisVerificationHandler('BIRTH');
});

$router->get('/death/bdris/init', function() use ($authService) {
    $authService->ensureCan('manage_deaths');
    header('Content-Type: application/json; charset=utf-8');
    try {
        $res = bdris_get_altcha_challenge();
        if (!$res || ($res['status'] ?? 'error') === 'error') {
            echo json_encode(['ok' => false, 'error' => $res['message'] ?? 'ALTCHA challenge fetch failed']);
            return;
        }
        echo json_encode([
            'ok'        => true,
            'challenge' => $res['challenge'] ?? []
        ]);
    } catch (\Throwable $e) {
        error_log('BDRIS death init error: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'সার্ভার ত্রুটি ঘটেছে।']);
    }
});

$router->post('/death/bdris/submit', function() use ($bdrisVerificationHandler) {
    $bdrisVerificationHandler('DEATH');
});

// ================================================================
// DEATH ROUTES
// ================================================================

$router->get('/death', function() use ($twig, $authService) {
    $authService->ensureCan('manage_deaths');
    echo $twig->render('pdf/death/list.twig', [
        'title' => 'মৃত্যু নিবন্ধন তালিকা',
        'header_title' => 'মৃত্যু নিবন্ধন তালিকা'
    ]);
});

$router->get('/api/deaths', function() use ($birthService, $authService) {
    $authService->ensureCan('manage_deaths');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($birthService->formatDeathList(), JSON_UNESCAPED_UNICODE);
});

$router->get('/death/form', function() use ($twig, $authService) {
    $authService->ensureCan('manage_deaths');
    echo $twig->render('pdf/death/form.twig', [
        'title' => 'নতুন মৃত্যু নিবন্ধন ফরম',
        'header_title' => 'নতুন মৃত্যু নিবন্ধন ফরম',
        'death' => []
    ]);
});

$router->get('/death/edit/{id}', function($id) use ($twig, $birthModel, $authService) {
    $authService->ensureCan('manage_deaths');
    $death = $birthModel->getById((int)$id);
    if (!$death) {
        echo "<div class='alert alert-danger text-center my-5'>❌ মৃত্যু নিবন্ধন রেকর্ড পাওয়া যায়নি।</div>";
        return;
    }
    echo $twig->render('pdf/death/form.twig', [
        'title' => 'মৃত্যু নিবন্ধন সম্পাদনা',
        'header_title' => 'মৃত্যু নিবন্ধন সম্পাদনা',
        'death' => $death
    ]);
});

// POST : Death save - all processing delegated to BirthService
$router->post('/death/save', function() use ($birthService, $authService) {
    $authService->ensureCan('manage_deaths');
    header('Content-Type: application/json; charset=utf-8');
    try {
        $result = $birthService->saveDeath($_POST);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log('Birth/Death operation error: ' . $e->getMessage());
        echo json_encode([
            'alert' => ['type' => 'danger', 'message' => '⚠️ সার্ভার ত্রুটি ঘটেছে।']
        ], JSON_UNESCAPED_UNICODE);
    }
});

// GET : Death PDF - all processing delegated to BirthService
$router->get('/death/pdf/{id}', function($id) use ($birthService, $authService) {
    $authService->ensureCan('manage_deaths');
    $birthService->generateDeathPdf((int)$id);
});

// POST : Death delete
$router->post('/death/delete/{id}', function($id) use ($birthService, $authService) {
    $authService->ensureCan('manage_deaths');
    header('Content-Type: application/json; charset=utf-8');
    try {
        $result = $birthService->deleteBirth((int)$id);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log('Birth/Death operation error: ' . $e->getMessage());
        echo json_encode([
            'alert' => ['type' => 'danger', 'message' => '⚠️ সার্ভার ত্রুটি ঘটেছে।']
        ], JSON_UNESCAPED_UNICODE);
    }
});
