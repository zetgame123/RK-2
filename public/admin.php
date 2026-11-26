<?php
$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/auth.php';

$adminUser = current_user($conn);

if (!$adminUser || $adminUser['role_name'] !== 'admin') {
    http_response_code(403);
    $pageTitle = 'Доступ ограничен';
    require_once $incDir . '/header.php';
    ?>
    <div class="container">
        <section class="card-box empty-catalog-box">
            <h1>Доступ только для администратора</h1>
            <p>У вашей учётной записи нет прав на просмотр панели управления магазином.</p>
            <a href="index.php" class="btn btn-primary">На главную</a>
        </section>
    </div>
    <?php
    require_once $incDir . '/footer.php';
    exit;
}

function save_uploaded_product_images(mysqli $conn, int $productId, array $files): int
{
    if (empty($files['name']) || !is_array($files['name'])) {
        return 0;
    }

    $uploadDir = __DIR__ . '/assets/img/products';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $maxStmt = $conn->prepare("SELECT COALESCE(MAX(sort_order), 0) AS max_ord FROM product_images WHERE product_id = ?");
    $maxStmt->bind_param('i', $productId);
    $maxStmt->execute();
    $nextOrder = (int)($maxStmt->get_result()->fetch_assoc()['max_ord'] ?? 0) + 1;
    $maxStmt->close();

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $savedCount = 0;

    $insImg = $conn->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)");

    $count = count($files['name']);
    for ($i = 0; $i < $count; $i++) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }
        $tmpPath = $files['tmp_name'][$i] ?? '';
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            continue;
        }
        $mime = $finfo->file($tmpPath);
        if (!isset($allowedMime[$mime])) {
            continue;
        }

        $ext = $allowedMime[$mime];
        $fileName = 'prod-' . $productId . '-' . time() . '-' . ($i + 1) . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
        $destFull = $uploadDir . '/' . $fileName;

        if (move_uploaded_file($tmpPath, $destFull)) {
            $relPath = 'assets/img/products/' . $fileName;
            $insImg->bind_param('isi', $productId, $relPath, $nextOrder);
            $insImg->execute();
            $nextOrder++;
            $savedCount++;
        }
    }

    $insImg->close();
    return $savedCount;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['action'] ?? '';

    if ($postAction === 'add_category') {
        $catName = trim($_POST['category_name'] ?? '');
        if (mb_strlen($catName) < 2 || mb_strlen($catName) > 80) {
            $_SESSION['flash_error'] = 'Название категории должно быть от 2 до 80 символов.';
        } else {
            try {
                $stmt = $conn->prepare("INSERT INTO categories (name) VALUES (?)");
                $stmt->bind_param('s', $catName);
                $stmt->execute();
                $stmt->close();
                $_SESSION['flash_success'] = 'Категория «' . $catName . '» добавлена.';
            } catch (mysqli_sql_exception $e) {
                $_SESSION['flash_error'] = 'Такая категория уже существует.';
            }
        }
        header('Location: admin.php?tab=products');
        exit;
    }

    if ($postAction === 'save_product') {
        $editId = (int)($_POST['product_id'] ?? 0);
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $shortDesc = trim($_POST['short_description'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $stock = max(0, (int)($_POST['stock'] ?? 0));

        if ($categoryId <= 0 || $name === '' || $shortDesc === '' || $desc === '' || $price <= 0) {
            $_SESSION['flash_error'] = 'Заполните категорию, название, описания и корректную цену больше нуля.';
            header('Location: admin.php?tab=products' . ($editId > 0 ? '&edit=' . $editId : ''));
            exit;
        }

        $conn->begin_transaction();
        try {
            if ($editId > 0) {
                $upd = $conn->prepare(
                    "UPDATE products
                     SET category_id = ?, name = ?, short_description = ?, description = ?, price = ?, stock = ?
                     WHERE id = ?"
                );
                $upd->bind_param('isssdii', $categoryId, $name, $shortDesc, $desc, $price, $stock, $editId);
                $upd->execute();
                $upd->close();
                $targetProductId = $editId;
            } else {
                $ins = $conn->prepare(
                    "INSERT INTO products (category_id, name, short_description, description, price, stock)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $ins->bind_param('isssdi', $categoryId, $name, $shortDesc, $desc, $price, $stock);
                $ins->execute();
                $targetProductId = (int)$ins->insert_id;
                $ins->close();
            }

            $delSpecs = $conn->prepare("DELETE FROM product_specs WHERE product_id = ?");
            $delSpecs->bind_param('i', $targetProductId);
            $delSpecs->execute();
            $delSpecs->close();

            $specNames = $_POST['spec_name'] ?? [];
            $specValues = $_POST['spec_value'] ?? [];
            if (is_array($specNames) && is_array($specValues)) {
                $insSpec = $conn->prepare("INSERT INTO product_specs (product_id, spec_name, spec_value) VALUES (?, ?, ?)");
                $usedNames = [];
                foreach ($specNames as $idx => $sNameRaw) {
                    $sName = trim((string)$sNameRaw);
                    $sVal = trim((string)($specValues[$idx] ?? ''));
                    $keyLower = mb_strtolower($sName);
                    if ($sName !== '' && $sVal !== '' && !isset($usedNames[$keyLower])) {
                        $usedNames[$keyLower] = true;
                        $insSpec->bind_param('iss', $targetProductId, $sName, $sVal);
                        $insSpec->execute();
                    }
                }
                $insSpec->close();
            }

            if (!empty($_FILES['images'])) {
                save_uploaded_product_images($conn, $targetProductId, $_FILES['images']);
            }

            $conn->commit();
            $_SESSION['flash_success'] = $editId > 0 ? 'Товар обновлён.' : 'Новый товар добавлен в каталог.';
            header('Location: admin.php?tab=products');
            exit;
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $_SESSION['flash_error'] = 'Ошибка сохранения: возможно, товар с таким названием уже существует.';
            header('Location: admin.php?tab=products' . ($editId > 0 ? '&edit=' . $editId : ''));
            exit;
        }
    }

    if ($postAction === 'quick_stock_price') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $price = (float)($_POST['price'] ?? 0);
        $stock = max(0, (int)($_POST['stock'] ?? 0));

        if ($pid > 0 && $price > 0) {
            $upd = $conn->prepare("UPDATE products SET price = ?, stock = ? WHERE id = ?");
            $upd->bind_param('dii', $price, $stock, $pid);
            $upd->execute();
            $upd->close();
            $_SESSION['flash_success'] = 'Цена и остаток товара #' . $pid . ' обновлены.';
        }
        header('Location: admin.php?tab=products');
        exit;
    }

    if ($postAction === 'delete_image') {
        $imgId = (int)($_POST['image_id'] ?? 0);
        $pid = (int)($_POST['product_id'] ?? 0);

        $q = $conn->prepare("SELECT image_path FROM product_images WHERE id = ? AND product_id = ? LIMIT 1");
        $q->bind_param('ii', $imgId, $pid);
        $q->execute();
        $imgRow = $q->get_result()->fetch_assoc();
        $q->close();

        if ($imgRow) {
            $del = $conn->prepare("DELETE FROM product_images WHERE id = ?");
            $del->bind_param('i', $imgId);
            $del->execute();
            $del->close();

            if (str_starts_with($imgRow['image_path'], 'assets/img/products/prod-')) {
                $full = __DIR__ . '/' . $imgRow['image_path'];
                if (is_file($full)) {
                    @unlink($full);
                }
            }
            $_SESSION['flash_success'] = 'Изображение удалено.';
        }
        header('Location: admin.php?tab=products&edit=' . $pid);
        exit;
    }

    if ($postAction === 'delete_product') {
        $pid = (int)($_POST['product_id'] ?? 0);
        if ($pid > 0) {
            try {
                $del = $conn->prepare("DELETE FROM products WHERE id = ?");
                $del->bind_param('i', $pid);
                $del->execute();
                $del->close();
                $_SESSION['flash_success'] = 'Товар удалён из базы.';
            } catch (mysqli_sql_exception $e) {
                $_SESSION['flash_error'] = 'Нельзя удалить товар, который уже есть в оформленных заказах. Вы можете выставить ему остаток 0.';
            }
        }
        header('Location: admin.php?tab=products');
        exit;
    }

    if ($postAction === 'update_user') {
        $targetUid = (int)($_POST['user_id'] ?? 0);
        $roleId = (int)($_POST['role_id'] ?? 1);
        $loyaltyId = (int)($_POST['loyalty_id'] ?? 1);

        if ($targetUid > 0) {
            if ($targetUid === (int)$adminUser['id']) {
                $admRole = $conn->query("SELECT id FROM roles WHERE name = 'admin' LIMIT 1")->fetch_assoc();
                if ($admRole && $roleId !== (int)$admRole['id']) {
                    $_SESSION['flash_error'] = 'Нельзя снять права администратора со своего собственного аккаунта.';
                    header('Location: admin.php?tab=users');
                    exit;
                }
            }

            $upd = $conn->prepare("UPDATE users SET role_id = ?, loyalty_id = ? WHERE id = ?");
            $upd->bind_param('iii', $roleId, $loyaltyId, $targetUid);
            $upd->execute();
            $upd->close();
            $_SESSION['flash_success'] = 'Данные пользователя #' . $targetUid . ' сохранены.';
        }
        header('Location: admin.php?tab=users');
        exit;
    }

    if ($postAction === 'update_order_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $newStatus = $_POST['status'] ?? 'new';
        $allowedStatuses = ['new', 'processing', 'completed', 'cancelled'];

        if ($orderId > 0 && in_array($newStatus, $allowedStatuses, true)) {
            $conn->begin_transaction();
            try {
                $curStmt = $conn->prepare("SELECT user_id, status FROM orders WHERE id = ? FOR UPDATE");
                $curStmt->bind_param('i', $orderId);
                $curStmt->execute();
                $curOrd = $curStmt->get_result()->fetch_assoc();
                $curStmt->close();

                if ($curOrd && $curOrd['status'] !== $newStatus) {
                    $oldStatus = $curOrd['status'];
                    $ordUserId = (int)$curOrd['user_id'];

                    if ($oldStatus !== 'cancelled' && $newStatus === 'cancelled') {
                        $itStmt = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
                        $itStmt->bind_param('i', $orderId);
                        $itStmt->execute();
                        $oItems = $itStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                        $itStmt->close();

                        $retStock = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
                        foreach ($oItems as $oi) {
                            $q = (int)$oi['quantity'];
                            $p = (int)$oi['product_id'];
                            $retStock->bind_param('ii', $q, $p);
                            $retStock->execute();
                        }
                        $retStock->close();
                    } elseif ($oldStatus === 'cancelled' && $newStatus !== 'cancelled') {
                        $itStmt = $conn->prepare("SELECT oi.product_id, oi.quantity, p.stock, p.name FROM order_items oi JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ? FOR UPDATE");
                        $itStmt->bind_param('i', $orderId);
                        $itStmt->execute();
                        $oItems = $itStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                        $itStmt->close();

                        foreach ($oItems as $oi) {
                            if ((int)$oi['quantity'] > (int)$oi['stock']) {
                                throw new RuntimeException('Недостаточно остатка на складе для восстановления заказа (' . $oi['name'] . ').');
                            }
                        }

                        $subStock = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
                        foreach ($oItems as $oi) {
                            $q = (int)$oi['quantity'];
                            $p = (int)$oi['product_id'];
                            $subStock->bind_param('ii', $q, $p);
                            $subStock->execute();
                        }
                        $subStock->close();
                    }

                    $uOrd = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
                    $uOrd->bind_param('si', $newStatus, $orderId);
                    $uOrd->execute();
                    $uOrd->close();

                    recalculate_user_loyalty($conn, $ordUserId);
                }

                $conn->commit();
                $_SESSION['flash_success'] = 'Статус заказа №' . $orderId . ' обновлён.';
            } catch (Throwable $e) {
                $conn->rollback();
                $_SESSION['flash_error'] = $e instanceof RuntimeException ? $e->getMessage() : 'Ошибка смены статуса заказа.';
            }
        }
        header('Location: admin.php?tab=orders');
        exit;
    }

    if ($postAction === 'toggle_feedback') {
        $fbId = (int)($_POST['feedback_id'] ?? 0);
        $nextStatus = ($_POST['next_status'] ?? '') === 'resolved' ? 'resolved' : 'new';
        if ($fbId > 0) {
            $upd = $conn->prepare("UPDATE feedback_messages SET status = ? WHERE id = ?");
            $upd->bind_param('si', $nextStatus, $fbId);
            $upd->execute();
            $upd->close();
            $_SESSION['flash_success'] = 'Статус обращения обновлён.';
        }
        header('Location: admin.php?tab=feedback');
        exit;
    }
}

$tab = $_GET['tab'] ?? 'products';
if (!in_array($tab, ['products', 'users', 'orders', 'feedback'], true)) {
    $tab = 'products';
}

$pageTitle = 'Админ-панель';
require_once $incDir . '/header.php';

$counts = [
    'products' => (int)$conn->query("SELECT COUNT(*) AS c FROM products")->fetch_assoc()['c'],
    'users' => (int)$conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'],
    'orders' => (int)$conn->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()['c'],
    'feedback_new' => (int)$conn->query("SELECT COUNT(*) AS c FROM feedback_messages WHERE status = 'new'")->fetch_assoc()['c'],
];
?>

<div class="container admin-page">
    <div class="page-head">
        <h1>Панель администратора</h1>
        <p>Управление каталогом комплектующих, остатками, пользователями, заказами и обращениями.</p>
    </div>

    <nav class="admin-tabs">
        <a href="admin.php?tab=products" class="admin-tab-link <?= $tab === 'products' ? 'active' : '' ?>">
            Товары и склад (<?= $counts['products'] ?>)
        </a>
        <a href="admin.php?tab=users" class="admin-tab-link <?= $tab === 'users' ? 'active' : '' ?>">
            Пользователи (<?= $counts['users'] ?>)
        </a>
        <a href="admin.php?tab=orders" class="admin-tab-link <?= $tab === 'orders' ? 'active' : '' ?>">
            Заказы (<?= $counts['orders'] ?>)
        </a>
        <a href="admin.php?tab=feedback" class="admin-tab-link <?= $tab === 'feedback' ? 'active' : '' ?>">
            Обратная связь <?= $counts['feedback_new'] > 0 ? '(' . $counts['feedback_new'] . ' новых)' : '' ?>
        </a>
    </nav>

    <?php if ($tab === 'products'): ?>
        <?php
        $categories = $conn->query("SELECT id, name FROM categories ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);

        $editId = (int)($_GET['edit'] ?? 0);
        $editProduct = null;
        $editSpecs = [];
        $editImages = [];

        if ($editId > 0) {
            $eStmt = $conn->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
            $eStmt->bind_param('i', $editId);
            $eStmt->execute();
            $editProduct = $eStmt->get_result()->fetch_assoc();
            $eStmt->close();

            if ($editProduct) {
                $spStmt = $conn->prepare("SELECT spec_name, spec_value FROM product_specs WHERE product_id = ? ORDER BY spec_name ASC");
                $spStmt->bind_param('i', $editId);
                $spStmt->execute();
                $editSpecs = $spStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $spStmt->close();

                $imStmt = $conn->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order ASC");
                $imStmt->bind_param('i', $editId);
                $imStmt->execute();
                $editImages = $imStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $imStmt->close();
            }
        }

        $allProducts = $conn->query(
            "SELECT p.id, p.name, p.price, p.stock, c.name AS category_name,
                    (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.sort_order ASC LIMIT 1) AS cover_image,
                    (SELECT COUNT(*) FROM product_images pi WHERE pi.product_id = p.id) AS images_cnt
             FROM products p
             JOIN categories c ON c.id = p.category_id
             ORDER BY p.id DESC"
        )->fetch_all(MYSQLI_ASSOC);
        ?>

        <div class="admin-products-top">
            <section class="card-box admin-form-card">
                <div class="admin-card-title-row">
                    <h2><?= $editProduct ? 'Редактирование товара #' . (int)$editProduct['id'] : 'Добавить новый товар' ?></h2>
                    <?php if ($editProduct): ?>
                        <a href="admin.php?tab=products" class="btn btn-outline btn-sm">+ Новый товар</a>
                    <?php endif; ?>
                </div>

                <?php if ($editImages): ?>
                    <div class="existing-images-block">
                        <span class="field-caption">Загруженные фото в карусели:</span>
                        <div class="existing-images-list">
                            <?php foreach ($editImages as $im): ?>
                                <div class="existing-img-card">
                                    <img src="<?= e($im['image_path']) ?>" alt="">
                                    <form method="post" action="admin.php?tab=products">
                                        <input type="hidden" name="action" value="delete_image">
                                        <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                                        <input type="hidden" name="product_id" value="<?= (int)$editProduct['id'] ?>">
                                        <button type="submit" class="img-del-btn" title="Удалить фото">&times;</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="post" action="admin.php?tab=products" enctype="multipart/form-data" class="admin-product-form">
                    <input type="hidden" name="action" value="save_product">
                    <input type="hidden" name="product_id" value="<?= $editProduct ? (int)$editProduct['id'] : 0 ?>">

                    <div class="admin-form-grid-3">
                        <label class="field-label">
                            <span>Категория</span>
                            <select name="category_id" required>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>" <?= ($editProduct && (int)$editProduct['category_id'] === (int)$c['id']) ? 'selected' : '' ?>>
                                        <?= e($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label class="field-label">
                            <span>Цена (₽)</span>
                            <input type="number" name="price" step="0.01" min="1" required value="<?= $editProduct ? e((string)$editProduct['price']) : '' ?>" placeholder="45990">
                        </label>

                        <label class="field-label">
                            <span>Остаток на складе (шт.)</span>
                            <input type="number" name="stock" min="0" required value="<?= $editProduct ? (int)$editProduct['stock'] : 10 ?>">
                        </label>
                    </div>

                    <label class="field-label">
                        <span>Полное наименование модели</span>
                        <input type="text" name="name" required maxlength="150" value="<?= e($editProduct['name'] ?? '') ?>" placeholder="Например: Palit GeForce RTX 4070 Ti SUPER JetStream OC 16G">
                    </label>

                    <label class="field-label">
                        <span>Краткое описание (для таблицы каталога)</span>
                        <input type="text" name="short_description" required maxlength="255" value="<?= e($editProduct['short_description'] ?? '') ?>" placeholder="16 ГБ GDDR6X, 256 бит, PCIe 4.0, 3 вентилятора">
                    </label>

                    <label class="field-label">
                        <span>Подробное описание (для карточки товара)</span>
                        <textarea name="description" rows="3" required placeholder="Развёрнутое описание особенностей охлаждения, питания и применения..."><?= e($editProduct['description'] ?? '') ?></textarea>
                    </label>

                    <label class="field-label">
                        <span><?= $editProduct ? 'Добавить ещё фото в карусель (JPG, PNG, WebP)' : 'Фотографии товара для карусели (можно выбрать несколько файлов)' ?></span>
                        <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp">
                    </label>

                    <div class="specs-editor">
                        <div class="specs-editor-head">
                            <span>Характеристики товара</span>
                            <button type="button" class="btn btn-outline btn-sm" id="addSpecRowBtn">+ Добавить строку</button>
                        </div>

                        <div id="specsRowsContainer" class="specs-rows-list">
                            <?php
                            $rowsToRender = $editSpecs ?: [['spec_name' => '', 'spec_value' => ''], ['spec_name' => '', 'spec_value' => '']];
                            foreach ($rowsToRender as $sr):
                            ?>
                                <div class="spec-edit-row">
                                    <input type="text" name="spec_name[]" value="<?= e($sr['spec_name']) ?>" placeholder="Название (напр. Сокет)">
                                    <input type="text" name="spec_value[]" value="<?= e($sr['spec_value']) ?>" placeholder="Значение (напр. AM5)">
                                    <button type="button" class="btn btn-outline btn-sm js-remove-spec" title="Убрать строку">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary btn-lg">
                            <?= $editProduct ? 'Сохранить изменения' : 'Добавить товар в каталог' ?>
                        </button>
                    </div>
                </form>
            </section>

            <aside class="card-box admin-cat-card">
                <h2>Категории</h2>
                <form method="post" action="admin.php?tab=products" class="add-cat-form">
                    <input type="hidden" name="action" value="add_category">
                    <label class="field-label">
                        <span>Новая категория</span>
                        <input type="text" name="category_name" required maxlength="80" placeholder="Например: Охлаждение">
                    </label>
                    <button type="submit" class="btn btn-outline btn-block">Создать категорию</button>
                </form>

                <ul class="admin-cat-list">
                    <?php foreach ($categories as $c): ?>
                        <li>
                            <span>#<?= (int)$c['id'] ?></span>
                            <strong><?= e($c['name']) ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </aside>
        </div>

        <section class="card-box catalog-table-wrap" style="margin-top: 22px;">
            <table class="catalog-table admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Фото</th>
                        <th>Товар</th>
                        <th>Цена (₽) и остаток (шт.)</th>
                        <th>Управление</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allProducts as $ap): ?>
                        <?php $pid = (int)$ap['id']; ?>
                        <tr>
                            <td>#<?= $pid ?></td>
                            <td>
                                <div class="table-thumb-link">
                                    <?php if (!empty($ap['cover_image'])): ?>
                                        <img src="<?= e($ap['cover_image']) ?>" alt="">
                                    <?php else: ?>
                                        <span class="no-image-box">—</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="product-cat-label"><?= e($ap['category_name']) ?> · слайдов: <?= (int)$ap['images_cnt'] ?></span>
                                <a href="product.php?id=<?= $pid ?>" class="table-product-title"><?= e($ap['name']) ?></a>
                            </td>
                            <td>
                                <form method="post" action="admin.php?tab=products" class="quick-inline-form">
                                    <input type="hidden" name="action" value="quick_stock_price">
                                    <input type="hidden" name="product_id" value="<?= $pid ?>">
                                    <input type="number" name="price" step="0.01" min="1" value="<?= e((string)$ap['price']) ?>" class="inline-num-input" title="Цена">
                                    <input type="number" name="stock" min="0" value="<?= (int)$ap['stock'] ?>" class="inline-stock-input" title="Остаток">
                                    <button type="submit" class="btn btn-outline btn-sm">Ок</button>
                                </form>
                            </td>
                            <td>
                                <div class="admin-row-btns">
                                    <a href="admin.php?tab=products&edit=<?= $pid ?>" class="btn btn-outline btn-sm">Изменить</a>
                                    <form method="post" action="admin.php?tab=products" onsubmit="return confirm('Удалить этот товар?');">
                                        <input type="hidden" name="action" value="delete_product">
                                        <input type="hidden" name="product_id" value="<?= $pid ?>">
                                        <button type="submit" class="btn btn-danger-outline btn-sm">Удалить</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

    <?php elseif ($tab === 'users'): ?>
        <?php
        $roles = $conn->query("SELECT id, name FROM roles ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
        $loyalties = $conn->query("SELECT id, name, discount_percent FROM loyalty_levels ORDER BY min_total_spent ASC")->fetch_all(MYSQLI_ASSOC);

        $usersList = $conn->query(
            "SELECT u.id, u.role_id, u.loyalty_id, u.email, u.phone, u.first_name, u.last_name,
                    COALESCE((
                        SELECT SUM(oi.quantity * oi.unit_price * (100 - o.discount_percent) / 100)
                        FROM orders o
                        JOIN order_items oi ON oi.order_id = o.id
                        WHERE o.user_id = u.id AND o.status != 'cancelled'
                    ), 0) AS total_spent
             FROM users u
             ORDER BY u.id ASC"
        )->fetch_all(MYSQLI_ASSOC);
        ?>

        <section class="card-box catalog-table-wrap">
            <table class="catalog-table admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Покупатель</th>
                        <th>Контакты</th>
                        <th>Сумма покупок</th>
                        <th>Роль и уровень лояльности</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usersList as $uRow): ?>
                        <tr>
                            <td>#<?= (int)$uRow['id'] ?></td>
                            <td>
                                <strong><?= e($uRow['last_name'] . ' ' . $uRow['first_name']) ?></strong>
                                <?php if ((int)$uRow['id'] === (int)$adminUser['id']): ?>
                                    <span class="loyalty-pill">Вы</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($uRow['email']) ?></div>
                                <small style="color: var(--text-muted);"><?= e($uRow['phone']) ?></small>
                            </td>
                            <td><strong><?= format_price((float)$uRow['total_spent']) ?></strong></td>
                            <td>
                                <form method="post" action="admin.php?tab=users" class="quick-inline-form">
                                    <input type="hidden" name="action" value="update_user">
                                    <input type="hidden" name="user_id" value="<?= (int)$uRow['id'] ?>">

                                    <select name="role_id" class="inline-select">
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?= (int)$r['id'] ?>" <?= (int)$r['id'] === (int)$uRow['role_id'] ? 'selected' : '' ?>>
                                                <?= $r['name'] === 'admin' ? 'Администратор' : 'Пользователь' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                    <select name="loyalty_id" class="inline-select">
                                        <?php foreach ($loyalties as $l): ?>
                                            <option value="<?= (int)$l['id'] ?>" <?= (int)$l['id'] === (int)$uRow['loyalty_id'] ? 'selected' : '' ?>>
                                                <?= e($l['name']) ?> (<?= (int)$l['discount_percent'] ?>%)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                    <button type="submit" class="btn btn-primary btn-sm">Сохранить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

    <?php elseif ($tab === 'orders'): ?>
        <?php
        $allOrders = $conn->query(
            "SELECT o.id, o.user_id, o.created_at, o.status, o.address, o.discount_percent, o.comment,
                    u.first_name, u.last_name, u.email, u.phone
             FROM orders o
             JOIN users u ON u.id = o.user_id
             ORDER BY o.created_at DESC, o.id DESC"
        )->fetch_all(MYSQLI_ASSOC);

        $allOrderItems = [];
        if ($allOrders) {
            $oiRows = $conn->query(
                "SELECT oi.order_id, oi.product_id, oi.quantity, oi.unit_price, p.name
                 FROM order_items oi
                 JOIN products p ON p.id = oi.product_id"
            )->fetch_all(MYSQLI_ASSOC);
            foreach ($oiRows as $r) {
                $allOrderItems[(int)$r['order_id']][] = $r;
            }
        }
        ?>

        <?php if (!$allOrders): ?>
            <div class="card-box empty-catalog-box">
                <h3>Заказов пока нет</h3>
                <p>Оформленные покупателями заказы будут отображаться в этом разделе.</p>
            </div>
        <?php else: ?>
            <div class="orders-list">
                <?php foreach ($allOrders as $ord): ?>
                    <?php
                    $oid = (int)$ord['id'];
                    $items = $allOrderItems[$oid] ?? [];
                    $raw = 0.0;
                    foreach ($items as $it) {
                        $raw += (float)$it['unit_price'] * (int)$it['quantity'];
                    }
                    $disc = (int)$ord['discount_percent'];
                    $sum = round($raw * (100 - $disc) / 100);
                    ?>
                    <article class="card-box order-card">
                        <div class="order-card-head">
                            <div>
                                <strong>Заказ №<?= $oid ?></strong>
                                <span class="order-date"><?= date('d.m.Y H:i', strtotime($ord['created_at'])) ?></span>
                                <span class="order-buyer-inline">
                                    · <?= e($ord['last_name'] . ' ' . $ord['first_name']) ?> (<?= e($ord['phone']) ?>, <?= e($ord['email']) ?>)
                                </span>
                            </div>

                            <form method="post" action="admin.php?tab=orders" class="quick-inline-form">
                                <input type="hidden" name="action" value="update_order_status">
                                <input type="hidden" name="order_id" value="<?= $oid ?>">
                                <strong style="margin-right: 6px;"><?= format_price($sum) ?></strong>
                                <select name="status" class="inline-select">
                                    <option value="new" <?= $ord['status'] === 'new' ? 'selected' : '' ?>>Новый</option>
                                    <option value="processing" <?= $ord['status'] === 'processing' ? 'selected' : '' ?>>В сборке</option>
                                    <option value="completed" <?= $ord['status'] === 'completed' ? 'selected' : '' ?>>Выполнен</option>
                                    <option value="cancelled" <?= $ord['status'] === 'cancelled' ? 'selected' : '' ?>>Отменён</option>
                                </select>
                                <button type="submit" class="btn btn-primary btn-sm">Обновить</button>
                            </form>
                        </div>

                        <div class="order-meta-info">
                            <span><strong>Адрес:</strong> <?= e($ord['address']) ?></span>
                            <?php if (!empty($ord['comment'])): ?>
                                <span><strong>Комментарий:</strong> <?= e($ord['comment']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="order-positions">
                            <?php foreach ($items as $it): ?>
                                <div class="order-pos-row">
                                    <a href="product.php?id=<?= (int)$it['product_id'] ?>"><?= e($it['name']) ?></a>
                                    <span class="order-pos-qty"><?= (int)$it['quantity'] ?> × <?= format_price((float)$it['unit_price']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php elseif ($tab === 'feedback'): ?>
        <?php
        $messages = $conn->query(
            "SELECT f.id, f.subject, f.message, f.status, f.created_at,
                    u.first_name, u.last_name, u.email, u.phone
             FROM feedback_messages f
             JOIN users u ON u.id = f.user_id
             ORDER BY f.status ASC, f.created_at DESC"
        )->fetch_all(MYSQLI_ASSOC);
        ?>

        <?php if (!$messages): ?>
            <div class="card-box empty-catalog-box">
                <h3>Обращений пока нет</h3>
                <p>Сообщения с формы обратной связи будут приходить сюда.</p>
            </div>
        <?php else: ?>
            <div class="feedback-list">
                <?php foreach ($messages as $m): ?>
                    <article class="card-box feedback-card">
                        <div class="feedback-card-head">
                            <strong><?= e($m['subject']) ?></strong>
                            <span class="order-status-badge <?= $m['status'] === 'resolved' ? 'status-completed' : 'status-new' ?>">
                                <?= $m['status'] === 'resolved' ? 'Рассмотрено' : 'Новое' ?>
                            </span>
                            <span class="order-buyer-inline">
                                От: <?= e($m['first_name'] . ' ' . $m['last_name']) ?> (<?= e($m['email']) ?>, <?= e($m['phone']) ?>)
                            </span>
                            <time class="review-date"><?= date('d.m.Y H:i', strtotime($m['created_at'])) ?></time>
                        </div>
                        <p class="review-body" style="margin-bottom: 12px;"><?= nl2br(e($m['message'])) ?></p>
                        <form method="post" action="admin.php?tab=feedback">
                            <input type="hidden" name="action" value="toggle_feedback">
                            <input type="hidden" name="feedback_id" value="<?= (int)$m['id'] ?>">
                            <input type="hidden" name="next_status" value="<?= $m['status'] === 'resolved' ? 'new' : 'resolved' ?>">
                            <button type="submit" class="btn btn-outline btn-sm">
                                <?= $m['status'] === 'resolved' ? 'Вернуть в новые' : 'Отметить рассмотренным' ?>
                            </button>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once $incDir . '/footer.php'; ?>
