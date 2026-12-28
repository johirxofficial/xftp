<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

$siteName = ctg_site_name();
$slug = strtolower(trim((string)($_GET['slug'] ?? '')));

if ($slug === '') {
    $published = ctg_pages(true);
    if ($published) {
        header('Location: pages.php?slug=' . rawurlencode($published[0]['slug']), true, 302);
        exit;
    }
    http_response_code(404);
    $pageTitle = 'Pages · ' . $siteName;
    $nav = '';
    $bodyClass = 'page-content';
    require __DIR__ . '/inc/header.php';
    echo '<main id="main" class="container page-pad">' . ctg_notice('There are no pages yet', 'Public pages published from the admin panel will appear here.', 'index.php', 'Back to home') . '</main>';
    require __DIR__ . '/inc/footer.php';
    exit;
}

$page = ctg_page($slug, true);
if ($page === null) {
    http_response_code(404);
    $pageTitle = 'Page not found · ' . $siteName;
    $nav = '';
    $bodyClass = 'page-content';
    require __DIR__ . '/inc/header.php';
    echo '<main id="main" class="page-pad"><div class="container page-shell">'
        . ctg_breadcrumb([['label' => 'Home', 'href' => 'index.php'], ['label' => 'Page not found', 'href' => '']])
        . ctg_notice('That page does not exist', 'It may have been moved, or it is not published right now.', 'index.php', 'Back to home')
        . '</div></main>';
    require __DIR__ . '/inc/footer.php';
    exit;
}

$isRequest = $page['type'] === 'request';
$errors = [];
$old = ['title' => '', 'note' => '', 'contact' => ''];
$sent = isset($_GET['sent']) && $_GET['sent'] === '1';
$status = 200;

if ($isRequest) {
    ctg_session_start();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $old['title'] = trim((string)($_POST['title'] ?? ''));
        $old['note'] = trim((string)($_POST['note'] ?? ''));
        $old['contact'] = trim((string)($_POST['contact'] ?? ''));
        $trap = trim((string)($_POST['website'] ?? ''));

        if (!ctg_csrf_check()) {
            $status = 422;
            $errors[] = 'Your session had expired, so the form was not sent. Please check the details and send it again.';
        } elseif ($trap !== '') {
            // Honeypot filled in: silently treat as sent.
            header('Location: pages.php?slug=' . rawurlencode($page['slug']) . '&sent=1', true, 303);
            exit;
        } else {
            $old['title'] = str_replace(["\r", "\n"], ' ', $old['title']);
            $old['contact'] = str_replace(["\r", "\n"], ' ', $old['contact']);
            $titleLength = mb_strlen($old['title'], 'UTF-8');

            if ($titleLength < 2) {
                $errors[] = 'Please write the name of the film or series you are looking for.';
            } elseif ($titleLength > 160) {
                $errors[] = 'Keep the title under 160 characters.';
            }
            if (mb_strlen($old['note'], 'UTF-8') > 1000) {
                $errors[] = 'Keep the note under 1,000 characters.';
            }
            if (mb_strlen($old['contact'], 'UTF-8') > 160) {
                $errors[] = 'Keep the contact detail under 160 characters.';
            }

            if (!$errors) {
                $ipHash = ctg_client_hash();
                $recent = 0;
                foreach (ctg_requests(true) as $existing) {
                    if ($existing['ip_hash'] === $ipHash && $existing['created_at'] > time() - 3600) {
                        $recent++;
                    }
                }
                if ($recent >= 5) {
                    $errors[] = 'You have already sent several requests in the last hour. Please wait a while before sending another.';
                } elseif (!ctg_requests_add($old['title'], $old['note'], $old['contact'], $ipHash)) {
                    $errors[] = 'The request could not be saved right now. Please try again in a moment.';
                } else {
                    header('Location: pages.php?slug=' . rawurlencode($page['slug']) . '&sent=1', true, 303);
                    exit;
                }
            }
        }

        if ($errors) {
            $status = 422;
            $sent = false;
        }
    }
}

http_response_code($status);

$pageTitle = $page['title'] . ' · ' . $siteName;
$pageDescription = $page['lede'] !== '' ? $page['lede'] : $page['title'] . ' on ' . $siteName;
$nav = '';
$bodyClass = 'page-content';
require __DIR__ . '/inc/header.php';
?>
<main id="main" class="page-pad">
    <div class="container page-shell">
        <?= ctg_breadcrumb([
            ['label' => 'Home', 'href' => 'index.php'],
            ['label' => $page['title'], 'href' => ''],
        ]) ?>

        <header class="page-head page-head--simple">
            <div class="page-head__copy">
                <p class="eyebrow"><?= $isRequest ? 'Requests' : 'Page' ?></p>
                <h1 class="page-title"><?= e($page['title']) ?></h1>
                <?php if ($page['lede'] !== ''): ?>
                    <p class="page-lede"><?= e($page['lede']) ?></p>
                <?php endif; ?>
            </div>
        </header>

        <div class="page-layout<?= $isRequest ? ' page-layout--form' : '' ?>">
            <article class="prose">
                <?= ctg_markdown($page['body']) ?>
            </article>

            <?php if ($isRequest): ?>
            <section class="request-card" aria-labelledby="request-form-title">
                <h2 class="request-card__title" id="request-form-title">Leave a request</h2>

                <?php if ($sent): ?>
                    <div class="form-success" role="status">
                        <?= ctg_icon('check', 18) ?>
                        <div>
                            <strong>Request received</strong>
                            <p>Thank you. It is in the librarian's inbox and will be reviewed from time to time.</p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <div class="form-errors" role="alert">
                        <strong>Please check the form</strong>
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form class="request-form" method="post" action="pages.php?slug=<?= e(rawurlencode($page['slug'])) ?>">
                    <?= ctg_csrf_field() ?>
                    <div class="form-row">
                        <label class="form-label" for="requestTitle">Film or series <span aria-hidden="true">*</span></label>
                        <input class="form-input" id="requestTitle" name="title" type="text" required maxlength="160" value="<?= e($old['title']) ?>" placeholder="e.g. A Separation (2011)" autocomplete="off">
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="requestNote">Note <span class="form-optional">optional</span></label>
                        <textarea class="form-input form-textarea" id="requestNote" name="note" rows="3" maxlength="1000" placeholder="Season, episode, quality or anything that helps narrow it down."><?= e($old['note']) ?></textarea>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="requestContact">Contact <span class="form-optional">optional</span></label>
                        <input class="form-input" id="requestContact" name="contact" type="text" maxlength="160" value="<?= e($old['contact']) ?>" placeholder="Email or handle, if you want a reply" autocomplete="off">
                    </div>
                    <div class="hp-field" aria-hidden="true">
                        <label for="requestWebsite">Leave this field empty</label>
                        <input id="requestWebsite" name="website" type="text" tabindex="-1" autocomplete="off">
                    </div>
                    <button class="btn btn--primary btn--md request-form__submit" type="submit"><?= ctg_icon('inbox', 16) ?><span>Send request</span></button>
                    <p class="form-hint">No account is needed. Requests are stored on this site until they are reviewed.</p>
                </form>
            </section>
            <?php endif; ?>
        </div>

        <p class="page-updated">Last updated <?= e(date('j F Y', (int)$page['updated_at'])) ?></p>
    </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
