<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

ctg_admin_require();

$shelves = ctg_shelves(false, true);
$sources = ctg_sources(false, true);
$sourceIndex = [];
foreach ($sources as $source) {
    $sourceIndex[$source['id']] = $source;
}
// Default source for a new shelf: the first enabled one, else the first that exists.
$enabledSource = ctg_default_source();
$defaultSourceId = isset($sourceIndex[$enabledSource['id']]) ? $enabledSource['id'] : ($enabledSource['id'] !== 'default' ? $enabledSource['id'] : ($sources[0]['id'] ?? ''));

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
            'title' => trim((string)($_POST['title'] ?? '')),
            'path' => trim((string)($_POST['path'] ?? '')),
            'kind' => (string)($_POST['kind'] ?? 'movie') === 'series' ? 'series' : 'movie',
            'source' => trim((string)($_POST['source'] ?? '')),
            'blurb' => trim((string)($_POST['blurb'] ?? '')),
            'sort' => (int)($_POST['sort'] ?? 0),
            'enabled' => !empty($_POST['enabled']),
        ];

        if ($editing) {
            $id = $originalId;
            $index = null;
            foreach ($shelves as $i => $shelf) {
                if ($shelf['id'] === $originalId) {
                    $index = $i;
                    break;
                }
            }
            if ($index === null) {
                $errors[] = 'That shelf no longer exists. It may have been deleted in another tab.';
            }
        } else {
            $id = $form['id'] !== '' ? ctg_slugify($form['id'], '', 40) : ctg_slugify($form['label'], '', 40);
            if ($id === '' || !ctg_is_valid_slug($id, 2, 40)) {
                $errors[] = 'The shelf id needs 2 to 40 characters: lowercase letters, numbers and single dashes.';
            } elseif (isset(array_column($shelves, null, 'id')[$id])) {
                $errors[] = 'A shelf with the id “' . $id . '” already exists. Choose another id.';
            }
            $index = null;
        }

        $label = $form['label'];
        if ($label === '') {
            $errors[] = 'Give the shelf a short label, e.g. “English” or “TV series”.';
        } elseif (mb_strlen($label, 'UTF-8') > 50) {
            $errors[] = 'Keep the label under 50 characters.';
        }

        $title = $form['title'] !== '' ? $form['title'] : $label;
        if (mb_strlen($title, 'UTF-8') > 80) {
            $errors[] = 'Keep the title under 80 characters.';
        }

        $path = ctg_safe_path($form['path']);
        if ($path === null || $path === '') {
            $errors[] = 'Enter the folder path inside the source, e.g. English or Indian/Hindi Movies. No leading slash and no “..”.';
            $path = '';
        }

        if (!isset($sourceIndex[$form['source']])) {
            $errors[] = 'Choose a source for this shelf.';
        }

        if (mb_strlen($form['blurb'], 'UTF-8') > 240) {
            $errors[] = 'Keep the blurb under 240 characters.';
        }

        if ($form['sort'] < 1 || $form['sort'] > 999) {
            $maxSort = 0;
            foreach ($shelves as $shelf) {
                if ($editing && $shelf['id'] === $originalId) {
                    continue;
                }
                $maxSort = max($maxSort, (int)$shelf['sort']);
            }
            $form['sort'] = $maxSort + 1;
        }

        if (!$errors) {
            $row = [
                'id' => $id,
                'label' => $label,
                'title' => $title,
                'path' => $path,
                'kind' => $form['kind'],
                'source' => $form['source'],
                'blurb' => $form['blurb'],
                'sort' => $form['sort'],
                'enabled' => $form['enabled'],
            ];
            if ($editing) {
                $shelves[$index] = $row;
                $message = 'Shelf “' . $title . '” updated.';
            } else {
                $shelves[] = $row;
                $message = 'Shelf “' . $title . '” added.';
            }
            if (ctg_shelves_save(array_values($shelves))) {
                ctg_flash('ok', $message);
                header('Location: shelves.php', true, 303);
                exit;
            }
            $errors[] = 'The shelf could not be saved. Check that the data folder is writable.';
        }
        http_response_code(422);
        $form['editing_id'] = $originalId;
    } elseif ($action === 'delete') {
        $id = (string)($_POST['id'] ?? '');
        $index = null;
        foreach ($shelves as $i => $shelf) {
            if ($shelf['id'] === $id) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            ctg_flash('error', 'That shelf no longer exists.');
        } else {
            $removed = $shelves[$index];
            array_splice($shelves, $index, 1);
            if (ctg_shelves_save(array_values($shelves))) {
                if ((string)ctg_setting('home.featured_shelf', '') === $id) {
                    $settings = ctg_settings();
                    $settings['home']['featured_shelf'] = '';
                    ctg_settings_save($settings);
                }
                ctg_flash('ok', 'Shelf “' . $removed['title'] . '” removed from the site. The folder on the file server was not touched.');
            } else {
                ctg_flash('error', 'The shelf could not be deleted. Check that the data folder is writable.');
            }
        }
        header('Location: shelves.php', true, 303);
        exit;
    } elseif ($action === 'toggle') {
        $id = (string)($_POST['id'] ?? '');
        $done = false;
        foreach ($shelves as $i => $shelf) {
            if ($shelf['id'] === $id) {
                $shelves[$i]['enabled'] = empty($shelf['enabled']);
                $state = $shelves[$i]['enabled'];
                if (ctg_shelves_save(array_values($shelves))) {
                    ctg_flash($state ? 'ok' : 'warn', 'Shelf “' . $shelf['title'] . '” ' . ($state ? 'is now visible.' : 'is hidden from visitors.'));
                } else {
                    ctg_flash('error', 'The shelf could not be updated.');
                }
                $done = true;
                break;
            }
        }
        if (!$done) {
            ctg_flash('error', 'That shelf no longer exists.');
        }
        header('Location: shelves.php', true, 303);
        exit;
    } elseif ($action === 'move') {
        $id = (string)($_POST['id'] ?? '');
        $dir = (string)($_POST['dir'] ?? 'up') === 'down' ? 'down' : 'up';
        $index = null;
        foreach ($shelves as $i => $shelf) {
            if ($shelf['id'] === $id) {
                $index = $i;
                break;
            }
        }
        $target = $index === null ? null : ($dir === 'up' ? $index - 1 : $index + 1);
        if ($index === null || $target === null || $target < 0 || $target >= count($shelves)) {
            ctg_flash('info', 'That shelf is already at the edge of the list.');
        } else {
            $swap = $shelves[$index];
            $shelves[$index] = $shelves[$target];
            $shelves[$target] = $swap;
            // Renumber sequentially so the collection numbers stay tidy.
            foreach ($shelves as $i => &$shelfRow) {
                $shelfRow['sort'] = $i + 1;
            }
            unset($shelfRow);
            if (ctg_shelves_save(array_values($shelves))) {
                ctg_flash('ok', 'Shelf “' . $swap['title'] . '” moved ' . $dir . '.');
            } else {
                ctg_flash('error', 'The shelf order could not be saved.');
            }
        }
        header('Location: shelves.php', true, 303);
        exit;
    }
}

if ($form === null) {
    $editId = (string)($_GET['edit'] ?? '');
    if ($editId !== '') {
        foreach ($shelves as $shelf) {
            if ($shelf['id'] === $editId) {
                $form = $shelf;
                $form['editing_id'] = $shelf['id'];
                $editing = true;
                break;
            }
        }
    } elseif (isset($_GET['new'])) {
        $maxSort = 0;
        foreach ($shelves as $shelf) {
            $maxSort = max($maxSort, (int)$shelf['sort']);
        }
        $form = [
            'id' => '', 'label' => '', 'title' => '', 'path' => '', 'kind' => 'movie',
            'source' => (string)$defaultSourceId, 'blurb' => '', 'sort' => $maxSort + 1,
            'enabled' => true, 'editing_id' => '',
        ];
        $editing = false;
    }
}

$actions = '<a class="btn btn--primary btn--sm" href="shelves.php?new=1">' . ctg_icon('plus', 15) . '<span>Add shelf</span></a>';

ctg_admin_head('Shelves', 'shelves', 'Shelves are the collections visitors browse: a label, a folder path on a source, and a display order.', $actions);
?>
<?php if ($form !== null): ?>
<section class="panel" aria-labelledby="shelf-form-title">
    <div class="panel__head">
        <div>
            <h2 class="panel__title" id="shelf-form-title"><?= $editing ? 'Edit shelf' : 'Add a shelf' ?></h2>
            <p class="panel__hint">The path is relative to the selected source’s base URL. Example: base <code>https://ftp.ctgfun.com</code> + path <code>English</code> reads <code>https://ftp.ctgfun.com/English/</code>.</p>
        </div>
        <a class="text-link" href="shelves.php"><?= ctg_icon('x', 15) ?><span>Close</span></a>
    </div>
    <?php ctg_admin_errors($errors); ?>
    <form class="admin-form" method="post" action="shelves.php" novalidate>
        <?= ctg_csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($editing): ?>
            <input type="hidden" name="editing" value="1">
            <input type="hidden" name="original_id" value="<?= e($form['editing_id'] ?? '') ?>">
        <?php endif; ?>
        <div class="form-grid">
            <div class="form-row">
                <label class="form-label" for="shelfId">Shelf id <span class="form-optional"><?= $editing ? 'fixed' : 'optional' ?></span></label>
                <?php if ($editing): ?>
                    <input class="form-input form-input--mono" id="shelfId" type="text" value="<?= e($form['editing_id'] ?? '') ?>" disabled>
                    <p class="form-hint">Used in browse links (<code>browse.php?c=…</code>). Ids never change.</p>
                <?php else: ?>
                    <input class="form-input form-input--mono" id="shelfId" name="id" type="text" value="<?= e($form['id']) ?>" maxlength="40" placeholder="e.g. documentaries" pattern="[a-z0-9]+(?:-[a-z0-9]+)*">
                    <p class="form-hint">Lowercase letters, numbers and dashes. Left blank, it is made from the label.</p>
                <?php endif; ?>
            </div>
            <div class="form-row">
                <label class="form-label" for="shelfLabel">Label <span class="form-optional">short</span></label>
                <input class="form-input" id="shelfLabel" name="label" type="text" value="<?= e($form['label']) ?>" maxlength="50" required placeholder="e.g. English">
                <p class="form-hint">Appears in the search summary and admin lists.</p>
            </div>
            <div class="form-row">
                <label class="form-label" for="shelfTitle">Title</label>
                <input class="form-input" id="shelfTitle" name="title" type="text" value="<?= e($form['title']) ?>" maxlength="80" placeholder="e.g. English cinema">
                <p class="form-hint">The heading on the shelf page, footer and home page. Defaults to the label.</p>
            </div>
            <div class="form-row">
                <label class="form-label" for="shelfPath">Folder path</label>
                <input class="form-input form-input--mono" id="shelfPath" name="path" type="text" value="<?= e($form['path']) ?>" maxlength="300" required placeholder="e.g. Indian/Hindi Movies">
                <p class="form-hint">No leading slash, no <code>..</code>. Case must match the folder on the server.</p>
            </div>
            <div class="form-row">
                <label class="form-label" for="shelfSource">Source</label>
                <select class="form-input" id="shelfSource" name="source">
                    <?php foreach ($sources as $source): ?>
                        <option value="<?= e($source['id']) ?>"<?= $form['source'] === $source['id'] ? ' selected' : '' ?>><?= e($source['label']) ?> (<?= e($source['id']) ?>)<?= empty($source['enabled']) ? ' — disabled' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <label class="form-label" for="shelfKind">Kind</label>
                <select class="form-input" id="shelfKind" name="kind">
                    <option value="movie"<?= $form['kind'] === 'movie' ? ' selected' : '' ?>>Films</option>
                    <option value="series"<?= $form['kind'] === 'series' ? ' selected' : '' ?>>TV series</option>
                </select>
                <p class="form-hint">Series shelves get episode labels and season metadata.</p>
            </div>
            <div class="form-row">
                <label class="form-label" for="shelfSort">Order <span class="form-optional">1–999</span></label>
                <input class="form-input" id="shelfSort" name="sort" type="number" min="1" max="999" value="<?= (int)$form['sort'] ?>">
                <p class="form-hint">Lower numbers come first and set the “Collection 01” number.</p>
            </div>
            <div class="form-row form-row--full">
                <label class="form-label" for="shelfBlurb">Blurb <span class="form-optional">shown under the title</span></label>
                <textarea class="form-input form-textarea" id="shelfBlurb" name="blurb" rows="2" maxlength="240" placeholder="One sentence about what is on this shelf."><?= e($form['blurb']) ?></textarea>
            </div>
        </div>
        <label class="form-check">
            <input type="checkbox" name="enabled" value="1"<?= !empty($form['enabled']) ? ' checked' : '' ?>>
            <span class="form-check__text"><strong>Visible on the site</strong><span>Hidden shelves stay configured but vanish from browse, search, home and the footer. Their source must also be enabled.</span></span>
        </label>
        <div class="form-actions">
            <button class="btn btn--primary btn--md" type="submit"><?= ctg_icon('check', 16) ?><span><?= $editing ? 'Save shelf' : 'Add shelf' ?></span></button>
            <a class="btn btn--ghost btn--md" href="shelves.php">Cancel</a>
        </div>
    </form>
</section>
<div style="height: 20px"></div>
<?php endif; ?>

<?php if (!$shelves): ?>
    <div class="admin-empty">No shelves yet. Add one to start reading a folder from a source.</div>
<?php else: ?>
<div class="table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th class="admin-table__num">No.</th>
                <th>Shelf</th>
                <th class="hide-sm">Path &amp; source</th>
                <th class="hide-sm">Kind</th>
                <th>State</th>
                <th class="admin-table__right">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($shelves as $i => $shelf): ?>
                <?php
                $source = $sourceIndex[$shelf['source']] ?? null;
                $live = !empty($shelf['enabled']) && $source !== null && !empty($source['enabled']);
                $number = str_pad((string)max(1, (int)$shelf['sort']), 2, '0', STR_PAD_LEFT);
                ?>
                <tr>
                    <td class="admin-table__num"><span class="admin-table__sub"><?= e($number) ?></span></td>
                    <td>
                        <div class="admin-table__title"><?= e($shelf['title']) ?></div>
                        <div class="admin-table__sub"><?= e($shelf['label']) ?> · id: <?= e($shelf['id']) ?><?= $shelf['blurb'] !== '' ? ' · ' . e($shelf['blurb']) : '' ?></div>
                    </td>
                    <td class="hide-sm">
                        <div class="admin-table__sub" style="margin-top: 0; color: var(--text-2)">/<?= e($shelf['path']) ?></div>
                        <?php if ($source === null): ?>
                            <span class="badge badge--err" style="margin-top: 4px">Missing source</span>
                        <?php else: ?>
                            <span class="badge <?= !empty($source['enabled']) ? 'badge--info' : 'badge--off' ?>" style="margin-top: 4px"><?= e($source['label']) ?><?= empty($source['enabled']) ? ' · source off' : '' ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="hide-sm"><span class="badge"><?= $shelf['kind'] === 'series' ? 'Series' : 'Films' ?></span></td>
                    <td>
                        <?php if ($live): ?>
                            <span class="badge badge--ok">Live</span>
                        <?php elseif (!empty($shelf['enabled'])): ?>
                            <span class="badge badge--err">Blocked</span>
                        <?php else: ?>
                            <span class="badge badge--off">Hidden</span>
                        <?php endif; ?>
                    </td>
                    <td class="admin-table__actions-cell">
                        <div class="admin-table__actions">
                            <form class="inline-form" method="post" action="shelves.php">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="move">
                                <input type="hidden" name="id" value="<?= e($shelf['id']) ?>">
                                <input type="hidden" name="dir" value="up">
                                <button class="btn btn--ghost btn--xs" type="submit" aria-label="Move <?= e($shelf['title']) ?> up"<?= $i === 0 ? ' disabled' : '' ?>><?= ctg_icon('arrow-up', 14) ?><span class="sr-only">Up</span></button>
                            </form>
                            <form class="inline-form" method="post" action="shelves.php">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="move">
                                <input type="hidden" name="id" value="<?= e($shelf['id']) ?>">
                                <input type="hidden" name="dir" value="down">
                                <button class="btn btn--ghost btn--xs" type="submit" aria-label="Move <?= e($shelf['title']) ?> down"<?= $i === count($shelves) - 1 ? ' disabled' : '' ?>><?= ctg_icon('arrow-down', 14) ?><span class="sr-only">Down</span></button>
                            </form>
                            <a class="btn btn--secondary btn--xs" href="shelves.php?edit=<?= e(rawurlencode($shelf['id'])) ?>"><?= ctg_icon('edit', 14) ?><span>Edit</span></a>
                            <form class="inline-form" method="post" action="shelves.php">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= e($shelf['id']) ?>">
                                <button class="btn btn--ghost btn--xs" type="submit"><?= !empty($shelf['enabled']) ? 'Hide' : 'Show' ?></button>
                            </form>
                            <form class="inline-form" method="post" action="shelves.php" onsubmit="return confirm('Remove this shelf from the site? The folder on the file server is not touched.')">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= e($shelf['id']) ?>">
                                <button class="btn btn--danger btn--xs" type="submit" aria-label="Delete <?= e($shelf['title']) ?>"><?= ctg_icon('trash', 14) ?><span>Delete</span></button>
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
