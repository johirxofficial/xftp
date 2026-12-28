<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

if (ctg_admin_exists()) {
    header('Location: ' . (ctg_is_admin() ? 'index.php' : 'login.php'), true, 302);
    exit;
}

ctg_session_start();

$errors = [];
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ctg_csrf_require();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirm'] ?? '');

    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{2,39}$/', $username)) {
        $errors[] = 'Choose a username of 3 to 40 characters using letters, numbers, spaces, dots, dashes or underscores.';
    }
    if (strlen($password) < 10) {
        $errors[] = 'Choose a password with at least 10 characters. A short phrase works well.';
    }
    if (strlen($password) > 200) {
        $errors[] = 'Keep the password under 200 characters.';
    }
    if ($confirm !== $password) {
        $errors[] = 'The two passwords do not match.';
    }

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false || !ctg_admin_save($username, $hash)) {
            http_response_code(500);
            $errors[] = 'The admin account could not be saved. Check that the data folder is writable by the web server and try again.';
        } else {
            ctg_admin_login($username);
            ctg_flash('ok', 'Welcome, ' . $username . '. Your admin account is ready.');
            header('Location: index.php', true, 303);
            exit;
        }
    } else {
        http_response_code(422);
    }
}

ctg_admin_auth_head('Set up admin', 'Set up the admin account', 'There is no administrator yet. Create the account now; only this first-run screen can do it, and it closes as soon as the account exists.');
ctg_admin_errors($errors);
?>
<form class="admin-form" method="post" action="setup.php" novalidate>
    <?= ctg_csrf_field() ?>
    <div class="form-row">
        <label class="form-label" for="setupUser">Username</label>
        <input class="form-input" id="setupUser" name="username" type="text" value="<?= e($username) ?>" required maxlength="40" autocomplete="username" autofocus>
    </div>
    <div class="form-row">
        <label class="form-label" for="setupPass">Password <span class="form-optional">10+ characters</span></label>
        <input class="form-input" id="setupPass" name="password" type="password" required minlength="10" maxlength="200" autocomplete="new-password">
        <p class="form-hint">Stored only as a one-way hash in <code>data/users.json</code>.</p>
    </div>
    <div class="form-row">
        <label class="form-label" for="setupPass2">Repeat password</label>
        <input class="form-input" id="setupPass2" name="password_confirm" type="password" required minlength="10" maxlength="200" autocomplete="new-password">
    </div>
    <div class="form-actions">
        <button class="btn btn--primary btn--md" type="submit"><?= ctg_icon('check', 16) ?><span>Create account</span></button>
    </div>
</form>
<?php
ctg_admin_auth_foot();
