<main class="dv-shell ds-shell" id="main-content">
    <header class="ds-top">
        <?= designVariantBrand('accvote / election desk') ?>
        <div class="ds-top-meta"><span>Polling hours</span><strong>8:00 AM – 5:00 PM</strong></div>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 03</a>
    </header>
    <div class="ds-main">
        <section class="ds-intro" aria-labelledby="ds-title">
            <p class="ds-code">SSG + DSG / ACC</p>
            <h1 id="ds-title">Your ballot.<br>Your desk.</h1>
            <p>Review every available race, make your choices, and confirm once. Blank positions are allowed.</p>
            <?= designVariantActions() ?>
            <div class="ds-assurance"><strong>Confidential by design</strong><span>Your name is never attached to your selections.</span></div>
        </section>
        <section class="ds-content dv-scroll" aria-labelledby="ds-live-title">
            <div class="ds-section-head"><span>01</span><div><p>Live register</p><h2 id="ds-live-title">Elections right now</h2></div><b><?= count($elections) ?></b></div>
            <div class="ds-election-list" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $election): ?>
                        <article class="ds-election">
                            <div><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3></div>
                            <div class="ds-close"><span>Closes</span><strong><?= h(designVariantCloseLabel($election)) ?></strong></div>
                            <span class="ds-status">Ongoing</span>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>No open election</h3><p>The register will update automatically when voting begins.</p></div>
                <?php endif; ?>
            </div>
            <div class="ds-section-head ds-guide-head"><span>02</span><div><p>Quick guide</p><h2>How voting works</h2></div><?= designVariantGuideLink() ?></div>
            <ol class="ds-steps">
                <?php foreach ($steps as $index => $step): ?>
                    <li><span><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></span><div><strong><?= h($step[0]) ?></strong><p><?= h($step[1]) ?></p></div></li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>
</main>
