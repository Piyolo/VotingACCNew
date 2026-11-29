<main class="dv-shell cm-shell" id="main-content">
    <div class="cm-ticker" aria-label="Election status"><span>ACC student elections</span><strong><?= count($elections) ?> election<?= count($elections) === 1 ? '' : 's' ?> ongoing</strong><span>Polling hours 8:00 AM – 5:00 PM</span></div>
    <header class="cm-top">
        <?= designVariantBrand('accvote / the commons') ?>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 10</a>
    </header>
    <div class="cm-main">
        <section class="cm-hero" aria-labelledby="cm-title">
            <p class="cm-kicker">A shared space for every student</p>
            <h1 id="cm-title">Your voice belongs here.</h1>
            <p>Choose your SSG and faculty representatives in one place. One confidential ballot, submitted once.</p>
            <?= designVariantActions() ?>
        </section>
        <section class="cm-board dv-scroll" aria-labelledby="cm-live-title">
            <div class="cm-board-label"><span>Community board</span><b>Live</b></div>
            <h2 id="cm-live-title">Elections right now</h2>
            <div class="cm-election-list" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $election): ?>
                        <article class="cm-election"><div><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3></div><span>Closes <?= h(designVariantCloseLabel($election)) ?></span></article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>No election on the board</h3><p>Upcoming elections will appear here when voting opens.</p></div>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <section class="cm-guide" aria-labelledby="cm-guide-title">
        <div class="cm-guide-heading"><h2 id="cm-guide-title">How voting works</h2><?= designVariantGuideLink() ?></div>
        <ol><?php foreach ($steps as $index => $step): ?><li><span>0<?= $index + 1 ?></span><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></li><?php endforeach; ?></ol>
        <p class="cm-privacy">Anonymous ballots. Visible participation. Private choices.</p>
    </section>
</main>
