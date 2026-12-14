<?php
session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: " . BASE_URL . "/login.php");
        exit;
    }
}

function ensureKorwilSchema(PDO $pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $colRole = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
        if ($colRole && strpos($colRole['Type'], "'korwil'") === false) {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin','mmu','juri','korwil') NOT NULL");
        }
        $colKorwil = $pdo->query("SHOW COLUMNS FROM users LIKE 'korwil'")->fetch();
        if (!$colKorwil) {
            $pdo->exec("ALTER TABLE users ADD COLUMN korwil VARCHAR(100) NULL AFTER mmu_id");
        }
    } catch (PDOException $e) {
        // Ignore if database user lacks ALTER privilege; schema must be migrated manually.
    }
}

function getKorwilName(PDO $pdo) {
    $korwil = trim($_SESSION['korwil'] ?? '');
    if ($korwil === '' && isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("SELECT korwil FROM users WHERE id = ? AND role = 'korwil'");
        $stmt->execute([$_SESSION['user_id']]);
        $korwil = trim((string)$stmt->fetchColumn());
        $_SESSION['korwil'] = $korwil;
    }
    return $korwil;
}

function requireRole($role) {
    requireLogin();
    if ($_SESSION['role'] !== $role) {
        // Redirect to their respective dashboard if they try to access wrong role page
        if ($_SESSION['role'] == 'admin') {
            header("Location: " . BASE_URL . "/admin/dashboard.php");
        } elseif ($_SESSION['role'] == 'mmu') {
            header("Location: " . BASE_URL . "/mmu/dashboard.php");
        } elseif ($_SESSION['role'] == 'juri') {
            header("Location: " . BASE_URL . "/juri/dashboard.php");
        } elseif ($_SESSION['role'] == 'korwil') {
            header("Location: " . BASE_URL . "/korwil/dashboard.php");
        }
        exit;
    }
}
?>
