<?php
$pageTitle = 'Каталог товаров';
$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/header.php';

$categories = $conn->query("SELECT id, name FROM categories ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);

$search = trim($_GET['q'] ?? '');
$categoryId = (int)($_GET['category'] ?? 0);
$sort = $_GET['sort'] ?? 'default';
$inStockOnly = isset($_GET['in_stock']) && $_GET['in_stock'] === '1';

$where = [];
$types = '';
$params = [];

if ($categoryId > 0) {
    $where[] = 'p.category_id = ?';
    $types .= 'i';
    $params[] = $categoryId;
}

if ($search !== '') {
    $where[] = '(p.name LIKE ? OR p.short_description LIKE ? OR p.description LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($inStockOnly) {
    $where[] = 'p.stock > 0';
}

$orderBy = match ($sort) {
    'price_asc' => 'p.price ASC',
    'price_desc' => 'p.price DESC',
    'name_asc' => 'p.name ASC',
    'rating_desc' => 'avg_rating DESC, p.id ASC',
    default => 'p.id ASC',
};

$sql = "SELECT p.id, p.name, p.short_description, p.price, p.stock,
               c.id AS category_id, c.name AS category_name,
               (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.sort_order ASC LIMIT 1) AS cover_image,
               COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id), 0) AS avg_rating,
               (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id) AS reviews_count
        FROM products p
        JOIN categories c ON c.id = p.category_id";

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY ' . $orderBy;

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$inCartIds = [];
if ($user) {
    $uid = (int)$user['id'];
    $cStmt = $conn->prepare("SELECT product_id, quantity FROM cart_items WHERE user_id = ?");
    $cStmt->bind_param('i', $uid);
    $cStmt->execute();
    foreach ($cStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $cRow) {
        $inCartIds[(int)$cRow['product_id']] = (int)$cRow['quantity'];
    }
    $cStmt->close();
}

$activeCategoryName = 'Все комплектующие';
foreach ($categories as $c) {
    if ((int)$c['id'] === $categoryId) {
        $activeCategoryName = $c['name'];
        break;
    }
}
?>

<div class="container">
    <div class="page-head catalog-head">
        <div>
            <h1><?= e($activeCategoryName) ?></h1>
            <p>Найдено позиций: <strong><?= count($products) ?></strong></p>
        </div>

        <div class="view-mode-switch" role="group" aria-label="Режим отображения">
            <button type="button" class="view-mode-btn active" data-view="table">Таблица</button>
            <button type="button" class="view-mode-btn" data-view="grid">Плитка</button>
        </div>
    </div>

    <section class="card-box catalog-filters">
        <form method="get" action="shop.php" class="filters-form">
            <div class="filter-group filter-search">
                <label class="field-label">
                    <span>Поиск по названию или описанию</span>
                    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Например: RTX 4070, AM5, DDR5...">
                </label>
            </div>

            <div class="filter-group">
                <label class="field-label">
                    <span>Категория</span>
                    <select name="category">
                        <option value="0">Все категории</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= (int)$cat['id'] === $categoryId ? 'selected' : '' ?>>
                                <?= e($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="filter-group">
                <label class="field-label">
                    <span>Сортировка</span>
                    <select name="sort">
                        <option value="default" <?= $sort === 'default' ? 'selected' : '' ?>>По умолчанию</option>
                        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Сначала дешевле</option>
                        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Сначала дороже</option>
                        <option value="rating_desc" <?= $sort === 'rating_desc' ? 'selected' : '' ?>>По рейтингу</option>
                        <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>По названию (А–Я)</option>
                    </select>
                </label>
            </div>

            <label class="stock-checkbox">
                <input type="checkbox" name="in_stock" value="1" <?= $inStockOnly ? 'checked' : '' ?>>
                <span>Только в наличии</span>
            </label>

            <div class="filter-buttons">
                <button type="submit" class="btn btn-primary">Применить</button>
                <?php if ($search !== '' || $categoryId > 0 || $sort !== 'default' || $inStockOnly): ?>
                    <a href="shop.php" class="btn btn-outline">Сбросить</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <?php if (!$products): ?>
        <div class="card-box empty-catalog-box">
            <h3>По вашему запросу ничего не найдено</h3>
            <p>Попробуйте изменить параметры поиска или выбрать другую категорию.</p>
            <a href="shop.php" class="btn btn-primary">Показать все товары</a>
        </div>
    <?php else: ?>

        <div id="catalogContainer" class="catalog-view-table">
            <div class="catalog-table-wrap card-box">
                <table class="catalog-table">
                    <thead>
                        <tr>
                            <th class="col-photo">Фото</th>
                            <th class="col-info">Наименование и краткое описание</th>
                            <th class="col-stock">Наличие</th>
                            <th class="col-price">Цена</th>
                            <th class="col-actions">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $item): ?>
                            <?php $pid = (int)$item['id']; ?>
                            <tr class="catalog-row">
                                <td class="col-photo">
                                    <a href="product.php?id=<?= $pid ?>" class="table-thumb-link">
                                        <?php if (!empty($item['cover_image'])): ?>
                                            <img src="<?= e($item['cover_image']) ?>" alt="<?= e($item['name']) ?>" loading="lazy">
                                        <?php else: ?>
                                            <span class="no-image-box">Нет фото</span>
                                        <?php endif; ?>
                                    </a>
                                </td>
                                <td class="col-info">
                                    <span class="product-cat-label"><?= e($item['category_name']) ?></span>
                                    <a href="product.php?id=<?= $pid ?>" class="table-product-title"><?= e($item['name']) ?></a>
                                    <p class="table-short-desc"><?= e($item['short_description']) ?></p>
                                    <?php if ((int)$item['reviews_count'] > 0): ?>
                                        <span class="rating-inline">★ <?= number_format((float)$item['avg_rating'], 1, '.', '') ?> (<?= (int)$item['reviews_count'] ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-stock">
                                    <?php if ((int)$item['stock'] > 0): ?>
                                        <span class="stock-ok">В наличии: <?= (int)$item['stock'] ?> шт.</span>
                                    <?php else: ?>
                                        <span class="stock-empty">Нет в наличии</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-price">
                                    <span class="table-price"><?= format_price((float)$item['price']) ?></span>
                                </td>
                                <td class="col-actions">
                                    <div class="row-actions">
                                        <a href="product.php?id=<?= $pid ?>" class="btn btn-outline btn-sm row-hover-detail">Открыть карточку</a>
                                        <?php if ((int)$item['stock'] > 0): ?>
                                            <?php if ($user): ?>
                                                <form method="post" action="cart_action.php">
                                                    <input type="hidden" name="action" value="add">
                                                    <input type="hidden" name="product_id" value="<?= $pid ?>">
                                                    <input type="hidden" name="redirect" value="<?= e($currentUri) ?>">
                                                    <button type="submit" class="btn btn-primary btn-sm">
                                                        <?= isset($inCartIds[$pid]) ? 'В списке (' . $inCartIds[$pid] . ')' : 'В список покупок' ?>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-primary btn-sm js-open-auth" data-tab="login">В список покупок</button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="catalog-grid-wrap product-row-grid">
                <?php foreach ($products as $item): ?>
                    <?php $pid = (int)$item['id']; ?>
                    <article class="product-card">
                        <a href="product.php?id=<?= $pid ?>" class="product-card-img-wrap">
                            <?php if (!empty($item['cover_image'])): ?>
                                <img src="<?= e($item['cover_image']) ?>" alt="<?= e($item['name']) ?>" loading="lazy">
                            <?php else: ?>
                                <div class="no-image-box">Нет фото</div>
                            <?php endif; ?>
                            <span class="hover-detail-btn">Открыть карточку</span>
                        </a>

                        <div class="product-card-body">
                            <span class="product-cat-label"><?= e($item['category_name']) ?></span>
                            <h3 class="product-card-title">
                                <a href="product.php?id=<?= $pid ?>"><?= e($item['name']) ?></a>
                            </h3>
                            <p class="product-card-short"><?= e($item['short_description']) ?></p>

                            <div class="product-card-footer">
                                <div class="price-and-stock">
                                    <span class="product-price"><?= format_price((float)$item['price']) ?></span>
                                    <?php if ((int)$item['stock'] > 0): ?>
                                        <span class="stock-ok">В наличии: <?= (int)$item['stock'] ?> шт.</span>
                                    <?php else: ?>
                                        <span class="stock-empty">Нет в наличии</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ((int)$item['stock'] > 0): ?>
                                    <?php if ($user): ?>
                                        <form method="post" action="cart_action.php">
                                            <input type="hidden" name="action" value="add">
                                            <input type="hidden" name="product_id" value="<?= $pid ?>">
                                            <input type="hidden" name="redirect" value="<?= e($currentUri) ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">
                                                <?= isset($inCartIds[$pid]) ? 'В списке (' . $inCartIds[$pid] . ')' : 'В список' ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-primary btn-sm js-open-auth" data-tab="login">В список</button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

    <?php endif; ?>
</div>

<?php require_once $incDir . '/footer.php'; ?>
