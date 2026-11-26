<?php
$pageTitle = 'Программа лояльности';
$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/header.php';

$levelsRes = $conn->query("SELECT id, name, discount_percent, min_total_spent FROM loyalty_levels ORDER BY min_total_spent ASC");
$levels = $levelsRes->fetch_all(MYSQLI_ASSOC);

$userSpent = 0.0;
$nextLevel = null;

if ($user) {
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(oi.quantity * oi.unit_price * (100 - o.discount_percent) / 100), 0) AS spent
         FROM orders o
         JOIN order_items oi ON oi.order_id = o.id
         WHERE o.user_id = ? AND o.status != 'cancelled'"
    );
    $uid = (int)$user['id'];
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $userSpent = (float)($stmt->get_result()->fetch_assoc()['spent'] ?? 0);
    $stmt->close();

    foreach ($levels as $lvl) {
        if ((float)$lvl['min_total_spent'] > $userSpent && (int)$lvl['discount_percent'] > (int)$user['discount_percent']) {
            $nextLevel = $lvl;
            break;
        }
    }
}
?>

<div class="container">
    <div class="page-head">
        <h1>Программа лояльности «Техномир»</h1>
        <p>Постоянная накопительная скидка для зарегистрированных покупателей на весь ассортимент магазина.</p>
    </div>

    <?php if ($user): ?>
        <section class="card-box loyalty-status-card">
            <div class="loyalty-status-top">
                <div>
                    <span class="status-caption">Ваш текущий статус</span>
                    <div class="status-title">
                        <?= e($user['loyalty_name']) ?>
                        <span class="status-badge">скидка <?= (int)$user['discount_percent'] ?>%</span>
                    </div>
                </div>
                <div class="status-spent">
                    <span class="status-caption">Сумма покупок по заказам</span>
                    <strong><?= format_price($userSpent) ?></strong>
                </div>
            </div>

            <?php if ($nextLevel): ?>
                <?php
                $target = (float)$nextLevel['min_total_spent'];
                $remain = max(0, $target - $userSpent);
                $percent = $target > 0 ? min(100, round(($userSpent / $target) * 100)) : 100;
                ?>
                <div class="loyalty-progress-wrap">
                    <div class="loyalty-progress-bar">
                        <div class="loyalty-progress-fill" style="width: <?= (int)$percent ?>%;"></div>
                    </div>
                    <p class="loyalty-progress-note">
                        До уровня <strong>«<?= e($nextLevel['name']) ?>» (<?= (int)$nextLevel['discount_percent'] ?>%)</strong> осталось совершить покупок на <strong><?= format_price($remain) ?></strong>.
                    </p>
                </div>
            <?php else: ?>
                <p class="loyalty-progress-note" style="margin-top: 14px;">
                    У вас открыт максимальный уровень привилегий в магазине!
                </p>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="card-box loyalty-guest-banner">
            <div>
                <h3>Хотите покупать комплектующие со скидкой до 8%?</h3>
                <p>Зарегистрируйтесь на сайте — все оформленные заказы будут автоматически копиться на вашем счёте.</p>
            </div>
            <button type="button" class="btn btn-primary js-open-auth" data-tab="register">Зарегистрироваться</button>
        </section>
    <?php endif; ?>

    <section class="loyalty-tiers-grid">
        <?php foreach ($levels as $lvl): ?>
            <?php $isCurrent = $user && $user['loyalty_name'] === $lvl['name']; ?>
            <article class="card-box tier-card <?= $isCurrent ? 'tier-card-active' : '' ?>">
                <div class="tier-head">
                    <span class="tier-name"><?= e($lvl['name']) ?></span>
                    <span class="tier-discount"><?= (int)$lvl['discount_percent'] ?>%</span>
                </div>
                <div class="tier-threshold">
                    <?php if ((float)$lvl['min_total_spent'] <= 0): ?>
                        Сразу после регистрации
                    <?php else: ?>
                        При общей сумме покупок от <strong><?= format_price((float)$lvl['min_total_spent']) ?></strong>
                    <?php endif; ?>
                </div>
                <p class="tier-desc">
                    <?php if ((int)$lvl['discount_percent'] === 0): ?>
                        Стартовый уровень каждого покупателя: открывает список покупок, отслеживание заказов и форму обратной связи.
                    <?php elseif ((int)$lvl['discount_percent'] <= 2): ?>
                        Начальная персональная скидка после первой крупной покупки периферии, накопителя или оперативной памяти.
                    <?php elseif ((int)$lvl['discount_percent'] <= 4): ?>
                        Оптимальный уровень при апгрейде видеокарты или связки процессора с материнской платой.
                    <?php else: ?>
                        Максимальная постоянная скидка для постоянных клиентов и сборщиков мощных рабочих станций.
                    <?php endif; ?>
                </p>
                <?php if ($isCurrent): ?>
                    <span class="tier-current-tag">Ваш уровень</span>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="card-box loyalty-rules">
        <h2>Как работает накопительная система</h2>
        <ol class="rules-list">
            <li><strong>Регистрация аккаунта.</strong> Создайте учётную запись по электронной почте — вам сразу присваивается стартовый статус и открывается персональный список покупок.</li>
            <li><strong>Учёт заказов.</strong> В накопление идут все оформленные через ваш аккаунт заказы (кроме отменённых). Итоговая сумма покупок рассчитывается автоматически по истории ваших позиций.</li>
            <li><strong>Автоматический переход на новый уровень.</strong> Как только сумма ваших покупок достигает порога 10 000 ₽, 50 000 ₽ или 400 000 ₽, уровень повышается автоматически и закрепляется за аккаунтом.</li>
            <li><strong>Применение скидки.</strong> Ваша текущая процентная скидка учитывается в списке покупок при оформлении каждого следующего заказа и фиксируется в чеке заказа.</li>
        </ol>
    </section>
</div>

<?php require_once $incDir . '/footer.php'; ?>
