<main class="dv-shell sg-shell" id="main-content">
    <header class="sg-top">
        <?= designVariantBrand('accvote / civic signal') ?>
        <nav class="sg-top-links" aria-label="Primary actions">
            <a href="<?= appUrl('student/login.php') ?>">Login</a>
            <a href="<?= appUrl('student/register.php') ?>">Register</a>
            <a href="<?= appUrl('public/results.php') ?>">Live Results</a>
        </nav>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 05</a>
    </header>
    <div class="sg-grid">
        <section class="sg-hero" aria-labelledby="sg-title">
            <p class="sg-code">ACC / Student elections / 2026</p>
            <h1 id="sg-title">Vote with<br>clarity.</h1>
            <p>One confidential ballot for every available SSG and DSG race. Review, choose, confirm.</p>
            <div class="sg-signal" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
        </section>
        <section class="sg-live dv-scroll" aria-labelledby="sg-live-title">
            <div class="sg-live-head"><p>Live status</p><h2 id="sg-live-title">Elections right now</h2><span><?= count($elections) ?> open</span></div>
            <div class="sg-election-list" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $election): ?>
                        <article class="sg-election"><span class="sg-dot" aria-hidden="true"></span><div><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3><small><?= h(designVariantCloseLabel($election)) ?></small></div></article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>No live signal</h3><p>No election is currently open. Published results remain available.</p></div>
                <?php endif; ?>
            </div>
        </section>
        <section class="sg-guide" aria-labelledby="sg-guide-title">
            <div class="sg-guide-title"><span>03</span><h2 id="sg-guide-title">How voting works</h2><?= designVariantGuideLink() ?></div>
            <ol>
                <?php foreach ($steps as $index => $step): ?>
                    <li><span>0<?= $index + 1 ?></span><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></li>
                <?php endforeach; ?>
            </ol>
        </section>
        <aside class="sg-note"><strong>Ballot secrecy</strong><p>Admins can see who participated, never how anyone voted.</p></aside>
    </div>
</main>
