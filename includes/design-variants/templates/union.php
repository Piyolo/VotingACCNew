<main class="dv-shell un-shell" id="main-content">
    <header class="un-top">
        <?= designVariantBrand('accvote / student union') ?>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 04</a>
    </header>
    <div class="un-main">
        <section class="un-hero" aria-labelledby="un-title">
            <p class="un-kicker">Made for ACC students</p>
            <h1 id="un-title">We are<br>the vote.</h1>
            <p class="un-lede">Choose the leaders who will speak for your faculty, your program, and your campus.</p>
            <?= designVariantActions() ?>
        </section>
        <section class="un-live dv-scroll" aria-labelledby="un-live-title">
            <div class="un-live-title"><span>Live now</span><h2 id="un-live-title">What's on the ballot</h2><b><?= count($elections) ?></b></div>
            <div class="un-election-list" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $election): ?>
                        <article class="un-election"><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3><span>Closes <?= h(designVariantCloseLabel($election)) ?></span></article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>Nothing live yet</h3><p>Upcoming elections will appear here. You can still open published results.</p></div>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <section class="un-steps" aria-labelledby="un-guide-title">
        <div class="un-steps-title"><h2 id="un-guide-title">How voting works</h2><?= designVariantGuideLink() ?></div>
        <ol>
            <?php foreach ($steps as $index => $step): ?>
                <li><span><?= $index + 1 ?></span><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></li>
            <?php endforeach; ?>
        </ol>
    </section>
</main>
