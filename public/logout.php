<?php
require_once __DIR__ . '/../config/bootstrap.php';

destroy_session_and_redirect('index.php?logged_out=1');

