<?php
require_once __DIR__ . '/functions.php';

// Only handle POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

// Check if user is logged in
if (!is_logged_in()) {
    http_response_code(401);
    exit('Not authenticated');
}

// Update session activity
update_session_activity();

// Return success response
header('Content-Type: application/json');
echo json_encode(['status' => 'success', 'timestamp' => time()]);
?>