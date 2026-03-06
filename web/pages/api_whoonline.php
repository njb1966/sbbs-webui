<?php
// PHP proxy for who's online API — merges BBS node users + web session users

header('Content-Type: application/json');

// Get BBS node users from Synchronet
$result = $api->getWhosOnline();

$nodes = [];
if (($result['success'] ?? false) && !empty($result['nodes'])) {
    $nodes = $result['nodes'];
}

// Get active web sessions
$webUsers = getActiveWebSessions();

// Deduplicate: if a user is on both a BBS node and the web, skip the web entry
$nodeHandles = [];
foreach ($nodes as $node) {
    $nodeHandles[strtolower($node['user'])] = true;
}

$filteredWeb = [];
foreach ($webUsers as $wu) {
    if (!isset($nodeHandles[strtolower($wu['user'])])) {
        $filteredWeb[] = $wu;
    }
}

$total = count($nodes) + count($filteredWeb);

echo json_encode([
    'success'   => true,
    'nodes'     => $nodes,
    'web_users' => $filteredWeb,
    'total'     => $total,
]);
