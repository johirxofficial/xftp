<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

ctg_admin_require();

$sources = ctg_sources(false, true);
$shelves = ctg_shelves(false, true);

$usage = [];
foreach ($shelves as $shelf) {
    $usage[$shelf['source']][] = $shelf['id'];
}

$errors = [];
$form = null;
$editing = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ctg_csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $editing = !empty($_POST['editing']);
        $originalId = (string)($_POST['original_id'] ?? '');
        $form = [
            'id' => trim((string)($_POST['id'] ?? '')),
            'label' => trim((string)($_POST['label'] ?? '')),
            'base_url' => trim((string)($_POST['base_url'] ?? '')),
            'note' => trim((string)($_POST['note'] ?? '')),
            'enabled' => !empty($_POST['enabled']),
        ];

        if ($editing) {
            $id = $originalId;
            $index = null;
            foreach ($sources as $i => $source) {
                if ($source['id'] === $originalId) {
                    $index = $i;
                    break;
                }
            }
            if ($index === null) {
                $errors[] = 'That source no longer exists. It may have been deleted in another tab.';
            }
        } else {
            $id = $form['id'] !== '' ? ctg_slugify($form['id'], '', 40) : ctg_slugify($form['label'], '', 40);
            if ($id === '' || !ctg_is_valid_slug($id, 2, 40)) {
                $errors[] = 'The source id needs 2 to 40 characters: lowercase letters, numbers and single dashes.';
            } elseif (isset(array_column($sources, null, 'id')[$id])) {
                $errors[] = 'A source with the id “' . $id . '” already exists. Choose another id.';
            }
            $index = null;
        }

        $label = $form['label'];
        if ($label === '') {
            $errors[] = 'Give the source a label visitors will recognise.';
        } elseif (mb_strlen($label, 'UTF-8') > 80) {
            $errors[] = 'Keep the label under 80 characters.';
        }

        $base = ctg_normalize_base_url($form['base_url']);
        if ($base === null) {
            $errors[] = 'The base URL must be a full http:// or https:// address with no query string, credentials or fragment.';
        }

        if (mb_strlen($form['note'], 'UTF-8') > 240) {
            $errors[] = 'Keep the note under 240 characters.';
        }

        if (!$errors) {
            $row = [
                'id' => $id,
                'label' => $label,
                'base_url' => (string)$base,
                'enabled' => $form['enabled'],
                'note' => $form['note'],
            ];
            if ($editing) {
                $sources[$index] = $row;
                $message = 'Source “' . $label . '” updated.';
            } else {
                $sources[] = $row;
                $message = 'Source “' . $label . '” added. Point shelves at it under Shelves.';
            }
            if (ctg_sources_save($sources)) {
                ctg_flash('ok', $message);
                header('Location: sources.php', true, 303);
                exit;
            }
            $errors[] = 'The source could not be saved. Check that the data folder is writable.';
        }
        http_response_code(422);
        $form['editing_id'] = $originalId;
    } elseif ($action === 'delete') {
        $id = (string)($_POST['id'] ?? '');
        $index = null;
        foreach ($sources as $i => $source) {
            if ($source['id'] === $id) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            ctg_flash('error', 'That source no longer exists.');
        } elseif (count($sources) <= 1) {
            ctg_flash('error', 'At least one source must remain. Add another source before deleting this one.');
        } elseif (!empty($usage[$id])) {
            ctg_flash('error', 'This source is still used by ' . count($usage[$id]) . ' shelf' . (count($usage[$id]) === 1 ? '' : 'es') . ' (' . implode(', ', $usage[$id]) . '). Move or delete those shelves first.');
        } else {
            $removed = $sources[$index];
            array_splice($sources, $index, 1);
            if (ctg_sources_save(array_values($sources))) {
                if ((string)ctg_setting('home.hero_source', '') === $id) {
                    $settings = ctg_settings();
                    $settings['home']['hero_source'] = '';
                    ctg_settings_save($settings);
                }
                ctg_flash('ok', 'Source “' . $removed['label'] . '” deleted.');
            } else {
                ctg_flash('error', 'The source could not be deleted. Check that the data folder is writable.');
            }
        }
        header('Location: sources.php', true, 303);
        exit;
    } elseif ($action === 'toggle') {
        $id = (string)($_POST['id'] ?? '');
        $done = false;
        foreach ($sources as $i => $source) {
            if ($source['id'] === $id) {
                $sources[$i]['enabled'] = empty($source['enabled']);
                $state = $sources[$i]['enabled'];
                if (ctg_sources_save($sources)) {
                    ctg_flash($state ? 'ok' : 'warn', 'Source “' . $source['label'] . '” switched ' . ($state ? 'on.' : 'off. Its shelves are hidden from visitors until it is switched back on.'));
                } else {
                    ctg_flash('error', 'The source could not be updated.');
                }
                $done = true;
                break;
            }
        }
        if (!$done) {
            ctg_flash('error', 'That source no longer exists.');
        }
        header('Location: sources.php', true, 303);
        exit;
    } elseif ($action === 'check') {
        $id = (string)($_POST['id'] ?? '');
        $source = null;
        foreach ($sources as $row) {
            if ($row['id'] === $id) {
                $source = $row;
                break;
            }
        }
        if ($source === null) {
            ctg_flash('error', 'That source no longer exists.');
        } else {
            $startedAt = microtime(true);
            $listing = ctg_fetch_listing('', null, $source['base_url'], true);
            $elapsed = microtime(true) - $startedAt;
            if (!empty($listing['ok'])) {
                $dirs = 0;
                $files = 0;
                foreach (($listing['items'] ?? []) as $item) {
                    if (!empty($item['is_dir'])) {
                        $dirs++;
                    } else {
                        $files++;
                    }
                }
                ctg_flash('ok', '“' . $source['label'] . '” answered in ' . number_format($elapsed, 2) . ' s: ' . $dirs . ' folder' . ($dirs === 1 ? '' : 's') . ' and ' . $files . ' file' . ($files === 1 ? '' : 's') . ' at its root.');
            } else {
                ctg_flash('error', '“' . $source['label'] . '” did not answer with a folder listing: ' . ((string)($listing['error'] ?? '') !== '' ? (string)$listing['error'] : 'unknown error') . '.');
            }
        }
        header('Location: sources.php', true, 303);
        exit;
    }
}

// Form defaults: an edit request from the link, or a failed POST above.
if ($form === null) {
    $editId = (string)($_GET['edit'] ?? '');
    if ($editId !== '') {
        foreach ($sources as $source) {
            if ($source['id'] === $editId) {
                $form = $source;
                $form['editing_id'] = $source['id'];
                $editing = true;
                break;
            }
        }
    } elseif (isset($_GET['new'])) {
        $form = ['id' => '', 'label' => '', 'base_url' => '', 'note' => '', 'enabled' => true, 'editing_id' => ''];
        $editing = false;
    }
}

$actions = '<a class="btn btn--primary btn--sm" href="sources.php?new=1">' . ctg_icon('plus', 15) . '<span>Add source</span></a>';

ctg_admin_head('Sources', 'sources', 'File servers the shelves read from. Add as many as you like, then point each shelf at one of them.', $actions);
?>
<?php if ($form !== null): ?>
<section class="panel" aria-labelledby="source-form-title">
    <div class="panel__head">
        <div>
            <h2 class="panel__title" id="source-form-title"><?= $editing ? 'Edit source' : 'Add a source' ?></h2>
            <p class="panel__hint">A source is any web server that shows Apache-style “Index of …” folder listings.</p>
        </div>
        <a class="text-link" href="sources.php"><?= ctg_icon('x', 15) ?><span>Close</span></a>
    </div>
    <?php ctg_admin_errors($errors); ?>
    <form class="admin-form" method="post" action="sources.php" novalidate>
        <?= ctg_csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($editing): ?>
            <input type="hidden" name="editing" value="1">
            <input type="hidden" name="original_id" value="<?= e($form['editing_id'] ?? '') ?>">
        <?php endif; ?>
        <div class="form-grid">
            <div class="form-row">
                <label class="form-label" for="srcId">Source id <span class="form-optional"><?= $editing ? 'fixed' : 'optional' ?></span></label>
                <?php if ($editing): ?>
                    <input class="form-input form-input--mono" id="srcId" type="text" value="<?= e($form['editing_id'] ?? '') ?>" disabled>
                    <p class="form-hint">Ids never change so existing shelves and links keep working.</p>
                <?php else: ?>
                    <input class="form-input form-input--mono" id="srcId" name="id" type="text" value="<?= e($form['id']) ?>" maxlength="40" placeholder="e.g. mirror-eu" pattern="[a-z0-9]+(?:-[a-z0-9]+)*">
                    <p class="form-hint">Lowercase letters, numbers and dashes. Left blank, it is made from the label.</p>
                <?php endif; ?>
            </div>
            <div class="form-row">
                <label class="form-label" for="srcLabel">Label</label>
                <input class="form-input" id="srcLabel" name="label" type="text" value="<?= e($form['label']) ?>" maxlength="80" required placeholder="e.g. CTG Fun archive">
                <p class="form-hint">Shown in the footer, the admin, and on title pages.</p>
            </div>
            <div class="form-row form-row--full">
                <label class="form-label" for="srcBase">Base URL</label>
                <input class="form-input form-input--mono" id="srcBase" name="base_url" type="url" value="<?= e($form['base_url']) ?>" maxlength="300" required placeholder="https://ftp.ctgfun.com">
                <p class="form-hint">Folder paths are appended directly to this address: <code><?= e(rtrim((string)$form['base_url'], '/') !== '' ? rtrim((string)$form['base_url'], '/') : 'https://ftp.ctgfun.com') ?>/English/</code>. No trailing slash, query string or credentials.</p>
            </div>
            <div class="form-row form-row--full">
                <label class="form-label" for="srcNote">Note <span class="form-optional">optional</span></label>
                <textarea class="form-input form-textarea" id="srcNote" name="note" rows="2" maxlength="240" placeholder="Where this server lives, who runs it, anything worth remembering."><?= e($form['note']) ?></textarea>
            </div>
        </div>
        <label class="form-check">
            <input type="checkbox" name="enabled" value="1"<?= !empty($form['enabled']) ? ' checked' : '' ?>>
            <span class="form-check__text"><strong>Enabled</strong><span>Disabled sources are not contacted and their shelves disappear from the public site.</span></span>
        </label>
        <div class="form-actions">
            <button class="btn btn--primary btn--md" type="submit"><?= ctg_icon('check', 16) ?><span><?= $editing ? 'Save source' : 'Add source' ?></span></button>
            <a class="btn btn--ghost btn--md" href="sources.php">Cancel</a>
        </div>
    </form>
</section>
<div style="height: 20px"></div>
<?php endif; ?>

<?php if (!$sources): ?>
    <div class="admin-empty">No sources are configured.</div>
<?php else: ?>
<div class="table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th>Source</th>
                <th class="hide-sm">Base URL</th>
                <th class="hide-sm">Used by</th>
                <th>State</th>
                <th class="admin-table__right">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($sources as $source): ?>
                <?php $usedBy = $usage[$source['id']] ?? []; ?>
                <tr>
                    <td>
                        <div class="admin-table__title"><?= e($source['label']) ?></div>
                        <div class="admin-table__sub">id: <?= e($source['id']) ?><?= $source['note'] !== '' ? ' · ' . e($source['note']) : '' ?></div>
                    </td>
                    <td class="hide-sm">
                        <a class="text-link" href="<?= e($source['base_url']) ?>/" target="_blank" rel="noopener"><?= e(preg_replace('~^https?://~', '', $source['base_url'])) ?><?= ctg_icon('arrow-up-right', 14) ?></a>
                    </td>
                    <td class="hide-sm">
                        <?php if ($usedBy): ?>
                            <?php foreach ($usedBy as $shelfId): ?>
                                <span class="badge badge--info"><?= e($shelfId) ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="admin-table__sub">No shelves</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge <?= !empty($source['enabled']) ? 'badge--ok' : 'badge--off' ?>"><?= !empty($source['enabled']) ? 'Enabled' : 'Disabled' ?></span>
                    </td>
                    <td class="admin-table__actions-cell">
                        <div class="admin-table__actions">
                            <form class="inline-form" method="post" action="sources.php">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="check">
                                <input type="hidden" name="id" value="<?= e($source['id']) ?>">
                                <button class="btn btn--secondary btn--xs" type="submit"><?= ctg_icon('refresh', 14) ?><span>Check</span></button>
                            </form>
                            <a class="btn btn--secondary btn--xs" href="sources.php?edit=<?= e(rawurlencode($source['id'])) ?>"><?= ctg_icon('edit', 14) ?><span>Edit</span></a>
                            <form class="inline-form" method="post" action="sources.php">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= e($source['id']) ?>">
                                <button class="btn btn--ghost btn--xs" type="submit"><?= !empty($source['enabled']) ? 'Disable' : 'Enable' ?></button>
                            </form>
                            <form class="inline-form" method="post" action="sources.php" onsubmit="return confirm('Delete this source? Shelves using it must be moved first.')">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= e($source['id']) ?>">
                                <button class="btn btn--danger btn--xs" type="submit"><?= ctg_icon('trash', 14) ?><span>Delete</span></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php
ctg_admin_foot();
