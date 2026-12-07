<?php
/**
 * controllers/UnionController.php
 * 
 * Union management routes - uses UnionModel for all database logic.
 * No helper functions or DB logic in this controller.
 */

global $router, $twig, $mysqli;

$authService = new AuthService($mysqli);
$unionModel = new UnionModel($mysqli);

// ================================================================
// LIST
// ================================================================
$router->get('/unions', function () use ($twig, $unionModel, $authService) {
    $authService->ensureCan('manage_unions', 'unions');

    $search  = trim((string)($_GET['search'] ?? ''));
    $sortBy  = $_GET['sortBy'] ?? 'union_name_bn';
    $sortDir = $_GET['sortDir'] ?? 'ASC';
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $limit   = max(1, min(100, (int)($_GET['limit'] ?? 10)));

    $filters = [
        'division'   => trim((string)($_GET['division'] ?? '')),
        'district'   => trim((string)($_GET['district'] ?? '')),
        'upazila'    => trim((string)($_GET['upazila'] ?? '')),
        'status'     => isset($_GET['status']) && $_GET['status'] !== '' ? (string)$_GET['status'] : '',
        'ward_count' => isset($_GET['ward_count']) && $_GET['ward_count'] !== '' ? (int)$_GET['ward_count'] : '',
    ];

    $result        = $unionModel->fetchAllUnions($search, $sortBy, $sortDir, $page, $limit, $filters);
    $filterOptions = $unionModel->getFilterOptions();

    echo $twig->render('unions/index.twig', [
        'unions'        => $result['data'],
        'totalResults'  => $result['total'],
        'page'          => $page,
        'limit'         => $limit,
        'totalPages'    => max(1, (int)ceil($result['total'] / $limit)),
        'search'        => $search,
        'sortBy'        => $sortBy,
        'sortDir'       => $sortDir,
        'filters'       => $filters,
        'filterOptions' => $filterOptions,
        'status'        => '',
        'message'       => '',
        'title'         => 'ইউনিয়ন ব্যবস্থাপনা',
        'header_title'  => 'All Unions'
    ]);
});

// ================================================================
// ADD (FORM)
// ================================================================
$router->get('/unions/add', function () use ($twig, $authService) {
    $authService->ensureCan('manage_unions', 'unions');

    echo $twig->render('unions/add.twig', [
        'title'        => 'নতুন ইউনিয়ন তৈরি করুন',
        'header_title' => 'Create Union'
    ]);
});

// ================================================================
// ADD (POST)
// ================================================================
$router->post('/unions/add', function () use ($mysqli, $authService) {
    $authService->ensureCan('manage_unions', 'unions');

    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $service = new UnionService($mysqli);

    $errors = $service->validate($_POST);
    if ($errors) {
        if ($isAjax) {
            jsonResponse(false, 'ফর্ম ত্রুটি', implode(', ', $errors));
        }
        errorAlert('Form Error', implode(', ', $errors));
        header('Location: /unions/add');
        exit;
    }

    $settingService = new SettingService($mysqli);
    $unionCodeForFile = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['union_code'] ?? 'union') ?: 'union';
    if (!empty($_FILES['union_logo']['name']) && ($_FILES['union_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadRes = $settingService->uploadUnionLogo($_FILES['union_logo'], $unionCodeForFile, time());
        if ($uploadRes['status'] === 'success') {
            $_POST['logo_url'] = $uploadRes['path'];
        } else {
            if ($isAjax) {
                jsonResponse(false, 'ত্রুটি', $uploadRes['message'] ?? 'লোগো আপলোড ব্যর্থ হয়েছে');
            }
            errorAlert('Error', $uploadRes['message'] ?? 'Logo upload failed');
            header('Location: /unions/add');
            exit;
        }
    }
    if (!empty($_FILES['union_stamp_logo']['name']) && ($_FILES['union_stamp_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadRes = $settingService->uploadUnionStampLogo($_FILES['union_stamp_logo'], $unionCodeForFile, time());
        if ($uploadRes['status'] === 'success') {
            $_POST['stamp_logo_url'] = $uploadRes['path'];
        } else {
            if ($isAjax) {
                jsonResponse(false, 'ত্রুটি', $uploadRes['message'] ?? 'স্ট্যাম্প লোগো আপলোড ব্যর্থ হয়েছে');
            }
            errorAlert('Error', $uploadRes['message'] ?? 'Stamp logo upload failed');
            header('Location: /unions/add');
            exit;
        }
    }

    $result = $service->create($_POST);

    if ($result['success']) {
        if ($isAjax) {
            jsonResponse(true, 'সফল', 'ইউনিয়ন সফলভাবে তৈরি করা হয়েছে', [], '/unions');
        }
        successAlert('Success', $result['message']);
        header('Location: /unions');
    } else {
        if ($isAjax) {
            jsonResponse(false, 'ত্রুটি', 'ইউনিয়ন তৈরি করতে ব্যর্থ হয়েছে');
        }
        errorAlert('Error', $result['message']);
        header('Location: /unions/add');
    }
    exit;
});

// ================================================================
// EDIT (FORM)
// ================================================================
$router->get('/unions/edit/{id}', function ($id) use ($twig, $unionModel, $authService) {
    $authService->ensureCan('manage_unions', 'unions');

    $union = $unionModel->getById((int)$id);
    if (!$union) {
        errorAlert('Not Found', 'Union not found');
        header('Location: /unions');
        exit;
    }

    echo $twig->render('unions/edit.twig', [
        'union'        => $union,
        'title'        => 'ইউনিয়ন সম্পাদনা',
        'header_title' => 'Edit Union'
    ]);
});

// ================================================================
// VIEW
// ================================================================
$router->get('/unions/view/{id}', function ($id) use ($twig, $unionModel, $authService) {
    $authService->ensureCan('manage_unions', 'unions');

    $union = $unionModel->getById((int)$id);
    if (!$union) {
        errorAlert('Not Found', 'Union not found');
        header('Location: /unions');
        exit;
    }

    echo $twig->render('unions/view.twig', [
        'union'        => $union,
        'title'        => 'ইউনিয়নের বিবরণ',
        'header_title' => 'Union Details'
    ]);
});

// ================================================================
// UPDATE
// ================================================================
$router->post('/unions/edit/{id}', function ($id) use ($mysqli, $unionModel, $authService) {
    $authService->ensureCan('manage_unions', 'unions');

    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    $service = new UnionService($mysqli);

    $existingUnion = $unionModel->getById((int)$id);
    if (!$existingUnion) {
        if ($isAjax) {
            jsonResponse(false, 'ত্রুটি', 'ইউনিয়ন পাওয়া যায়নি');
        }
        errorAlert('Not Found', 'Union not found');
        header('Location: /unions');
        exit;
    }

    $errors = $service->validate($_POST);
    if ($errors) {
        if ($isAjax) {
            jsonResponse(false, 'ফর্ম ত্রুটি', implode(', ', $errors));
        }
        errorAlert('Form Error', implode(', ', $errors));
        header("Location: /unions/edit/{$id}");
        exit;
    }

    if (!isset($_POST['logo_url']) || $_POST['logo_url'] === '') {
        $_POST['logo_url'] = $existingUnion['logo_url'] ?? '';
    }
    if (!isset($_POST['stamp_logo_url']) || $_POST['stamp_logo_url'] === '') {
        $_POST['stamp_logo_url'] = $existingUnion['stamp_logo_url'] ?? '';
    }

    $settingService = new SettingService($mysqli);
    $unionCodeForFile = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['union_code'] ?? $existingUnion['union_code'] ?? 'union') ?: 'union';
    if (!empty($_FILES['union_logo']['name']) && ($_FILES['union_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadRes = $settingService->uploadUnionLogo($_FILES['union_logo'], $unionCodeForFile, (int)$id);
        if ($uploadRes['status'] === 'success') {
            $_POST['logo_url'] = $uploadRes['path'];
        } else {
            if ($isAjax) {
                jsonResponse(false, 'ত্রুটি', $uploadRes['message'] ?? 'লোগো আপলোড ব্যর্থ হয়েছে');
            }
            errorAlert('Error', $uploadRes['message'] ?? 'Logo upload failed');
            header("Location: /unions/edit/{$id}");
            exit;
        }
    }
    if (!empty($_FILES['union_stamp_logo']['name']) && ($_FILES['union_stamp_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadRes = $settingService->uploadUnionStampLogo($_FILES['union_stamp_logo'], $unionCodeForFile, (int)$id);
        if ($uploadRes['status'] === 'success') {
            $_POST['stamp_logo_url'] = $uploadRes['path'];
        } else {
            if ($isAjax) {
                jsonResponse(false, 'ত্রুটি', $uploadRes['message'] ?? 'স্ট্যাম্প লোগো আপলোড ব্যর্থ হয়েছে');
            }
            errorAlert('Error', $uploadRes['message'] ?? 'Stamp logo upload failed');
            header("Location: /unions/edit/{$id}");
            exit;
        }
    }

    $result = $service->update((int)$id, $_POST);

    if ($result['success']) {
        if ($isAjax) {
            jsonResponse(true, 'সফল', 'ইউনিয়ন সফলভাবে আপডেট করা হয়েছে', [], "/unions");
        }
        successAlert('Updated', $result['message']);
    } else {
        if ($isAjax) {
            jsonResponse(false, 'ত্রুটি', 'আপডেট করতে ব্যর্থ হয়েছে');
        }
        errorAlert('Error', $result['message']);
    }

    header("Location: /unions/edit/{$id}");
    exit;
});

// ================================================================
// TOGGLE STATUS
// ================================================================
$router->post('/unions/{id}/toggle-status', function ($id) use ($unionModel, $authService) {
    $authService->ensureCan('manage_unions', 'unions');
    header('Content-Type: application/json');

    $union = $unionModel->getById((int)$id);
    if (!$union) {
        echo json_encode(['success' => false, 'message' => 'ইউনিয়ন পাওয়া যায়নি।']);
        exit;
    }

    $newStatus = ((int)($union['is_active'] ?? 0) === 1) ? 0 : 1;
    $updated = $unionModel->setActiveStatus((int)$id, $newStatus);

    if (!$updated) {
        echo json_encode(['success' => false, 'message' => 'স্ট্যাটাস আপডেট করা যায়নি।']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'is_active' => $newStatus,
        'message' => $newStatus === 1 ? 'ইউনিয়ন সক্রিয় করা হয়েছে।' : 'ইউনিয়ন নিষ্ক্রিয় করা হয়েছে।',
    ]);
    exit;
});

// ================================================================
// DELETE
// ================================================================
$router->post('/unions/delete/{id}', function ($id) use ($mysqli, $authService) {
    $authService->ensureCan('manage_unions', 'unions');
    header('Content-Type: application/json');

    $service = new UnionService($mysqli);
    $result = $service->delete((int)$id);

    if ($result['success']) {
        echo json_encode([
            'success' => true,
            'alert' => [
                'title'   => 'সফল',
                'message' => $result['message'],
                'type'    => 'success'
            ],
            'redirect' => '/unions'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'alert' => [
                'title'   => 'ত্রুটি',
                'message' => $result['message'],
                'type'    => 'error'
            ]
        ]);
    }
    exit;
});
