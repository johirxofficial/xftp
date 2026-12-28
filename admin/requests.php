<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

ctg_admin_require();

$requests = ctg_requests(true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ctg_csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'status') {
        $id = (string)($_POST['id'] ?? '');
        $status = (string)($_POST['status'] ?? '') === 'done' ? 'done' : 'new';
        $done = false;
        foreach ($requests as $i => $request) {
            if ($request['id'] === $id) {
                $requests[$i]['status'] = $status;
                if (ctg_requests_save(array_values($requests))) {
                    ctg_flash('ok', '“' . $request['title'] . '” marked as ' . ($status === 'done' ? 'done.' : 'new.'));
                } else {
                    ctg_flash('error', 'The request could not be updated.');
                }
                $done = true;
                break;
            }
        }
        if (!$done) {
            ctg_flash('error', 'That request no longer exists.');
        }
        header('Location: requests.php', true, 303);
        exit;
    } elseif ($action === 'delete') {
        $id = (string)($_POST['id'] ?? '');
        $index = null;
        foreach ($requests as $i => $request) {
            if ($request['id'] === $id) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            ctg_flash('error', 'That request no longer exists.');
        } else {
            $removed = $requests[$index];
            array_splice($requests, $index, 1);
            if (ctg_requests_save(array_values($requests))) {
                ctg_flash('ok', 'Request “' . $removed['title'] . '” deleted.');
            } else {
                ctg_flash('error', 'The request could not be deleted.');
            }
        }
        header('Location: requests.php', true, 303);
        exit;
    } elseif ($action === 'clear_done') {
        $remaining = array_values(array_filter($requests, static fn(array $r): bool => $r['status'] !== 'done'));
        $removedCount = count($requests) - count($remaining);
        if ($removedCount === 0) {
            ctg_flash('info', 'There were no done requests to clear.');
        } elseif (ctg_requests_save($remaining)) {
            ctg_flash('ok', 'Cleared ' . $removedCount . ' done request' . ($removedCount === 1 ? '' : 's') . '.');
        } else {
            ctg_flash('error', 'The requests could not be cleared.');
        }
        header('Location: requests.php', true, 303);
        exit;
    }
    header('Location: requests.php', true, 303);
    exit;
}

$totalCount = count($requests);
$newCount = 0;
$doneCount = 0;
foreach ($requests as $request) {
    if ($request['status'] === 'new') {
        $newCount++;
    } else {
        $doneCount++;
    }
}

usort($requests, static function (array $a, array $b): int {
    $cmp = ($b['status'] === 'new' ? 1 : 0) <=> ($a['status'] === 'new' ? 1 : 0);
    return $cmp !== 0 ? $cmp : ($b['created_at'] <=> $a['created_at']);
});

$filter = (string)($_GET['show'] ?? 'all');
if (!in_array($filter, ['all', 'new', 'done'], true)) {
    $filter = 'all';
}
$visible = $filter === 'all' ? $requests : array_values(array_filter($requests, static fn(array $r): bool => $r['status'] === $filter));

$tabs = '<nav class="admin-tabs" aria-label="Filter requests">'
    . '<a class="' . ($filter === 'all' ? 'is-active' : '') . '" href="requests.php">All <span class="admin-tabs__count">' . $totalCount . '</span></a>'
    . '<a class="' . ($filter === 'new' ? 'is-active' : '') . '" href="requests.php?show=new">New <span class="admin-tabs__count">' . $newCount . '</span></a>'
    . '<a class="' . ($filter === 'done' ? 'is-active' : '') . '" href="requests.php?show=done">Done <span class="admin-tabs__count">' . $doneCount . '</span></a>'
    . '</nav>';

$actions = '';
if ($doneCount > 0) {
    $actions = '<form class="inline-form" method="post" action="requests.php" onsubmit="return confirm(\'Delete every request marked as done?\')">'
        . ctg_csrf_field()
        . '<input type="hidden" name="action" value="clear_done">'
        . '<button class="btn btn--secondary btn--sm" type="submit">' . ctg_icon('trash', 15) . '<span>Clear done (' . $doneCount . ')</span></button>'
        . '</form>';
}

ctg_admin_head('Requests', 'requests', 'Titles visitors asked for through the public request page. Mark them done once they have been checked or added.', $actions);
echo $tabs;
?>
<?php if (!$visible): ?>
    <div class="admin-empty">
        <?php if ($totalCount === 0): ?>
            No requests yet. Publish a page with the “Request form” type and entries will arrive here.
        <?php else: ?>
            Nothing matches this filter right now.
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="request-list">
        <?php foreach ($visible as $request): ?>
            <?php
            $isNew = $request['status'] === 'new';
            $contact = $request['contact'];
            $isEmail = $contact !== '' && filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
            ?>
            <article class="request-item<?= $isNew ? ' is-new' : '' ?>">
                <div>
                    <div class="request-item__head">
                        <h2 class="request-item__title"><?= e($request['title']) ?></h2>
                        <span class="badge <?= $isNew ? 'badge--ok' : 'badge--off' ?>"><?= $isNew ? 'New' : 'Done' ?></span>
                    </div>
                    <?php if ($request['note'] !== ''): ?>
                        <p class="request-item__note"><?= e($request['note']) ?></p>
                    <?php endif; ?>
                    <p class="request-item__meta">
                        <?= e(date('j M Y, H:i', (int)$request['created_at'])) ?> UTC<?php if ($request['id'] !== ''): ?> · ref <?= e($request['id']) ?><?php endif; ?>
                        <?php if ($contact !== ''): ?>
                            · contact: <?php if ($isEmail): ?><a href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a><?php else: ?><?= e($contact) ?><?php endif; ?>
                        <?php endif; ?>
                        <?php if ($request['ip_hash'] !== ''): ?> · sender <?= e(substr($request['ip_hash'], 0, 10)) ?>…<?php endif; ?>
                    </p>
                </div>
                <div class="admin-table__actions">
                    <form class="inline-form" method="post" action="requests.php">
                        <?= ctg_csrf_field() ?>
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="id" value="<?= e($request['id']) ?>">
                        <input type="hidden" name="status" value="<?= $isNew ? 'done' : 'new' ?>">
                        <button class="btn btn--secondary btn--xs" type="submit"><?= ctg_icon($isNew ? 'check' : 'resume', 14) ?><span><?= $isNew ? 'Mark done' : 'Mark new' ?></span></button>
                    </form>
                    <form class="inline-form" method="post" action="requests.php" onsubmit="return confirm('Delete this request? This cannot be undone.')">
                        <?= ctg_csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= e($request['id']) ?>">
                        <button class="btn btn--danger btn--xs" type="submit" aria-label="Delete request for <?= e($request['title']) ?>"><?= ctg_icon('trash', 14) ?><span>Delete</span></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php
ctg_admin_foot();
