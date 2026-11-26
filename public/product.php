<?php
$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/auth.php';

$productId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_review') {
    $postUser = current_user($conn);
    $pid = (int)($_POST['product_id'] ?? 0);
    $orderId = (int)($_POST['order_id'] ?? 0);
    $rating = (int)($_POST['rating'] ?? 5);
    $commentText = trim($_POST['comment_text'] ?? '');

    if (!$postUser || $pid <= 0 || $orderId <= 0) {
        header('Location: product.php?id=' . $pid);
        exit;
    }

    if ($rating < 1 || $rating > 5 || mb_strlen($commentText) < 5) {
        $_SESSION['flash_error'] = 'Укажите оценку от 1 до 5 и напишите текст отзыва (не короче 5 символов).';
        header('Location: product.php?id=' . $pid . '#reviews');
        exit;
    }

    $uid = (int)$postUser['id'];
    $chkSql = "SELECT oi.order_id
               FROM order_items oi
               JOIN orders o ON o.id = oi.order_id
               LEFT JOIN reviews r ON r.order_id = oi.order_id AND r.product_id = oi.product_id
               WHERE oi.order_id = ? AND oi.product_id = ? AND o.user_id = ? AND o.status != 'cancelled' AND r.id IS NULL
               LIMIT 1";
    $chk = $conn->prepare($chkSql);
    $chk->bind_param('iii', $orderId, $pid, $uid);
    $chk->execute();
    $allowed = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$allowed) {
        $_SESSION['flash_error'] = 'Отзыв можно оставить только один раз по собственному заказу с этим товаром.';
        header('Location: product.php?id=' . $pid . '#reviews');
        exit;
    }

    $ins = $conn->prepare("INSERT INTO reviews (order_id, product_id, rating, comment_text) VALUES (?, ?, ?, ?)");
    $ins->bind_param('iiis', $orderId, $pid, $rating, $commentText);
    $ins->execute();
    $ins->close();

    $_SESSION['flash_success'] = 'Спасибо! Ваш отзыв опубликован.';
    header('Location: product.php?id=' . $pid . '#reviews');
    exit;
}

$stmt = $conn->prepare(
    "SELECT p.id, p.category_id, p.name, p.short_description, p.description, p.price, p.stock,
            c.name AS category_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
     WHERE p.id = ?
     LIMIT 1"
);
$stmt->bind_param('i', $productId);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    http_response_code(404);
    $pageTitle = 'Товар не найден';
    require_once $incDir . '/header.php';
    ?>
    <div class="container">
        <div class="card-box empty-catalog-box">
            <h1>Товар не найден</h1>
            <p>Возможно, ссылка устарела или позиция была удалена из каталога.</p>
            <a href="shop.php" class="btn btn-primary">Вернуться в каталог</a>
        </div>
    </div>
    <?php
    require_once $incDir . '/footer.php';
    exit;
}

$pageTitle = $product['name'];
require_once $incDir . '/header.php';

$imgStmt = $conn->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
$imgStmt->bind_param('i', $productId);
$imgStmt->execute();
$images = $imgStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$imgStmt->close();

$specStmt = $conn->prepare("SELECT spec_name, spec_value FROM product_specs WHERE product_id = ? ORDER BY spec_name ASC");
$specStmt->bind_param('i', $productId);
$specStmt->execute();
$specs = $specStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$specStmt->close();

$revStmt = $conn->prepare(
    "SELECT r.id, r.rating, r.comment_text, r.created_at, u.first_name, u.last_name
     FROM reviews r
     JOIN orders o ON o.id = r.order_id
     JOIN users u ON u.id = o.user_id
     WHERE r.product_id = ?
     ORDER BY r.created_at DESC"
);
$revStmt->bind_param('i', $productId);
$revStmt->execute();
$reviews = $revStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$revStmt->close();

$avgRating = 0.0;
if ($reviews) {
    $sum = array_sum(array_column($reviews, 'rating'));
    $avgRating = $sum / count($reviews);
}

$inCartQty = 0;
$availableOrderForReview = null;

if ($user) {
    $uid = (int)$user['id'];
    $cStmt = $conn->prepare("SELECT quantity FROM cart_items WHERE user_id = ? AND product_id = ? LIMIT 1");
    $cStmt->bind_param('ii', $uid, $productId);
    $cStmt->execute();
    $cRow = $cStmt->get_result()->fetch_assoc();
    $cStmt->close();
    $inCartQty = (int)($cRow['quantity'] ?? 0);

    $eligStmt = $conn->prepare(
        "SELECT oi.order_id, o.created_at
         FROM order_items oi
         JOIN orders o ON o.id = oi.order_id
         LEFT JOIN reviews r ON r.order_id = oi.order_id AND r.product_id = oi.product_id
         WHERE o.user_id = ? AND oi.product_id = ? AND o.status != 'cancelled' AND r.id IS NULL
         ORDER BY o.created_at DESC
         LIMIT 1"
    );
    $eligStmt->bind_param('ii', $uid, $productId);
    $eligStmt->execute();
    $availableOrderForReview = $eligStmt->get_result()->fetch_assoc();
    $eligStmt->close();
}

$price = (float)$product['price'];
$discountPercent = $user ? (int)$user['discount_percent'] : 0;
$discountedPrice = $discountPercent > 0 ? round($price * (100 - $discountPercent) / 100) : $price;
?>

<div class="container product-page">
    <nav class="breadcrumbs" aria-label="Хлебные крошки">
        <a href="index.php">Главная</a>
        <span>/</span>
        <a href="shop.php">Каталог</a>
        <span>/</span>
        <a href="shop.php?category=<?= (int)$product['category_id'] ?>"><?= e($product['category_name']) ?></a>
        <span>/</span>
        <span class="crumb-current"><?= e($product['name']) ?></span>
    </nav>

    <section class="product-top-grid card-box">
        <div class="product-gallery" id="productCarousel">
            <div class="gallery-main-stage">
                <?php if ($images): ?>
                    <?php foreach ($images as $idx => $img): ?>
                        <img
                            src="<?= e($img['image_path']) ?>"
                            alt="<?= e($product['name']) ?> — фото <?= $idx + 1 ?>"
                            class="gallery-main-img <?= $idx === 0 ? 'active' : '' ?>"
                            data-index="<?= $idx ?>"
                        >
                    <?php endforeach; ?>
                    <?php if (count($images) > 1): ?>
                        <button type="button" class="gallery-nav gallery-prev" aria-label="Предыдущее фото">&#10094;</button>
                        <button type="button" class="gallery-nav gallery-next" aria-label="Следующее фото">&#10095;</button>
                    <?php endif; ?>
                    <span class="zoom-hint">Нажмите на фото для увеличения</span>
                <?php else: ?>
                    <div class="no-image-box">Изображение отсутствует</div>
                <?php endif; ?>
            </div>

            <?php if (count($images) > 1): ?>
                <div class="gallery-thumbs">
                    <?php foreach ($images as $idx => $img): ?>
                        <button type="button" class="gallery-thumb-btn <?= $idx === 0 ? 'active' : '' ?>" data-index="<?= $idx ?>">
                            <img src="<?= e($img['image_path']) ?>" alt="Ракурс <?= $idx + 1 ?>">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="product-summary-col">
            <div class="product-meta-line">
                <a href="shop.php?category=<?= (int)$product['category_id'] ?>" class="product-cat-badge"><?= e($product['category_name']) ?></a>
                <?php if ($reviews): ?>
                    <a href="#reviews" class="rating-pill">★ <?= number_format($avgRating, 1, '.', '') ?> (отзывов: <?= count($reviews) ?>)</a>
                <?php else: ?>
                    <a href="#reviews" class="rating-pill rating-pill-muted">Отзывов пока нет</a>
                <?php endif; ?>
            </div>

            <h1 class="product-main-title"><?= e($product['name']) ?></h1>
            <p class="product-lead"><?= e($product['short_description']) ?></p>

            <div class="product-buy-box">
                <div class="buy-price-row">
                    <?php if ($discountPercent > 0): ?>
                        <div class="price-with-loyalty">
                            <span class="product-big-price"><?= format_price($discountedPrice) ?></span>
                            <span class="old-base-price"><?= format_price($price) ?></span>
                            <span class="loyalty-pill">Ваша скидка −<?= $discountPercent ?>%</span>
                        </div>
                    <?php else: ?>
                        <span class="product-big-price"><?= format_price($price) ?></span>
                    <?php endif; ?>
                </div>

                <div class="buy-stock-row">
                    <?php if ((int)$product['stock'] > 0): ?>
                        <span class="stock-indicator stock-indicator-ok">
                            В наличии у магазина: <strong><?= (int)$product['stock'] ?> шт.</strong>
                        </span>
                    <?php else: ?>
                        <span class="stock-indicator stock-indicator-empty">
                            Временно нет в наличии
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ((int)$product['stock'] > 0): ?>
                    <?php if ($user): ?>
                        <form method="post" action="cart_action.php" class="add-to-cart-form">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                            <input type="hidden" name="redirect" value="product.php?id=<?= (int)$product['id'] ?>">

                            <label class="qty-box">
                                <span>Кол-во:</span>
                                <input type="number" name="quantity" value="1" min="1" max="<?= (int)$product['stock'] ?>">
                            </label>

                            <button type="submit" class="btn btn-primary btn-lg">Добавить в список покупок</button>

                            <?php if ($inCartQty > 0): ?>
                                <a href="cart.php" class="btn btn-outline btn-lg">В списке (<?= $inCartQty ?> шт.) →</a>
                            <?php endif; ?>
                        </form>
                    <?php else: ?>
                        <div class="guest-buy-prompt">
                            <button type="button" class="btn btn-primary btn-lg js-open-auth" data-tab="login">
                                Войти и добавить в список покупок
                            </button>
                            <small>Список покупок и накопительная скидка доступны после авторизации.</small>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="product-details-grid">
        <section class="card-box product-description-box">
            <h2>Описание</h2>
            <p class="full-description-text"><?= nl2br(e($product['description'])) ?></p>
        </section>

        <section class="card-box product-specs-box">
            <h2>Технические характеристики</h2>
            <?php if ($specs): ?>
                <dl class="specs-table">
                    <?php foreach ($specs as $sp): ?>
                        <div class="spec-row">
                            <dt><?= e($sp['spec_name']) ?></dt>
                            <dd><?= e($sp['spec_value']) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            <?php else: ?>
                <p class="text-muted">Характеристики для данного товара уточняются.</p>
            <?php endif; ?>
        </section>
    </div>

    <section class="card-box reviews-section" id="reviews">
        <div class="reviews-header">
            <h2>Отзывы покупателей (<?= count($reviews) ?>)</h2>
            <?php if ($reviews): ?>
                <div class="reviews-avg">Средняя оценка: <strong>★ <?= number_format($avgRating, 1, '.', '') ?> / 5</strong></div>
            <?php endif; ?>
        </div>

        <?php if ($availableOrderForReview): ?>
            <form method="post" action="product.php?id=<?= (int)$product['id'] ?>" class="review-form">
                <input type="hidden" name="action" value="add_review">
                <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                <input type="hidden" name="order_id" value="<?= (int)$availableOrderForReview['order_id'] ?>">

                <h3>Оставить отзыв по заказу №<?= (int)$availableOrderForReview['order_id'] ?></h3>
                <div class="review-form-row">
                    <label class="field-label">
                        <span>Ваша оценка</span>
                        <select name="rating" required>
                            <option value="5">5 — Отлично</option>
                            <option value="4">4 — Хорошо</option>
                            <option value="3">3 — Нормально</option>
                            <option value="2">2 — Слабо</option>
                            <option value="1">1 — Плохо</option>
                        </select>
                    </label>
                </div>
                <label class="field-label">
                    <span>Впечатления от товара</span>
                    <textarea name="comment_text" rows="3" required minlength="5" placeholder="Расскажите о температурах, уровне шума или установке..."></textarea>
                </label>
                <div>
                    <button type="submit" class="btn btn-primary">Опубликовать отзыв</button>
                </div>
            </form>
        <?php endif; ?>

        <?php if ($reviews): ?>
            <div class="reviews-list">
                <?php foreach ($reviews as $rev): ?>
                    <article class="review-item">
                        <div class="review-item-head">
                            <strong><?= e($rev['first_name'] . ' ' . mb_substr($rev['last_name'], 0, 1) . '.') ?></strong>
                            <span class="review-stars"><?= str_repeat('★', (int)$rev['rating']) . str_repeat('☆', 5 - (int)$rev['rating']) ?></span>
                            <time class="review-date"><?= date('d.m.Y', strtotime($rev['created_at'])) ?></time>
                        </div>
                        <p class="review-body"><?= nl2br(e($rev['comment_text'])) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="no-reviews-note">По этому товару пока нет отзывов. Отзыв может оставить покупатель после оформления заказа.</p>
        <?php endif; ?>
    </section>
</div>

<div class="lightbox-backdrop" id="imageLightbox" aria-hidden="true">
    <button type="button" class="lightbox-close" id="closeLightbox" aria-label="Закрыть">&times;</button>
    <img src="" alt="Увеличенное изображение" id="lightboxImg">
</div>

<?php require_once $incDir . '/footer.php'; ?>
