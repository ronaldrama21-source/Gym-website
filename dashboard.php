<?php
require_once __DIR__ . '/functions.php';
require_login();

redirect(dashboard_path_by_role());