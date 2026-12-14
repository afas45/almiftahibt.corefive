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
        }
        exit;
    }
}
?>
