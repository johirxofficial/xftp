<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

ctg_admin_require();

$pages = ctg_pages(false, true);

$errors = [];
$form = null;
$editing = false;
$originalSlug = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ctg_csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $editing = !empty($_POST['editing']);
        $originalSlug = (string)($_POST['original_slug'] ?? '');
        $form = [
            'slug' => trim((string)($_POST['slug'] ?? '')),
            'title' => trim((string)($_POST['title'] ?? '')),
            'type' => (string)($_POST['type'] ?? 'content') === 'request' ? 'request' : 'content',
            'lede' => trim((string)($_POST['lede'] ?? '')),
            'body' => str_replace(["\r\n", "\r"], "\n", (string)($_POST['body'] ?? '')),
            'published' => !empty($_POST['published']),
            'show_footer' => !empty($_POST['show_footer']),
            'sort' => (int)($_POST['sort'] ?? 0),
        ];
        $form['body'] = trim($form['body']);

        $index = null;
        if ($editing) {
            foreach ($pages as $i => $page) {
                if ($page['slug'] === $originalSlug) {
                    $index = $i;
                    break;
                }
            }
            if ($index === null) {
                $errors[] = 'That page no longer exists. It may have been deleted in another tab.';
            }
        }

        $slug = $form['slug'] !== '' ? ctg_slugify($form['slug'], '', 60) : ctg_slugify($form['title'], '', 60);
        if ($slug === '' || !ctg_is_valid_slug($slug, 2, 60)) {
            $errors[] = 'The web address needs 2 to 60 characters: lowercase letters, numbers and single dashes.';
        } else {
            foreach ($pages as $i => $page) {
                if ($page['slug'] === $slug && (!$editing || $i !== $index)) {
                    $errors[] = 'Another page already uses the address “' . $slug . '”. Choose a different one.';
                    break;
                }
            }
        }
        $form['slug'] = $slug;

        if ($form['title'] === '') {
            $errors[] = 'Give the page a title.';
        } elseif (mb_strlen($form['title'], 'UTF-8') > 100) {
            $errors[] = 'Keep the title under 100 characters.';
        }
        if (mb_strlen($form['lede'], 'UTF-8') > 300) {
            $errors[] = 'Keep the lede under 300 characters.';
        }
        if (strlen($form['body']) > 100000) {
            $errors[] = 'The body is too long for one page. Keep it under 100,000 characters.';
        }
        if ($form['sort'] < 1 || $form['sort'] > 999) {
            $maxSort = 0;
            foreach ($pages as $i => $page) {
                if ($editing && $i === $index) {
                    continue;
                }
                $maxSort = max($maxSort, (int)$page['sort']);
            }
            $form['sort'] = $maxSort + 1;
        }

        if (!$errors) {
            $row = [
                'slug' => $slug,
                'title' => $form['title'],
                'type' => $form['type'],
                'lede' => $form['lede'],
                'body' => $form['body'],
                'published' => $form['published'],
                'show_footer' => $form['show_footer'],
                'sort' => $form['sort'],
                'updated_at' => time(),
            ];
            if ($editing) {
                $pages[$index] = $row;
                $message = 'Page “' . $form['title'] . '” saved.';
            } else {
                $pages[] = $row;
                $message = 'Page “' . $form['title'] . '” created.';
            }
            if (ctg_pages_save(array_values($pages))) {
                ctg_flash('ok', $message);
                header('Location: pages.php', true, 303);
                exit;
            }
            $errors[] = 'The page could not be saved. Check that the data folder is writable.';
        }
        http_response_code(422);
        $form['original'] = $originalSlug;
    } elseif ($action === 'delete') {
        $slug = (string)($_POST['slug'] ?? '');
        $index = null;
        foreach ($pages as $i => $page) {
            if ($page['slug'] === $slug) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            ctg_flash('error', 'That page no longer exists.');
        } else {
            $removed = $pages[$index];
            array_splice($pages, $index, 1);
            if (ctg_pages_save(array_values($pages))) {
                ctg_flash('ok', 'Page “' . $removed['title'] . '” deleted.');
            } else {
                ctg_flash('error', 'The page could not be deleted. Check that the data folder is writable.');
            }
        }
        header('Location: pages.php', true, 303);
        exit;
    } elseif ($action === 'toggle') {
        $slug = (string)($_POST['slug'] ?? '');
        $done = false;
        foreach ($pages as $i => $page) {
            if ($page['slug'] === $slug) {
                $pages[$i]['published'] = empty($page['published']);
                if (ctg_pages_save(array_values($pages))) {
                    ctg_flash($pages[$i]['published'] ? 'ok' : 'warn', 'Page “' . $page['title'] . '” is now ' . ($pages[$i]['published'] ? 'published.' : 'a draft — hidden from visitors.'));
                } else {
                    ctg_flash('error', 'The page could not be updated.');
                }
                $done = true;
                break;
            }
        }
        if (!$done) {
            ctg_flash('error', 'That page no longer exists.');
        }
        header('Location: pages.php', true, 303);
        exit;
    }
}

if ($form === null) {
    $editSlug = (string)($_GET['edit'] ?? '');
    if ($editSlug !== '') {
        foreach ($pages as $page) {
            if ($page['slug'] === $editSlug) {
                $form = $page;
                $form['original'] = $page['slug'];
                $editing = true;
                break;
            }
        }
    } elseif (isset($_GET['new'])) {
        $maxSort = 0;
        foreach ($pages as $page) {
            $maxSort = max($maxSort, (int)$page['sort']);
        }
        $form = [
            'slug' => '', 'title' => '', 'type' => 'content', 'lede' => '', 'body' => '',
            'published' => true, 'show_footer' => true, 'sort' => $maxSort + 1, 'original' => '',
        ];
        $editing = false;
    }
}

$actions = '<a class="btn btn--primary btn--sm" href="pages.php?new=1">' . ctg_icon('plus', 15) . '<span>Add page</span></a>';

ctg_admin_head('Pages', 'pages', 'Public pages such as About, FAQ, Privacy and the title request form. Written in a small, safe Markdown subset.', $actions);
?>
<?php if ($form !== null): ?>
<section class="panel" aria-labelledby="page-form-title">
    <div class="panel__head">
        <div>
            <h2 class="panel__title" id="page-form-title"><?= $editing ? 'Edit page' : 'Add a page' ?></h2>
            <p class="panel__hint">Public address: <code>pages.php?slug=<?= e($form['slug'] !== '' ? $form['slug'] : 'your-page') ?></code></p>
        </div>
        <a class="text-link" href="pages.php"><?= ctg_icon('x', 15) ?><span>Close</span></a>
    </div>
    <?php ctg_admin_errors($errors); ?>
    <form class="admin-form" method="post" action="pages.php" novalidate>
        <?= ctg_csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($editing): ?>
            <input type="hidden" name="editing" value="1">
            <input type="hidden" name="original_slug" value="<?= e($form['original'] ?? '') ?>">
        <?php endif; ?>
        <div class="form-grid">
            <div class="form-row">
                <label class="form-label" for="pageTitle">Title</label>
                <input class="form-input" id="pageTitle" name="title" type="text" value="<?= e($form['title']) ?>" maxlength="100" required placeholder="e.g. About this archive">
            </div>
            <div class="form-row">
                <label class="form-label" for="pageSlug">Web address <span class="form-optional">slug</span></label>
                <input class="form-input form-input--mono" id="pageSlug" name="slug" type="text" value="<?= e($form['slug']) ?>" maxlength="60" placeholder="e.g. about" pattern="[a-z0-9]+(?:-[a-z0-9]+)*">
                <p class="form-hint">Lowercase letters, numbers and dashes. Left blank on a new page, it is made from the title. Changing it breaks old links.</p>
            </div>
            <div class="form-row">
                <label class="form-label" for="pageType">Page type</label>
                <select class="form-input" id="pageType" name="type">
                    <option value="content"<?= $form['type'] === 'content' ? ' selected' : '' ?>>Content page</option>
                    <option value="request"<?= $form['type'] === 'request' ? ' selected' : '' ?>>Request form (adds the title request form)</option>
                </select>
                <p class="form-hint">Request pages show the form beside the body text and send entries to the Requests inbox.</p>
            </div>
            <div class="form-row">
                <label class="form-label" for="pageSort">Order <span class="form-optional">1–999</span></label>
                <input class="form-input" id="pageSort" name="sort" type="number" min="1" max="999" value="<?= (int)$form['sort'] ?>">
                <p class="form-hint">Lower numbers come first in the footer.</p>
            </div>
            <div class="form-row form-row--full">
                <label class="form-label" for="pageLede">Lede <span class="form-optional">intro line under the title</span></label>
                <textarea class="form-input form-textarea" id="pageLede" name="lede" rows="2" maxlength="300"><?= e($form['lede']) ?></textarea>
            </div>
            <div class="form-row form-row--full">
                <label class="form-label" for="pageBody">Body <span class="form-optional">Markdown</span></label>
                <textarea class="form-input form-textarea form-textarea--code" id="pageBody" name="body" rows="16" spellcheck="true"><?= e($form['body']) ?></textarea>
                <div class="md-hint">
                    <p><strong>Formatting:</strong> <code>## Heading</code> for section headings, blank lines between paragraphs, <code>**bold**</code>, <code>*italic*</code>, <code>[link text](pages.php?slug=faq)</code>, <code>- item</code> for bullet lists, <code>1. item</code> for numbered lists, <code>&gt; quote</code> and <code>---</code> for a divider.</p>
                    <p>Raw HTML is shown as text, never executed. Links may be http(s) addresses or relative paths inside this site.</p>
                </div>
            </div>
        </div>
        <div class="check-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr))">
            <label class="form-check">
                <input type="checkbox" name="published" value="1"<?= !empty($form['published']) ? ' checked' : '' ?>>
                <span class="form-check__text"><strong>Published</strong><span>Visible to visitors at its public address. Unpublished pages return “not found”.</span></span>
            </label>
            <label class="form-check">
                <input type="checkbox" name="show_footer" value="1"<?= !empty($form['show_footer']) ? ' checked' : '' ?>>
                <span class="form-check__text"><strong>Link in the footer</strong><span>Adds the page to the Pages column in the site footer.</span></span>
            </label>
        </div>
        <div class="form-actions">
            <button class="btn btn--primary btn--md" type="submit"><?= ctg_icon('check', 16) ?><span><?= $editing ? 'Save page' : 'Create page' ?></span></button>
            <a class="btn btn--ghost btn--md" href="pages.php">Cancel</a>
            <?php if ($editing && !empty($form['published'])): ?>
                <a class="btn btn--secondary btn--md" href="../pages.php?slug=<?= e(rawurlencode((string)($form['original'] ?? ''))) ?>" target="_blank" rel="noopener"><?= ctg_icon('eye', 16) ?><span>View page</span></a>
            <?php endif; ?>
        </div>
    </form>
</section>
<div style="height: 20px"></div>
<?php endif; ?>

<?php if (!$pages): ?>
    <div class="admin-empty">No pages yet. Add an About or FAQ page, or a request page with the built-in form.</div>
<?php else: ?>
<div class="table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th class="admin-table__num">No.</th>
                <th>Page</th>
                <th class="hide-sm">Type</th>
                <th class="hide-sm">Footer</th>
                <th>State</th>
                <th class="hide-sm">Updated</th>
                <th class="admin-table__right">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($pages as $page): ?>
                <?php $number = str_pad((string)max(1, (int)$page['sort']), 2, '0', STR_PAD_LEFT); ?>
                <tr>
                    <td class="admin-table__num"><span class="admin-table__sub"><?= e($number) ?></span></td>
                    <td>
                        <div class="admin-table__title"><?= e($page['title']) ?></div>
                        <div class="admin-table__sub">pages.php?slug=<?= e($page['slug']) ?><?= $page['lede'] !== '' ? ' · ' . e(mb_strimwidth($page['lede'], 0, 90, '…', 'UTF-8')) : '' ?></div>
                    </td>
                    <td class="hide-sm">
                        <span class="badge <?= $page['type'] === 'request' ? 'badge--info' : '' ?>"><?= $page['type'] === 'request' ? 'Request form' : 'Content' ?></span>
                    </td>
                    <td class="hide-sm"><?= !empty($page['show_footer']) ? '<span class="badge badge--info">In footer</span>' : '<span class="admin-table__sub">Not linked</span>' ?></td>
                    <td>
                        <span class="badge <?= !empty($page['published']) ? 'badge--ok' : 'badge--off' ?>"><?= !empty($page['published']) ? 'Published' : 'Draft' ?></span>
                    </td>
                    <td class="hide-sm"><span class="admin-table__sub"><?= e(date('j M Y', (int)$page['updated_at'])) ?></span></td>
                    <td class="admin-table__actions-cell">
                        <div class="admin-table__actions">
                            <?php if (!empty($page['published'])): ?>
                                <a class="btn btn--ghost btn--xs" href="../pages.php?slug=<?= e(rawurlencode($page['slug'])) ?>" target="_blank" rel="noopener" aria-label="View <?= e($page['title']) ?>"><?= ctg_icon('eye', 14) ?><span>View</span></a>
                            <?php endif; ?>
                            <a class="btn btn--secondary btn--xs" href="pages.php?edit=<?= e(rawurlencode($page['slug'])) ?>"><?= ctg_icon('edit', 14) ?><span>Edit</span></a>
                            <form class="inline-form" method="post" action="pages.php">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="slug" value="<?= e($page['slug']) ?>">
                                <button class="btn btn--ghost btn--xs" type="submit"><?= !empty($page['published']) ? 'Unpublish' : 'Publish' ?></button>
                            </form>
                            <form class="inline-form" method="post" action="pages.php" onsubmit="return confirm('Delete this page? It disappears from the public site immediately.')">
                                <?= ctg_csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="slug" value="<?= e($page['slug']) ?>">
                                <button class="btn btn--danger btn--xs" type="submit" aria-label="Delete <?= e($page['title']) ?>"><?= ctg_icon('trash', 14) ?><span>Delete</span></button>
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
