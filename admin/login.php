<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

if (!ctg_admin_exists()) {
    header('Location: setup.php', true, 302);
    exit;
}
if (ctg_is_admin()) {
    header('Location: index.php', true, 302);
    exit;
}

ctg_session_start();

$errors = [];
$username = '';
$loggedOut = isset($_GET['logged_out']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ctg_csrf_require();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $throttleKey = ctg_client_hash();
    $wait = ctg_login_wait($throttleKey);

    if ($wait > 0) {
        http_response_code(429);
        $minutes = max(1, (int)ceil($wait / 60));
        $errors[] = 'Too many failed attempts. Please wait about ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' before trying again.';
    } else {
        $user = ctg_admin_user(true);
        $valid = $user !== null
            && strcasecmp($user['username'], $username) === 0
            && password_verify($password, $user['password_hash']);
        if ($valid) {
            ctg_login_clear($throttleKey);
            ctg_admin_login($user['username']);
            ctg_flash('ok', 'Signed in as ' . $user['username'] . '.');
            header('Location: index.php', true, 303);
            exit;
        }
        ctg_login_record_failure($throttleKey);
        http_response_code(422);
        $errors[] = 'That username and password do not match. Check them and try again.';
    }
}

ctg_admin_auth_head('Sign in', 'Sign in', 'Enter the administrator account for ' . ctg_site_name() . '.');
if ($loggedOut && !$errors) {
    echo '<div class="admin-flash admin-flash--ok">' . ctg_icon('check', 17) . '<p>You have been signed out.</p></div>';
}
ctg_admin_errors($errors);
?>
<form class="admin-form" method="post" action="login.php" novalidate>
    <?= ctg_csrf_field() ?>
    <div class="form-row">
        <label class="form-label" for="loginUser">Username</label>
        <input class="form-input" id="loginUser" name="username" type="text" value="<?= e($username) ?>" required maxlength="40" autocomplete="username" autofocus>
    </div>
    <div class="form-row">
        <label class="form-label" for="loginPass">Password</label>
        <input class="form-input" id="loginPass" name="password" type="password" required maxlength="200" autocomplete="current-password">
    </div>
    <div class="form-actions">
        <button class="btn btn--primary btn--md" type="submit"><?= ctg_icon('lock', 16) ?><span>Sign in</span></button>
    </div>
</form>
<?php
ctg_admin_auth_foot();
