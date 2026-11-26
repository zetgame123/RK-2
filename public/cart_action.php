<?php

$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: shop.php');
    exit;
}

$user = current_user($conn);
$back = $_POST['redirect'] ?? 'shop.php';
if (!preg_match('/^[a-zA-Z0-9_\-\.?=&\/#]+$/', $back) || str_starts_with($back, '//')) {
    $back = 'shop.php';
}

if (!$user) {
    $_SESSION['auth_error'] = 'Авторизуйтесь, чтобы добавлять товары в список покупок.';
    $_SESSION['auth_tab'] = 'login';
    header('Location: ' . $back);
    exit;
}

$uid = (int)$user['id'];
$action = $_POST['action'] ?? 'add';
$productId = (int)($_POST['product_id'] ?? 0);

if ($action === 'clear') {
    $del = $conn->prepare("DELETE FROM cart_items WHERE user_id = ?");
    $del->bind_param('i', $uid);
    $del->execute();
    $del->close();

    $_SESSION['flash_success'] = 'Список покупок очищен.';
    header('Location: cart.php');
    exit;
}

if ($productId <= 0) {
    header('Location: ' . $back);
    exit;
}

$stmtProd = $conn->prepare("SELECT id, name, stock FROM products WHERE id = ? LIMIT 1");
$stmtProd->bind_param('i', $productId);
$stmtProd->execute();
$product = $stmtProd->get_result()->fetch_assoc();
$stmtProd->close();

if (!$product) {
    $_SESSION['flash_error'] = 'Товар не найден.';
    header('Location: ' . $back);
    exit;
}

if ($action === 'add') {
    $qtyToAdd = max(1, (int)($_POST['quantity'] ?? 1));
    $stock = (int)$product['stock'];

    if ($stock <= 0) {
        $_SESSION['flash_error'] = 'К сожалению, этого товара сейчас нет в наличии.';
        header('Location: ' . $back);
        exit;
    }

    $stmtCur = $conn->prepare("SELECT quantity FROM cart_items WHERE user_id = ? AND product_id = ? LIMIT 1");
    $stmtCur->bind_param('ii', $uid, $productId);
    $stmtCur->execute();
    $existing = $stmtCur->get_result()->fetch_assoc();
    $stmtCur->close();

    $newQty = min($stock, ($existing ? (int)$existing['quantity'] : 0) + $qtyToAdd);

    if ($existing) {
        $upd = $conn->prepare("UPDATE cart_items SET quantity = ? WHERE user_id = ? AND product_id = ?");
        $upd->bind_param('iii', $newQty, $uid, $productId);
        $upd->execute();
        $upd->close();
    } else {
        $ins = $conn->prepare("INSERT INTO cart_items (user_id, product_id, quantity) VALUES (?, ?, ?)");
        $ins->bind_param('iii', $uid, $productId, $newQty);
        $ins->execute();
        $ins->close();
    }

    $_SESSION['flash_success'] = 'Товар «' . $product['name'] . '» добавлен в список покупок.';
    header('Location: ' . $back);
    exit;
}

if ($action === 'update') {
    $qty = (int)($_POST['quantity'] ?? 1);
    if ($qty <= 0) {
        $del = $conn->prepare("DELETE FROM cart_items WHERE user_id = ? AND product_id = ?");
        $del->bind_param('ii', $uid, $productId);
        $del->execute();
        $del->close();
    } else {
        $qty = min((int)$product['stock'], $qty);
        if ($qty <= 0) {
            $del = $conn->prepare("DELETE FROM cart_items WHERE user_id = ? AND product_id = ?");
            $del->bind_param('ii', $uid, $productId);
            $del->execute();
            $del->close();
        } else {
            $upd = $conn->prepare("UPDATE cart_items SET quantity = ? WHERE user_id = ? AND product_id = ?");
            $upd->bind_param('iii', $qty, $uid, $productId);
            $upd->execute();
            $upd->close();
        }
    }
    header('Location: ' . $back);
    exit;
}

if ($action === 'remove') {
    $del = $conn->prepare("DELETE FROM cart_items WHERE user_id = ? AND product_id = ?");
    $del->bind_param('ii', $uid, $productId);
    $del->execute();
    $del->close();

    $_SESSION['flash_success'] = 'Позиция убрана из списка покупок.';
    header('Location: ' . $back);
    exit;
}

header('Location: ' . $back);
exit;
