<main class="dv-shell fm-shell" id="main-content">
    <header class="fm-top">
        <?= designVariantBrand('accvote / open forum') ?>
        <a class="dv-concept-link" href="<?= appUrl('public/designs/index.php') ?>">Design lab / 02</a>
    </header>
    <div class="fm-main">
        <section class="fm-hero" aria-labelledby="fm-title">
            <p class="fm-kicker">Your campus is talking.</p>
            <h1 id="fm-title">Say it.<br>Vote it.</h1>
            <p class="fm-lede">SSG and DSG elections are how ACC students choose their next leaders. Make your voice count.</p>
            <?= designVariantActions() ?>
            <div class="fm-stamp" aria-hidden="true">ONE<br>BALLOT<br><span>YOUR CALL</span></div>
        </section>
        <section class="fm-board dv-scroll" aria-labelledby="fm-board-title">
            <div class="fm-board-head">
                <span class="fm-live-label">Open now</span>
                <h2 id="fm-board-title">The live agenda</h2>
                <p><?= count($elections) ?> ongoing election<?= count($elections) === 1 ? '' : 's' ?></p>
            </div>
            <div class="fm-elections" aria-live="polite">
                <?php if ($visibleElections): ?>
                    <?php foreach ($visibleElections as $index => $election): ?>
                        <article class="fm-election">
                            <span class="fm-index"><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></span>
                            <div><p><?= h(designVariantElectionType($election)) ?></p><h3><?= h($election['name']) ?></h3><small>Closes <?= h(designVariantCloseLabel($election)) ?></small></div>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="dv-empty"><h3>The agenda is clear for now</h3><p>No election is live. Check published results or return when the next vote opens.</p></div>
                <?php endif; ?>
            </div>
            <div class="fm-how">
                <h2>Three moves. One ballot.</h2>
                <ol>
                    <?php foreach ($steps as $step): ?>
                        <li><strong><?= h($step[0]) ?></strong><span><?= h($step[1]) ?></span></li>
                    <?php endforeach; ?>
                </ol>
                <?= designVariantGuideLink() ?>
            </div>
        </section>
    </div>
</main>
