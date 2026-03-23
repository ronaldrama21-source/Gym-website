<?php
require_once __DIR__ . '/../functions.php';

// Check if user is logged in
if (!is_logged_in()) {
    redirect('../login.php');
}

// Redirect to navigation page
redirect('navigation.php');
?>