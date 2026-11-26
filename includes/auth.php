<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

function current_user(mysqli $conn): ?array
{
    static $cached = false;
    static $user = null;

    if ($cached) {
        return $user;
    }
    $cached = true;

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $uid = (int)$_SESSION['user_id'];
    $sql = "SELECT u.id, u.email, u.phone, u.first_name, u.last_name,
                   r.name AS role_name,
                   l.name AS loyalty_name, l.discount_percent
            FROM users u
            JOIN roles r ON r.id = u.role_id
            JOIN loyalty_levels l ON l.id = u.loyalty_id
            WHERE u.id = ?
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $stmt->close();

    if (!$row) {
        unset($_SESSION['user_id']);
        return null;
    }

    $user = $row;
    return $user;
}

function cart_total_items(mysqli $conn, int $userId): int
{
    $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) AS cnt FROM cart_items WHERE user_id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($row['cnt'] ?? 0);
}

function recalculate_user_loyalty(mysqli $conn, int $userId): void
{
    $sqlSpent = "SELECT COALESCE(SUM(oi.quantity * oi.unit_price * (100 - o.discount_percent) / 100), 0) AS spent
                 FROM orders o
                 JOIN order_items oi ON oi.order_id = o.id
                 WHERE o.user_id = ? AND o.status != 'cancelled'";
    $stmt = $conn->prepare($sqlSpent);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $spent = (float)($stmt->get_result()->fetch_assoc()['spent'] ?? 0);
    $stmt->close();

    $stmtLvl = $conn->prepare("SELECT id FROM loyalty_levels WHERE min_total_spent <= ? ORDER BY min_total_spent DESC LIMIT 1");
    $stmtLvl->bind_param('d', $spent);
    $stmtLvl->execute();
    $lvl = $stmtLvl->get_result()->fetch_assoc();
    $stmtLvl->close();

    if ($lvl) {
        $lid = (int)$lvl['id'];
        $upd = $conn->prepare("UPDATE users SET loyalty_id = ? WHERE id = ? AND loyalty_id < ?");
        $upd->bind_param('iii', $lid, $userId, $lid);
        $upd->execute();
        $upd->close();
    }
}
