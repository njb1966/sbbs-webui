<?php
// PHP proxy for avatar API — browser can't reach localhost:8080 directly
requireLogin();

header('Content-Type: application/json');

$collection = $_GET['collection'] ?? '';

if ($collection !== '') {
    if (!preg_match('/^[\w.-]+\.bin$/i', $collection)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid collection filename']);
        exit;
    }
    $result = $api->getAvatarCollection($collection);
} else {
    $result = $api->getAvatarCollections();
}

echo json_encode($result);
