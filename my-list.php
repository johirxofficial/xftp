<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';

$pageTitle = 'My list · ' . ctg_site_name();
$pageDescription = 'Films and series you saved on this device, plus everything you are part-way through watching.';
$nav = 'mylist';
$bodyClass = 'page-mylist';

require __DIR__ . '/inc/header.php';
?>
<main id="main" class="page-pad">
    <div class="container">
        <?= ctg_breadcrumb([
            ['label' => 'Home', 'href' => 'index.php'],
            ['label' => 'My list', 'href' => ''],
        ]) ?>

        <header class="page-head page-head--simple">
            <div class="page-head__copy">
                <p class="eyebrow">Saved on this device</p>
                <h1 class="page-title">My list</h1>
                <p class="page-lede">Films and series you bookmarked stay in this browser. Nothing is uploaded, and clearing your browser data clears the list.</p>
            </div>
        </header>

        <section class="section section--tight" data-continue-section hidden aria-labelledby="mylist-continue-title">
            <div class="section-head">
                <h2 class="section-head__title" id="mylist-continue-title"><?= ctg_cue(20, 'cue--accent') ?><span>Continue watching</span></h2>
                <button class="text-link text-link--button" type="button" data-clear-continue>Clear history</button>
            </div>
            <div class="film-grid" data-continue-grid></div>
        </section>

        <section class="section section--tight" aria-labelledby="mylist-title">
            <div class="section-head">
                <h2 class="section-head__title" id="mylist-title"><?= ctg_cue(20, 'cue--accent') ?><span>Saved titles</span></h2>
                <span class="section-head__meta" data-mylist-total hidden></span>
            </div>
            <div class="film-grid" data-mylist-grid></div>
            <div class="notice notice--left" data-mylist-empty>
                <div class="notice__cue"><?= ctg_cue(28) ?></div>
                <h3 class="notice__title">Nothing saved yet</h3>
                <p class="notice__text">Use the bookmark button on any film or series card, or on a title page, and it will wait for you here.</p>
                <a class="btn btn--primary btn--md" href="index.php#collections"><?= ctg_icon('arrow-right', 16) ?><span>Browse shelves</span></a>
            </div>
        </section>
    </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
