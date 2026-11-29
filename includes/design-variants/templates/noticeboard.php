<main class="dv-shell nb-shell" id="main-content">
    <header class="nb-top">
        <?= designVariantBrand() ?>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 01</a>
    </header>
    <div class="nb-main">
        <section class="nb-hero" aria-labelledby="nb-title">
            <div>
                <p class="nb-kicker">Aklan Catholic College / Student elections</p>
                <h1 id="nb-title">The next chapter starts with your vote.</h1>
                <p class="nb-lede">One student ID. One confidential ballot. A chance to choose the people who will represent your campus.</p>
                <?= designVariantActions() ?>
            </div>
            <div class="nb-guide">
                <div class="nb-guide-head">
                    <h2>How voting works</h2>
                    <?= designVariantGuideLink() ?>
                </div>
                <ol>
                    <?php foreach ($steps as $index => $step): ?>
                        <li><span><?= $index + 1 ?></span><div><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></div></li>
                    <?php endforeach; ?>
                </ol>
            </div>
            <p class="nb-privacy">Ballots are anonymous. Administrators can see participation, never selections.</p>
        </section>
        <section class="nb-live dv-scroll" aria-labelledby="nb-live-title">
            <header class="nb-live-head">
                <p>Live board</p>
                <h2 id="nb-live-title">Elections right now</h2>
                <span><?= count($elections) ?> ongoing</span>
            </header>
            <div class="nb-election-list" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $election): ?>
                        <article class="nb-election">
                            <div class="nb-election-meta"><span><?= h(designVariantElectionType($election)) ?></span><span>Ongoing</span></div>
                            <h3><?= h($election['name']) ?></h3>
                            <p>Closes <?= h(designVariantCloseLabel($election)) ?></p>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>No election is live right now</h3><p>Upcoming elections will appear here when voting opens. Published results are still available.</p></div>
                <?php endif; ?>
            </div>
            <footer class="nb-live-foot">ACC student elections / Live information</footer>
        </section>
    </div>
</main>
