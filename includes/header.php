<?php
require_once __DIR__ . '/auth.php';

$user = current_user($conn);
$cartCount = $user ? cart_total_items($conn, (int)$user['id']) : 0;

$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$currentUri = basename($_SERVER['REQUEST_URI'] ?? 'index.php');
if ($currentUri === '' || $currentUri === '/') {
    $currentUri = 'index.php';
}

$authError = $_SESSION['auth_error'] ?? null;
$authTab = $_SESSION['auth_tab'] ?? 'login';
$authOld = $_SESSION['auth_old'] ?? [];
$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError = $_SESSION['flash_error'] ?? null;

unset($_SESSION['auth_error'], $_SESSION['auth_tab'], $_SESSION['auth_old'], $_SESSION['flash_success'], $_SESSION['flash_error']);

$anchorPrefix = ($currentPage === 'index.php') ? '' : 'index.php';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' — Техномир' : 'Техномир' ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<header class="site-header" id="top">
    <div class="header-main container">
        <a href="index.php" class="brand-logo">
            <span class="brand-icon" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 28 28" fill="none">
                    <rect x="5" y="5" width="18" height="18" rx="3" stroke="currentColor" stroke-width="2.2"/>
                    <rect x="10" y="10" width="8" height="8" rx="1.5" fill="currentColor"/>
                    <path d="M9 1V5M14 1V5M19 1V5M9 23V27M14 23V27M19 23V27M1 9H5M1 14H5M1 19H5M23 9H27M23 14H27M23 19H27" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </span>
            <span class="brand-text">
                <strong>Техномир</strong>
            </span>
        </a>

        <nav class="main-nav" aria-label="Основная навигация">
            <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Главная</a>
            <a href="shop.php" class="<?= in_array($currentPage, ['shop.php', 'product.php'], true) ? 'active' : '' ?>">Каталог</a>
            <a href="loyalty.php" class="<?= $currentPage === 'loyalty.php' ? 'active' : '' ?>">Лояльность</a>
            <a href="contacts.php" class="<?= $currentPage === 'contacts.php' ? 'active' : '' ?>">О нас и контакты</a>
            <?php if ($user): ?>
                <a href="cart.php" class="cart-nav-link <?= $currentPage === 'cart.php' ? 'active' : '' ?>">
                    Список покупок
                    <?php if ($cartCount > 0): ?>
                        <span class="cart-badge"><?= $cartCount ?></span>
                    <?php endif; ?>
                </a>
                <?php if ($user['role_name'] === 'admin'): ?>
                    <a href="admin.php" class="admin-nav-link <?= $currentPage === 'admin.php' ? 'active' : '' ?>">Админ-панель</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <div class="header-auth">
            <?php if ($user): ?>
                <div class="user-summary">
                    <div class="user-meta">
                        <span class="user-name"><?= e($user['first_name'] . ' ' . mb_substr($user['last_name'], 0, 1) . '.') ?></span>
                        <a href="loyalty.php" class="loyalty-pill" title="Подробнее о программе лояльности">
                            <?= e($user['loyalty_name']) ?>
                            <?= (int)$user['discount_percent'] > 0 ? '−' . (int)$user['discount_percent'] . '%' : '' ?>
                        </a>
                    </div>
                    <form method="post" action="auth_action.php" class="logout-form">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="btn btn-outline btn-sm">Выйти</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="guest-actions">
                    <button type="button" class="btn btn-outline btn-sm js-open-auth" data-tab="login">Войти</button>
                    <button type="button" class="btn btn-primary btn-sm js-open-auth" data-tab="register">Регистрация</button>
                </div>
            <?php endif; ?>

            <?php if (!$user): ?>
                <div class="auth-dropdown <?= $authError ? 'is-open' : '' ?>" id="headerAuthPanel" data-initial-tab="<?= e($authTab) ?>">
                    <div class="auth-tabs">
                        <button type="button" class="auth-tab-btn <?= $authTab === 'login' ? 'active' : '' ?>" data-target="login">Вход</button>
                        <button type="button" class="auth-tab-btn <?= $authTab === 'register' ? 'active' : '' ?>" data-target="register">Регистрация</button>
                        <button type="button" class="auth-close-btn" id="closeAuthPanel" aria-label="Закрыть">&times;</button>
                    </div>

                    <?php if ($authError): ?>
                        <div class="auth-alert"><?= e($authError) ?></div>
                    <?php endif; ?>
                    <div class="auth-alert js-client-auth-error" style="display: none;"></div>

                    <form method="post" action="auth_action.php" class="auth-form <?= $authTab === 'login' ? 'active' : '' ?>" id="form-login" novalidate>
                        <input type="hidden" name="action" value="login">
                        <input type="hidden" name="redirect" value="<?= e($currentUri) ?>">

                        <label class="field-label">
                            <span>Электронная почта</span>
                            <input type="email" name="email" required placeholder="example@mail.ru" value="<?= e($authOld['login_email'] ?? '') ?>">
                            <small class="field-error-msg"></small>
                        </label>

                        <label class="field-label">
                            <span>Пароль</span>
                            <input type="password" name="password" required placeholder="Ваш пароль">
                            <small class="field-error-msg"></small>
                        </label>

                        <button type="submit" class="btn btn-primary btn-block">Войти на сайт</button>
                    </form>

                    <form method="post" action="auth_action.php" class="auth-form <?= $authTab === 'register' ? 'active' : '' ?>" id="form-register" novalidate>
                        <input type="hidden" name="action" value="register">
                        <input type="hidden" name="redirect" value="<?= e($currentUri) ?>">

                        <div class="field-row">
                            <label class="field-label">
                                <span>Имя</span>
                                <input type="text" name="first_name" required maxlength="50" placeholder="Иван" value="<?= e($authOld['first_name'] ?? '') ?>">
                                <small class="field-error-msg"></small>
                            </label>
                            <label class="field-label">
                                <span>Фамилия</span>
                                <input type="text" name="last_name" required maxlength="50" placeholder="Петров" value="<?= e($authOld['last_name'] ?? '') ?>">
                                <small class="field-error-msg"></small>
                            </label>
                        </div>

                        <label class="field-label">
                            <span>Электронная почта</span>
                            <input type="email" name="email" required placeholder="ivan@mail.ru" value="<?= e($authOld['email'] ?? '') ?>">
                            <small class="field-error-msg"></small>
                        </label>

                        <label class="field-label">
                            <span>Номер телефона</span>
                            <input type="tel" name="phone" id="regPhoneInput" required maxlength="18" placeholder="+7 (___) ___-__-__" value="<?= e($authOld['phone'] ?? '') ?>">
                            <small class="field-error-msg"></small>
                        </label>

                        <div class="field-row">
                            <label class="field-label">
                                <span>Пароль</span>
                                <input type="password" name="password" id="regPassInput" required minlength="6" placeholder="От 6 символов">
                                <small class="field-error-msg"></small>
                            </label>
                            <label class="field-label">
                                <span>Повтор пароля</span>
                                <input type="password" name="password_confirm" id="regPassConfirmInput" required minlength="6" placeholder="Ещё раз">
                                <small class="field-error-msg"></small>
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary btn-block">Создать аккаунт</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="anchor-bar">
        <div class="container anchor-bar-inner">
            <span class="anchor-label">Навигация по разделам:</span>
            <a href="<?= $anchorPrefix ?>#search-section">Поиск и категории</a>
            <a href="<?= $anchorPrefix ?>#promo">Акции</a>
            <a href="<?= $anchorPrefix ?>#random-products">Подборка товаров</a>
            <a href="#footer-contacts">Контакты</a>
        </div>
    </div>
</header>

<?php if ($flashSuccess || $flashError): ?>
    <div class="container flash-wrap">
        <?php if ($flashSuccess): ?>
            <div class="flash-box flash-success"><?= e($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError): ?>
            <div class="flash-box flash-error"><?= e($flashError) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<main class="site-main">
