<main class="dv-shell cp-shell" id="main-content">
    <aside class="cp-rail">
        <?= designVariantBrand('accvote / campus') ?>
        <div class="cp-rail-copy"><p>Student elections</p><h1>Meet your<br>next leaders.</h1><span>Aklan Catholic College</span></div>
        <?= designVariantActions() ?>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 07</a>
    </aside>
    <section class="cp-content dv-scroll" aria-labelledby="cp-title">
        <header class="cp-content-head"><p>Campus common / Live board</p><h2 id="cp-title">Elections right now</h2><span><?= count($elections) ?> ongoing</span></header>
        <div class="cp-election-list" aria-live="polite">
            <?php if ($visibleElections): ?>
                <?php foreach ($visibleElections as $election): ?>
                    <article class="cp-election"><div><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3></div><div><span>Ongoing</span><small>Closes <?= h(designVariantCloseLabel($election)) ?></small></div></article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="dv-empty"><h3>A quiet board for now</h3><p>No election is live. Upcoming elections will appear here automatically.</p></div>
            <?php endif; ?>
        </div>
        <section class="cp-guide" aria-labelledby="cp-guide-title">
            <div><p>Quick guide</p><h2 id="cp-guide-title">How voting works</h2></div>
            <ol>
                <?php foreach ($steps as $index => $step): ?>
                    <li><span>0<?= $index + 1 ?></span><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></li>
                <?php endforeach; ?>
            </ol>
            <?= designVariantGuideLink() ?>
        </section>
        <footer class="cp-foot">Ballots are anonymous. One submission per election.</footer>
    </section>
</main>
