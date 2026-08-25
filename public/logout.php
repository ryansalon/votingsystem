<?php
require_once __DIR__ . '/../config/bootstrap.php';

$wasLoggedIn = is_logged_in_user() || !empty($_SESSION['student_id']);

destroy_session_and_redirect('index.php?logged_out=1');
