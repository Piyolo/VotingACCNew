<main class="dv-shell fd-shell" id="main-content">
    <header class="fd-top">
        <?= designVariantBrand('accvote / field notes') ?>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 09</a>
    </header>
    <div class="fd-main">
        <section class="fd-hero" aria-labelledby="fd-title">
            <p class="fd-kicker">Notes from the student body</p>
            <h1 id="fd-title">A better campus starts with a choice.</h1>
            <p class="fd-lede">Read the live election board, sign in with your student ID, and make one confidential vote count.</p>
            <?= designVariantActions() ?>
            <div class="fd-margin-note"><span>Remember</span><p>You can skip any position. Your ballot is still valid.</p></div>
        </section>
        <section class="fd-live dv-scroll" aria-labelledby="fd-live-title">
            <header class="fd-live-head"><p>Field report / Live</p><h2 id="fd-live-title">Elections right now</h2><span><?= count($elections) ?> ongoing</span></header>
            <div class="fd-election-list" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $election): ?>
                        <article class="fd-election"><span class="fd-mark" aria-hidden="true"></span><div><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3><small>Closes <?= h(designVariantCloseLabel($election)) ?></small></div></article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>The field is quiet</h3><p>No election is live right now. Published results are still available.</p></div>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <section class="fd-guide" aria-labelledby="fd-guide-title">
        <div><p>Three simple notes</p><h2 id="fd-guide-title">How voting works</h2></div>
        <ol><?php foreach ($steps as $index => $step): ?><li><span>0<?= $index + 1 ?></span><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></li><?php endforeach; ?></ol>
        <?= designVariantGuideLink() ?>
    </section>
</main>
