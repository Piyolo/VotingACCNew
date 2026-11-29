<main class="dv-shell as-shell" id="main-content">
    <header class="as-top">
        <?= designVariantBrand('accvote / assembly') ?>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 06</a>
    </header>
    <div class="as-main">
        <section class="as-hero" aria-labelledby="as-title">
            <p class="as-kicker">Aklan Catholic College calls</p>
            <h1 id="as-title">All students.<br>One voice.</h1>
            <p class="as-lede">The SSG and faculty DSG elections are your opportunity to choose the next set of campus representatives.</p>
            <div class="as-action-panel"><?= designVariantActions() ?></div>
        </section>
        <section class="as-agenda dv-scroll" aria-labelledby="as-live-title">
            <header class="as-agenda-head"><span>Live agenda</span><h2 id="as-live-title">Elections right now</h2><b><?= count($elections) ?></b></header>
            <div class="as-election-list" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $index => $election): ?>
                        <article class="as-election"><span class="as-number"><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></span><div><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3><small>Closes <?= h(designVariantCloseLabel($election)) ?></small></div><strong>Open</strong></article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>No election is open</h3><p>The next election will be listed here when polling begins.</p></div>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <section class="as-guide" aria-labelledby="as-guide-title">
        <h2 id="as-guide-title">The three-step assembly</h2>
        <?= designVariantGuideLink() ?>
        <ol>
            <?php foreach ($steps as $index => $step): ?>
                <li><span>0<?= $index + 1 ?></span><div><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></div></li>
            <?php endforeach; ?>
        </ol>
    </section>
</main>
