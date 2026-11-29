<main class="dv-shell nt-shell" id="main-content">
    <header class="nt-top">
        <?= designVariantBrand('accvote / night polls') ?>
        <div class="nt-clock"><span>Polling window</span><strong>8:00 AM – 5:00 PM</strong></div>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 08</a>
    </header>
    <div class="nt-main">
        <section class="nt-hero" aria-labelledby="nt-title">
            <p class="nt-kicker">ACC student elections / After hours</p>
            <h1 id="nt-title">The polls<br>are yours.</h1>
            <p>Sign in, review every race, and submit one confidential ballot. Your choices stay sealed.</p>
            <?= designVariantActions() ?>
            <div class="nt-line"><span></span><small>Anonymous ballot / Secure session / One submission</small></div>
        </section>
        <section class="nt-live dv-scroll" aria-labelledby="nt-live-title">
            <div class="nt-live-head"><span class="nt-live-dot" aria-hidden="true"></span><p>Live now</p><h2 id="nt-live-title">Open elections</h2><b><?= count($elections) ?></b></div>
            <div class="nt-election-list" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $election): ?>
                        <article class="nt-election"><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3><span>Closes <?= h(designVariantCloseLabel($election)) ?></span></article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>No live polls</h3><p>The next election will appear here when voting opens.</p></div>
                <?php endif; ?>
            </div>
            <div class="nt-guide"><h2>How voting works</h2><ol><?php foreach ($steps as $index => $step): ?><li><span>0<?= $index + 1 ?></span><div><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></div></li><?php endforeach; ?></ol><?= designVariantGuideLink() ?></div>
        </section>
    </div>
</main>
