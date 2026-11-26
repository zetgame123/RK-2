<?php
$pageTitle = 'Главная';
$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/header.php';

$catRes = $conn->query("SELECT id, name FROM categories ORDER BY id ASC");
$categories = $catRes->fetch_all(MYSQLI_ASSOC);

$randSql = "SELECT p.id, p.name, p.short_description, p.price, p.stock, c.name AS category_name,
                   (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.sort_order ASC LIMIT 1) AS cover_image
            FROM products p
            JOIN categories c ON c.id = p.category_id
            ORDER BY RAND()
            LIMIT 8";
$randProducts = $conn->query($randSql)->fetch_all(MYSQLI_ASSOC);

$bannerCovers = [];
foreach ([1, 2, 5] as $bCatId) {
    $bRes = $conn->query(
        "SELECT pi.image_path
         FROM product_images pi
         JOIN products p ON p.id = pi.product_id
         WHERE p.category_id = {$bCatId} AND pi.sort_order = 1
         ORDER BY p.id ASC LIMIT 1"
    )->fetch_assoc();
    $bannerCovers[$bCatId] = $bRes['image_path'] ?? '';
}
?>

<div class="container home-layout">

    <section class="store-top-controls card-box" id="search-section">
        <form action="shop.php" method="get" class="search-bar-form">
            <input type="text" name="q" class="search-input" placeholder="Поиск по комплектующим: RTX 4070, Ryzen 7, DDR5, NVMe...">
            <button type="submit" class="btn btn-primary search-submit">Найти</button>
            <a href="shop.php" class="btn btn-outline">Весь каталог</a>
        </form>

        <div class="category-pills">
            <a href="shop.php" class="cat-pill cat-pill-all">Все категории</a>
            <?php foreach ($categories as $cat): ?>
                <a href="shop.php?category=<?= (int)$cat['id'] ?>" class="cat-pill">
                    <?= e($cat['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="promo-slider" id="promo" aria-label="Акции и предложения">
        <div class="slides-track">
            <div class="promo-slide active slide-theme-orange">
                <div class="promo-slide-content">
                    <span class="promo-tag">Актуальное поколение</span>
                    <h2>Видеокарты GeForce RTX и Radeon RX в наличии</h2>
                    <p>Производительные исполнения с эффективным охлаждением для игр в высоком разрешении и рабочих задач.</p>
                    <a href="shop.php?category=1" class="btn btn-primary">Смотреть видеокарты</a>
                </div>
                <div class="promo-slide-visual">
                    <img src="<?= e($bannerCovers[1] ?: 'assets/img/products/item-1-1.jpg') ?>" alt="Видеокарты">
                </div>
            </div>

            <div class="promo-slide slide-theme-dark">
                <div class="promo-slide-content">
                    <span class="promo-tag">Современные платформы</span>
                    <h2>Процессоры AMD Ryzen и Intel Core, платы и быстрая память DDR5</h2>
                    <p>Подберите сбалансированную связку процессора, материнской платы, охлаждения и двухканального комплекта ОЗУ.</p>
                    <a href="shop.php?category=2" class="btn btn-primary">Выбрать процессор</a>
                </div>
                <div class="promo-slide-visual">
                    <img src="<?= e($bannerCovers[2] ?: 'assets/img/products/item-9-1.jpg') ?>" alt="Процессоры">
                </div>
            </div>

            <div class="promo-slide slide-theme-light">
                <div class="promo-slide-content">
                    <span class="promo-tag">Выгода для своих</span>
                    <h2>Накопительная скидка до 8% по программе лояльности</h2>
                    <p>Статусы Бронза, Серебро и Платина активируются автоматически от суммы ваших заказов в «Техномире».</p>
                    <a href="loyalty.php" class="btn btn-primary">Условия программы</a>
                </div>
                <div class="promo-slide-visual">
                    <img src="<?= e($bannerCovers[5] ?: 'assets/img/products/item-30-1.jpg') ?>" alt="Программа лояльности">
                </div>
            </div>
        </div>

        <button type="button" class="slider-arrow slider-prev" aria-label="Предыдущий баннер">&#10094;</button>
        <button type="button" class="slider-arrow slider-next" aria-label="Следующий баннер">&#10095;</button>

        <div class="slider-dots">
            <button type="button" class="slider-dot active" data-slide="0" aria-label="Слайд 1"></button>
            <button type="button" class="slider-dot" data-slide="1" aria-label="Слайд 2"></button>
            <button type="button" class="slider-dot" data-slide="2" aria-label="Слайд 3"></button>
        </div>
    </section>

    <section class="random-showcase" id="random-products">
        <div class="section-header">
            <div>
                <h2>Случайные товары</h2>
                <p class="section-sub">Подборка комплектующих со склада магазина</p>
            </div>
            <div class="section-actions">
                <a href="index.php#random-products" class="btn btn-outline btn-sm">Обновить подборку</a>
                <a href="shop.php" class="btn btn-primary btn-sm">Перейти в каталог →</a>
            </div>
        </div>

        <div class="product-row-grid">
            <?php foreach ($randProducts as $item): ?>
                <article class="product-card">
                    <a href="product.php?id=<?= (int)$item['id'] ?>" class="product-card-img-wrap">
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
                            <a href="product.php?id=<?= (int)$item['id'] ?>"><?= e($item['name']) ?></a>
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

                            <a href="product.php?id=<?= (int)$item['id'] ?>" class="btn btn-outline btn-sm">Подробнее</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

</div>

<?php require_once $incDir . '/footer.php'; ?>
