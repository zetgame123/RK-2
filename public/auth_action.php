<?php

$incDir = is_dir(__DIR__ . '/includes') ? __DIR__ . '/includes' : __DIR__ . '/../includes';
require_once $incDir . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$action = $_POST['action'] ?? '';
$back = $_POST['redirect'] ?? 'index.php';
if (!preg_match('/^[a-zA-Z0-9_\-\.?=&\/#]+$/', $back) || str_starts_with($back, '//')) {
    $back = 'index.php';
}

$emailPattern = '/^[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9\-]+(?:\.[a-zA-Z0-9\-]+)*\.[a-zA-Z]{2,}$/';
$namePattern = '/^[А-Яа-яЁёA-Za-z]+(?:[\s\-][А-Яа-яЁёA-Za-z]+)*$/u';

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

if ($action === 'login') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $_SESSION['auth_old'] = ['login_email' => $email];

    if ($email === '' || $password === '') {
        $_SESSION['auth_error'] = 'Заполните электронную почту и пароль.';
        $_SESSION['auth_tab'] = 'login';
        header('Location: ' . $back);
        exit;
    }

    if (!preg_match($emailPattern, $email)) {
        $_SESSION['auth_error'] = 'Введите корректную почту (например, name@mail.ru или name@gmail.com).';
        $_SESSION['auth_tab'] = 'login';
        header('Location: ' . $back);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, password_hash FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $found = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$found || !password_verify($password, $found['password_hash'])) {
        $_SESSION['auth_error'] = 'Неверная почта или пароль.';
        $_SESSION['auth_tab'] = 'login';
        header('Location: ' . $back);
        exit;
    }

    unset($_SESSION['auth_old']);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$found['id'];
    $_SESSION['flash_success'] = 'Вы вошли в аккаунт.';
    header('Location: ' . $back);
    exit;
}

if ($action === 'register') {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phoneRaw = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    $_SESSION['auth_old'] = [
        'first_name' => $firstName,
        'last_name' => $lastName,
        'email' => $email,
        'phone' => $phoneRaw,
    ];

    if ($firstName === '' || $lastName === '' || $email === '' || $phoneRaw === '' || $password === '' || $passwordConfirm === '') {
        $_SESSION['auth_error'] = 'Заполните все поля формы регистрации.';
        $_SESSION['auth_tab'] = 'register';
        header('Location: ' . $back);
        exit;
    }

    if (mb_strlen($firstName) < 2 || mb_strlen($firstName) > 50 || !preg_match($namePattern, $firstName)) {
        $_SESSION['auth_error'] = 'Имя должно содержать только буквы (без цифр и спецсимволов, от 2 символов).';
        $_SESSION['auth_tab'] = 'register';
        header('Location: ' . $back);
        exit;
    }

    if (mb_strlen($lastName) < 2 || mb_strlen($lastName) > 50 || !preg_match($namePattern, $lastName)) {
        $_SESSION['auth_error'] = 'Фамилия должна содержать только буквы (без цифр и спецсимволов, от 2 символов).';
        $_SESSION['auth_tab'] = 'register';
        header('Location: ' . $back);
        exit;
    }

    if (!preg_match($emailPattern, $email)) {
        $_SESSION['auth_error'] = 'Укажите корректную почту с доменом (например, user@mail.ru или user@gmail.com).';
        $_SESSION['auth_tab'] = 'register';
        header('Location: ' . $back);
        exit;
    }

    $digits = preg_replace('/\D/', '', $phoneRaw);
    if (strlen($digits) === 11 && $digits[0] === '8') {
        $digits = '7' . substr($digits, 1);
    } elseif (strlen($digits) === 10) {
        $digits = '7' . $digits;
    }

    if (strlen($digits) !== 11 || $digits[0] !== '7') {
        $_SESSION['auth_error'] = 'Введите полный номер телефона в формате +7 (999) 123-45-67.';
        $_SESSION['auth_tab'] = 'register';
        header('Location: ' . $back);
        exit;
    }
    $cleanPhone = '+' . $digits;

    if (mb_strlen($password) < 6) {
        $_SESSION['auth_error'] = 'Пароль должен быть не короче 6 символов.';
        $_SESSION['auth_tab'] = 'register';
        header('Location: ' . $back);
        exit;
    }

    if ($password !== $passwordConfirm) {
        $_SESSION['auth_error'] = 'Пароль и повтор пароля не совпадают.';
        $_SESSION['auth_tab'] = 'register';
        header('Location: ' . $back);
        exit;
    }

    $chk = $conn->prepare("SELECT email, phone FROM users WHERE email = ? OR phone = ? LIMIT 1");
    $chk->bind_param('ss', $email, $cleanPhone);
    $chk->execute();
    $dup = $chk->get_result()->fetch_assoc();
    $chk->close();

    if ($dup) {
        if (strcasecmp($dup['email'], $email) === 0) {
            $_SESSION['auth_error'] = 'Пользователь с такой почтой уже зарегистрирован.';
        } else {
            $_SESSION['auth_error'] = 'Этот номер телефона уже привязан к другому аккаунту.';
        }
        $_SESSION['auth_tab'] = 'register';
        header('Location: ' . $back);
        exit;
    }

    $roleRes = $conn->query("SELECT id FROM roles WHERE name = 'user' LIMIT 1")->fetch_assoc();
    $loyRes = $conn->query("SELECT id FROM loyalty_levels ORDER BY min_total_spent ASC LIMIT 1")->fetch_assoc();
    $roleId = (int)($roleRes['id'] ?? 1);
    $loyaltyId = (int)($loyRes['id'] ?? 1);

    $hash = password_hash($password, PASSWORD_BCRYPT);

    $ins = $conn->prepare(
        "INSERT INTO users (role_id, loyalty_id, email, phone, password_hash, last_name, first_name)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $ins->bind_param('iisssss', $roleId, $loyaltyId, $email, $cleanPhone, $hash, $lastName, $firstName);
    $ins->execute();
    $newUserId = (int)$ins->insert_id;
    $ins->close();

    unset($_SESSION['auth_old']);
    session_regenerate_id(true);
    $_SESSION['user_id'] = $newUserId;
    $_SESSION['flash_success'] = 'Регистрация прошла успешно. Добро пожаловать, ' . $firstName . '!';

    header('Location: ' . $back);
    exit;
}

header('Location: index.php');
exit;
