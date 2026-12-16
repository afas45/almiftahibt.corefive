<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
header("Location: " . BASE_URL . "/admin/mmu.php");
exit;
