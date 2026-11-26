<?php
$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/auth.php';

$postUser = current_user($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    if (!$postUser) {
        header('Location: cart.php');
        exit;
    }

    $uid = (int)$postUser['id'];
    $address = trim($_POST['address'] ?? '');
    $comment = trim($_POST['comment'] ?? '');

    if (mb_strlen($address) < 5) {
        $_SESSION['flash_error'] = 'Укажите корректный адрес доставки или пункт выдачи (не короче 5 символов).';
        header('Location: cart.php');
        exit;
    }

    $conn->begin_transaction();
    try {
        $cartStmt = $conn->prepare(
            "SELECT ci.product_id, ci.quantity, p.name, p.price, p.stock
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.user_id = ?
             FOR UPDATE"
        );
        $cartStmt->bind_param('i', $uid);
        $cartStmt->execute();
        $items = $cartStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $cartStmt->close();

        if (!$items) {
            $conn->rollback();
            $_SESSION['flash_error'] = 'Ваш список покупок пуст.';
            header('Location: cart.php');
            exit;
        }

        foreach ($items as $it) {
            if ((int)$it['quantity'] > (int)$it['stock']) {
                $conn->rollback();
                $_SESSION['flash_error'] = 'Недостаточно товара «' . $it['name'] . '» на складе (доступно: ' . (int)$it['stock'] . ' шт.).';
                header('Location: cart.php');
                exit;
            }
        }

        $discount = (int)$postUser['discount_percent'];
        $commentVal = $comment !== '' ? $comment : null;

        $ordStmt = $conn->prepare(
            "INSERT INTO orders (user_id, status, address, discount_percent, comment)
             VALUES (?, 'new', ?, ?, ?)"
        );
        $ordStmt->bind_param('isis', $uid, $address, $discount, $commentVal);
        $ordStmt->execute();
        $newOrderId = (int)$ordStmt->insert_id;
        $ordStmt->close();

        $itemIns = $conn->prepare(
            "INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)"
        );
        $stockUpd = $conn->prepare(
            "UPDATE products SET stock = stock - ? WHERE id = ?"
        );

        foreach ($items as $it) {
            $pid = (int)$it['product_id'];
            $qty = (int)$it['quantity'];
            $uPrice = (float)$it['price'];

            $itemIns->bind_param('iiid', $newOrderId, $pid, $qty, $uPrice);
            $itemIns->execute();

            $stockUpd->bind_param('ii', $qty, $pid);
            $stockUpd->execute();
        }
        $itemIns->close();
        $stockUpd->close();

        $clrStmt = $conn->prepare("DELETE FROM cart_items WHERE user_id = ?");
        $clrStmt->bind_param('i', $uid);
        $clrStmt->execute();
        $clrStmt->close();

        recalculate_user_loyalty($conn, $uid);

        $conn->commit();

        $_SESSION['flash_success'] = 'Заказ №' . $newOrderId . ' успешно оформлен!';
        header('Location: cart.php#orders');
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION['flash_error'] = 'Не удалось оформить заказ. Попробуйте ещё раз.';
        header('Location: cart.php');
        exit;
    }
}

$pageTitle = 'Список покупок';
require_once $incDir . '/header.php';

if (!$user):
?>
<div class="container">
    <section class="card-box empty-catalog-box">
        <h1>Список покупок доступен после входа</h1>
        <p>Войдите в аккаунт или зарегистрируйтесь, чтобы сохранять комплектующие в персональный список и оформлять заказы со скидкой.</p>
        <div style="display: inline-flex; gap: 10px;">
            <button type="button" class="btn btn-primary js-open-auth" data-tab="login">Войти</button>
            <button type="button" class="btn btn-outline js-open-auth" data-tab="register">Регистрация</button>
        </div>
    </section>
</div>
<?php
require_once $incDir . '/footer.php';
exit;
endif;

$uid = (int)$user['id'];

$cartSql = "SELECT ci.product_id, ci.quantity,
                   p.name, p.price, p.stock, c.name AS category_name,
                   (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.sort_order ASC LIMIT 1) AS cover_image
            FROM cart_items ci
            JOIN products p ON p.id = ci.product_id
            JOIN categories c ON c.id = p.category_id
            WHERE ci.user_id = ?
            ORDER BY p.name ASC";
$cStmt = $conn->prepare($cartSql);
$cStmt->bind_param('i', $uid);
$cStmt->execute();
$cartItems = $cStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$cStmt->close();

$subtotal = 0.0;
$totalUnits = 0;
foreach ($cartItems as $ci) {
    $subtotal += (float)$ci['price'] * (int)$ci['quantity'];
    $totalUnits += (int)$ci['quantity'];
}

$discountPercent = (int)$user['discount_percent'];
$discountAmount = $discountPercent > 0 ? round($subtotal * $discountPercent / 100) : 0.0;
$finalTotal = max(0, $subtotal - $discountAmount);

$ordersSql = "SELECT o.id, o.created_at, o.status, o.address, o.discount_percent, o.comment
              FROM orders o
              WHERE o.user_id = ?
              ORDER BY o.created_at DESC, o.id DESC";
$oStmt = $conn->prepare($ordersSql);
$oStmt->bind_param('i', $uid);
$oStmt->execute();
$orders = $oStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$oStmt->close();

$orderItemsByOrder = [];
if ($orders) {
    $oiSql = "SELECT oi.order_id, oi.product_id, oi.quantity, oi.unit_price, p.name,
                     r.id AS review_id
              FROM order_items oi
              JOIN products p ON p.id = oi.product_id
              LEFT JOIN reviews r ON r.order_id = oi.order_id AND r.product_id = oi.product_id
              JOIN orders o ON o.id = oi.order_id
              WHERE o.user_id = ?
              ORDER BY oi.order_id DESC";
    $oiStmt = $conn->prepare($oiSql);
    $oiStmt->bind_param('i', $uid);
    $oiStmt->execute();
    foreach ($oiStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $orderItemsByOrder[(int)$row['order_id']][] = $row;
    }
    $oiStmt->close();
}

$statusLabels = [
    'new' => 'Новый',
    'processing' => 'В сборке',
    'completed' => 'Выполнен',
    'cancelled' => 'Отменён',
];
?>

<div class="container cart-page-layout">
    <div class="page-head cart-head-row">
        <div>
            <h1>Список покупок</h1>
            <p>Добавляйте нужные комплектующие, меняйте количество или оформите заказ.</p>
        </div>
        <?php if ($cartItems): ?>
            <form method="post" action="cart_action.php">
                <input type="hidden" name="action" value="clear">
                <button type="submit" class="btn btn-outline btn-sm">Очистить весь список</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$cartItems): ?>
        <section class="card-box empty-catalog-box">
            <h3>Ваш список покупок пока пуст</h3>
            <p>Перейдите в каталог, чтобы подобрать видеокарту, процессор или накопитель.</p>
            <a href="shop.php" class="btn btn-primary">Перейти в каталог</a>
        </section>
    <?php else: ?>
        <div class="cart-columns">
            <section class="card-box cart-items-panel">
                <?php foreach ($cartItems as $ci): ?>
                    <?php
                    $pid = (int)$ci['product_id'];
                    $qty = (int)$ci['quantity'];
                    $lineSum = (float)$ci['price'] * $qty;
                    ?>
                    <div class="cart-item-row">
                        <a href="product.php?id=<?= $pid ?>" class="cart-item-thumb">
                            <?php if (!empty($ci['cover_image'])): ?>
                                <img src="<?= e($ci['cover_image']) ?>" alt="<?= e($ci['name']) ?>">
                            <?php else: ?>
                                <span class="no-image-box">Нет фото</span>
                            <?php endif; ?>
                        </a>

                        <div class="cart-item-info">
                            <span class="product-cat-label"><?= e($ci['category_name']) ?></span>
                            <a href="product.php?id=<?= $pid ?>" class="cart-item-title"><?= e($ci['name']) ?></a>
                            <span class="cart-unit-price"><?= format_price((float)$ci['price']) ?> за шт. (на складе: <?= (int)$ci['stock'] ?>)</span>
                        </div>

                        <div class="cart-item-qty">
                            <form method="post" action="cart_action.php" class="qty-stepper-form">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="product_id" value="<?= $pid ?>">
                                <input type="hidden" name="redirect" value="cart.php">
                                <button type="submit" name="quantity" value="<?= $qty - 1 ?>" class="stepper-btn" title="Уменьшить">−</button>
                                <span class="stepper-val"><?= $qty ?></span>
                                <button type="submit" name="quantity" value="<?= $qty + 1 ?>" class="stepper-btn" <?= $qty >= (int)$ci['stock'] ? 'disabled' : '' ?> title="Увеличить">+</button>
                            </form>
                        </div>

                        <div class="cart-item-sum">
                            <strong><?= format_price($lineSum) ?></strong>
                            <form method="post" action="cart_action.php">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?= $pid ?>">
                                <input type="hidden" name="redirect" value="cart.php">
                                <button type="submit" class="cart-remove-link">Убрать</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </section>

            <aside class="card-box checkout-sidebar">
                <h2>Оформление заказа</h2>

                <div class="summary-lines">
                    <div class="summary-line">
                        <span>Товары (<?= $totalUnits ?> шт.)</span>
                        <span><?= format_price($subtotal) ?></span>
                    </div>
                    <div class="summary-line">
                        <span>Уровень «<?= e($user['loyalty_name']) ?>» (−<?= $discountPercent ?>%)</span>
                        <span class="<?= $discountAmount > 0 ? 'discount-val' : '' ?>">
                            <?= $discountAmount > 0 ? '−' . format_price($discountAmount) : '0 ₽' ?>
                        </span>
                    </div>
                    <div class="summary-line summary-total">
                        <span>Итого к оплате</span>
                        <strong><?= format_price($finalTotal) ?></strong>
                    </div>
                </div>

                <form method="post" action="cart.php" class="checkout-form">
                    <input type="hidden" name="action" value="checkout">

                    <label class="field-label">
                        <span>Адрес доставки или самовывоз</span>
                        <input type="text" name="address" required minlength="5" placeholder="г. Москва, ул. Прянишникова, д. 2А (самовывоз) или ваш адрес">
                    </label>

                    <label class="field-label">
                        <span>Комментарий к заказу (необязательно)</span>
                        <textarea name="comment" rows="2" placeholder="Пожелания по доставке или времени звонка"></textarea>
                    </label>

                    <button type="submit" class="btn btn-primary btn-block btn-lg">Подтвердить заказ</button>
                </form>
            </aside>
        </div>
    <?php endif; ?>

    <section class="orders-history-section" id="orders">
        <h2>Мои заказы (<?= count($orders) ?>)</h2>

        <?php if (!$orders): ?>
            <div class="card-box">
                <p style="margin: 0; color: var(--text-muted);">У вас пока нет оформленных заказов.</p>
            </div>
        <?php else: ?>
            <div class="orders-list">
                <?php foreach ($orders as $ord): ?>
                    <?php
                    $oid = (int)$ord['id'];
                    $oItems = $orderItemsByOrder[$oid] ?? [];
                    $rawSum = 0.0;
                    foreach ($oItems as $oi) {
                        $rawSum += (float)$oi['unit_price'] * (int)$oi['quantity'];
                    }
                    $ordDisc = (int)$ord['discount_percent'];
                    $ordTotal = round($rawSum * (100 - $ordDisc) / 100);
                    $stKey = $ord['status'];
                    $stText = $statusLabels[$stKey] ?? $stKey;
                    ?>
                    <article class="card-box order-card">
                        <div class="order-card-head">
                            <div>
                                <strong>Заказ №<?= $oid ?></strong>
                                <span class="order-date">от <?= date('d.m.Y H:i', strtotime($ord['created_at'])) ?></span>
                            </div>
                            <div class="order-head-right">
                                <span class="order-status-badge status-<?= e($stKey) ?>"><?= e($stText) ?></span>
                                <strong class="order-sum-label"><?= format_price($ordTotal) ?></strong>
                                <?php if ($ordDisc > 0): ?>
                                    <span class="loyalty-pill">скидка <?= $ordDisc ?>%</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="order-meta-info">
                            <span><strong>Адрес:</strong> <?= e($ord['address']) ?></span>
                            <?php if (!empty($ord['comment'])): ?>
                                <span><strong>Комментарий:</strong> <?= e($ord['comment']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="order-positions">
                            <?php foreach ($oItems as $oi): ?>
                                <div class="order-pos-row">
                                    <a href="product.php?id=<?= (int)$oi['product_id'] ?>" class="order-pos-name">
                                        <?= e($oi['name']) ?>
                                    </a>
                                    <span class="order-pos-qty">
                                        <?= (int)$oi['quantity'] ?> × <?= format_price((float)$oi['unit_price']) ?>
                                    </span>
                                    <span class="order-pos-review">
                                        <?php if ($stKey !== 'cancelled'): ?>
                                            <?php if (!empty($oi['review_id'])): ?>
                                                <span class="reviewed-tag">Отзыв оставлен</span>
                                            <?php else: ?>
                                                <a href="product.php?id=<?= (int)$oi['product_id'] ?>#reviews" class="btn btn-outline btn-sm">Оставить отзыв ★</a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once $incDir . '/footer.php'; ?>
