<?php
$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_feedback') {
    $postUser = current_user($conn);
    if (!$postUser) {
        $_SESSION['auth_error'] = 'Войдите в аккаунт, чтобы отправить обращение.';
        $_SESSION['auth_tab'] = 'login';
        header('Location: contacts.php');
        exit;
    }

    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (mb_strlen($subject) < 3 || mb_strlen($subject) > 150) {
        $_SESSION['flash_error'] = 'Укажите тему обращения (от 3 до 150 символов).';
        header('Location: contacts.php#feedback');
        exit;
    }

    if (mb_strlen($message) < 10) {
        $_SESSION['flash_error'] = 'Текст сообщения должен содержать не менее 10 символов.';
        header('Location: contacts.php#feedback');
        exit;
    }

    $uid = (int)$postUser['id'];
    $ins = $conn->prepare("INSERT INTO feedback_messages (user_id, subject, message, status) VALUES (?, ?, ?, 'new')");
    $ins->bind_param('iss', $uid, $subject, $message);
    $ins->execute();
    $ins->close();

    $_SESSION['flash_success'] = 'Ваше обращение сохранено и передано сотрудникам магазина.';
    header('Location: contacts.php#feedback');
    exit;
}

$pageTitle = 'О нас и контакты';
require_once $incDir . '/header.php';

$myMessages = [];
if ($user) {
    $uid = (int)$user['id'];
    $fbStmt = $conn->prepare(
        "SELECT id, subject, message, status, created_at
         FROM feedback_messages
         WHERE user_id = ?
         ORDER BY created_at DESC"
    );
    $fbStmt->bind_param('i', $uid);
    $fbStmt->execute();
    $myMessages = $fbStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $fbStmt->close();
}
?>

<div class="container contacts-page">
    <div class="page-head">
        <h1>О магазине «Техномир»</h1>
        <p>Компьютерные комплектующие с проверенной совместимостью и официальной гарантией.</p>
    </div>

    <div class="about-contacts-grid">
        <section class="card-box about-info-box">
            <h2>Чем мы занимаемся</h2>
            <p>
                «Техномир» специализируется на розничной поставке актуального компьютерного железа для игровых сборок, рабочих станций и апгрейда домашних ПК.
                Мы отбираем проверенные линейки видеокарт, процессоров, материнских плат с продуманным охлаждением VRM, скоростных NVMe-накопителей и надёжных блоков питания.
            </p>
            <div class="advantages-grid">
                <div class="adv-item">
                    <strong>Актуальные ревизии</strong>
                    <span>Следим за ревизиями плат, стандартами кабелей питания ATX 3.0 / 12VHPWR и профилями памяти EXPO и XMP.</span>
                </div>
                <div class="adv-item">
                    <strong>Проверка при выдаче</strong>
                    <span>Осмотр пломб, сокета материнской платы и комплектности товара перед получением заказа.</span>
                </div>
                <div class="adv-item">
                    <strong>Накопительные скидки</strong>
                    <span>Постоянная программа лояльности со скидкой до 8% для зарегистрированных покупателей.</span>
                </div>
            </div>
        </section>

        <aside class="card-box contact-details-box">
            <h2>Контакты и пункт выдачи</h2>
            <dl class="contact-dl">
                <div>
                    <dt>Адрес магазина и самовывоза</dt>
                    <dd>г. Москва, ул. Прянишникова, д. 2А</dd>
                </div>
                <div>
                    <dt>Электронная почта</dt>
                    <dd><a href="mailto:nikita.manana58@gmail.com" class="accent-link">nikita.manana58@gmail.com</a></dd>
                </div>
                <div>
                    <dt>Режим работы</dt>
                    <dd>Ежедневно с 10:00 до 21:00 без выходных</dd>
                </div>
            </dl>
        </aside>
    </div>

    <section class="card-box feedback-section" id="feedback">
        <h2>Форма обратной связи</h2>
        <p class="section-sub" style="margin-bottom: 18px;">
            Задайте вопрос по подбору комплектующих, совместимости компонентов или статусу вашего заказа.
        </p>

        <?php if ($user): ?>
            <form method="post" action="contacts.php" class="feedback-form">
                <input type="hidden" name="action" value="send_feedback">

                <div class="feedback-sender-bar">
                    Отправитель: <strong><?= e($user['first_name'] . ' ' . $user['last_name']) ?></strong> (<?= e($user['email']) ?>)
                </div>

                <label class="field-label">
                    <span>Тема обращения</span>
                    <input type="text" name="subject" required minlength="3" maxlength="150" placeholder="Например: Подбор блока питания под RTX 4070 SUPER">
                </label>

                <label class="field-label">
                    <span>Сообщение</span>
                    <textarea name="message" rows="4" required minlength="10" placeholder="Опишите ваш вопрос подробнее..."></textarea>
                </label>

                <div>
                    <button type="submit" class="btn btn-primary btn-lg">Отправить обращение</button>
                </div>
            </form>

            <?php if ($myMessages): ?>
                <div class="my-feedback-history">
                    <h3>Ваши отправленные обращения (<?= count($myMessages) ?>)</h3>
                    <div class="feedback-list">
                        <?php foreach ($myMessages as $msg): ?>
                            <article class="feedback-card">
                                <div class="feedback-card-head">
                                    <strong><?= e($msg['subject']) ?></strong>
                                    <span class="order-status-badge <?= $msg['status'] === 'resolved' ? 'status-completed' : 'status-new' ?>">
                                        <?= $msg['status'] === 'resolved' ? 'Рассмотрено' : 'Принято в работу' ?>
                                    </span>
                                    <time class="review-date"><?= date('d.m.Y H:i', strtotime($msg['created_at'])) ?></time>
                                </div>
                                <p class="review-body"><?= nl2br(e($msg['message'])) ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="loyalty-guest-banner" style="margin-bottom: 0;">
                <div>
                    <h3 style="margin-top: 0;">Авторизуйтесь для отправки сообщения</h3>
                    <p>Форма обратной связи с сохранением истории обращений доступна зарегистрированным пользователям сайта.</p>
                </div>
                <button type="button" class="btn btn-primary js-open-auth" data-tab="login">Войти в аккаунт</button>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once $incDir . '/footer.php'; ?>
