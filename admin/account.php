<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

ctg_admin_require();

$user = ctg_admin_user(true);
if ($user === null) {
    ctg_admin_logout();
    header('Location: setup.php', true, 302);
    exit;
}

$errors = [];
$username = $user['username'];
$passwordChanged = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ctg_csrf_require();
    $username = trim((string)($_POST['username'] ?? ''));
    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['new_confirm'] ?? '');

    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{2,39}$/', $username)) {
        $errors[] = 'Choose a username of 3 to 40 characters using letters, numbers, spaces, dots, dashes or underscores.';
    }
    if (!password_verify($current, $user['password_hash'])) {
        $errors[] = 'The current password is not correct.';
    }
    if ($new !== '') {
        if (strlen($new) < 10) {
            $errors[] = 'Choose a new password with at least 10 characters.';
        }
        if (strlen($new) > 200) {
            $errors[] = 'Keep the new password under 200 characters.';
        }
        if ($confirm !== $new) {
            $errors[] = 'The two new passwords do not match.';
        }
    } elseif ($confirm !== '') {
        $errors[] = 'Enter the new password in both fields, or leave both blank to keep the current one.';
    }

    if (!$errors) {
        $hash = $user['password_hash'];
        if ($new !== '') {
            $made = password_hash($new, PASSWORD_DEFAULT);
            if ($made === false) {
                $errors[] = 'The new password could not be hashed. Try again.';
            } else {
                $hash = $made;
                $passwordChanged = true;
            }
        }
        if (!$errors) {
            if ($username === $user['username'] && !$passwordChanged) {
                ctg_flash('info', 'Nothing changed.');
                header('Location: account.php', true, 303);
                exit;
            }
            if (ctg_admin_save($username, $hash)) {
                ctg_admin_login($username);
                ctg_flash('ok', $passwordChanged
                    ? 'Password updated' . ($username !== $user['username'] ? ' and username changed to ' . $username . '.' : '.') . ' You stay signed in on this browser.'
                    : 'Username changed to ' . $username . '.');
                header('Location: account.php', true, 303);
                exit;
            }
            $errors[] = 'The account could not be saved. Check that the data folder is writable.';
        }
    }
    http_response_code(422);
}

$storage = [
    'settings.json' => 'Site identity, appearance, home page settings',
    'sources.json' => 'File server sources',
    'shelves.json' => 'Shelves and their order',
    'pages.json' => 'Public pages and request-form pages',
    'requests.json' => 'Title requests from visitors',
    'users.json' => 'Administrator username and password hash',
    'throttle.json' => 'Login attempt timestamps (auto-clears)',
];

ctg_admin_head('Account', 'account', 'Change the administrator username or password. Only one admin account exists, and nothing ships with a default login.');
?>
<?php ctg_admin_errors($errors); ?>

<div class="admin-grid admin-grid--even">
    <section class="panel" aria-labelledby="account-form-title">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="account-form-title">Username &amp; password</h2>
                <p class="panel__hint">Your current password is required for any change.</p>
            </div>
        </div>
        <form class="admin-form" method="post" action="account.php" novalidate>
            <?= ctg_csrf_field() ?>
            <div class="form-row">
                <label class="form-label" for="acctUser">Username</label>
                <input class="form-input" id="acctUser" name="username" type="text" value="<?= e($username) ?>" required maxlength="40" autocomplete="username">
            </div>
            <div class="form-row">
                <label class="form-label" for="acctCurrent">Current password</label>
                <input class="form-input" id="acctCurrent" name="current_password" type="password" required maxlength="200" autocomplete="current-password">
            </div>
            <div class="form-section-title" style="margin-top: 4px">Change password <span class="form-optional">leave blank to keep</span></div>
            <div class="form-grid">
                <div class="form-row">
                    <label class="form-label" for="acctNew">New password <span class="form-optional">10+ characters</span></label>
                    <input class="form-input" id="acctNew" name="new_password" type="password" minlength="10" maxlength="200" autocomplete="new-password">
                </div>
                <div class="form-row">
                    <label class="form-label" for="acctConfirm">Repeat new password</label>
                    <input class="form-input" id="acctConfirm" name="new_confirm" type="password" minlength="10" maxlength="200" autocomplete="new-password">
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn--primary btn--md" type="submit"><?= ctg_icon('check', 16) ?><span>Save account</span></button>
            </div>
        </form>
    </section>

    <div>
        <section class="panel" aria-labelledby="session-title">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title" id="session-title">Session</h2>
                </div>
            </div>
            <dl class="meta-list">
                <dt>Signed in as</dt>
                <dd><?= e($user['username']) ?></dd>
                <dt>Role</dt>
                <dd>Administrator</dd>
                <dt>Idle timeout</dt>
                <dd>Signed out after <?= (int)(CTG_ADMIN_IDLE / 3600) ?> hours without activity</dd>
                <dt>Account updated</dt>
                <dd><?= $user['updated_at'] > 0 ? e(date('j M Y, H:i', $user['updated_at'])) . ' UTC' : 'Unknown' ?></dd>
                <dt>Password storage</dt>
                <dd>One-way hash (<code>password_hash</code>), never plain text</dd>
            </dl>
        </section>

        <section class="panel" aria-labelledby="storage-title">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title" id="storage-title">Data files</h2>
                    <p class="panel__hint">Stored as JSON in <code>data/</code>, which is blocked from the web by <code>.htaccess</code>.</p>
                </div>
            </div>
            <dl class="meta-list">
                <?php foreach ($storage as $file => $purpose): ?>
                    <?php $path = ctg_data_file($file); $exists = is_file($path); ?>
                    <dt><?= e(str_replace('.json', '', $file)) ?></dt>
                    <dd>
                        <span class="badge <?= $exists ? 'badge--ok' : 'badge--off' ?>"><?= $exists ? e(ctg_format_bytes((int)@filesize($path))) : 'Built-in default' ?></span>
                        <span class="admin-table__sub" style="margin-top: 3px"><?= e($purpose) ?></span>
                    </dd>
                <?php endforeach; ?>
            </dl>
        </section>
    </div>
</div>
<?php
ctg_admin_foot();
