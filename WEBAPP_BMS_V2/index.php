<?php
require_once __DIR__ . '/inc/auth.php';
redirect(current_user() ? 'dashboard.php' : 'login.php');
