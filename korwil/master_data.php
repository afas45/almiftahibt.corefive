<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('korwil');
header("Location: " . BASE_URL . "/korwil/mmu.php");
exit;
