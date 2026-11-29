<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/design-variants/catalog.php';

$variants = designVariantCatalog();
$assetPrefix = rtrim(appUrl(''), '/') . '/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>accvote | Design lab</title>
<meta name="description" content="Ten clickable landing-page concepts for Aklan Catholic College student elections.">
<link rel="icon" href="<?= appUrl('assets/logo.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= assetV('assets/design-variants/gallery.css', $assetPrefix) ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to design concepts</a>
<header class="gallery-header">
    <a class="gallery-brand" href="<?= appUrl('public/landingpage.php') ?>">
        <span class="gallery-brand-logo"><img src="<?= appUrl('assets/logo.png') ?>" alt="Aklan Catholic College logo" width="46" height="46"></span>
        <span><strong>accvote</strong><small>Aklan Catholic College</small></span>
    </a>
    <a class="back-link" href="<?= appUrl('public/landingpage.php') ?>">Back to working site</a>
</header>
<main id="main-content" class="gallery-shell">
    <section class="gallery-intro" aria-labelledby="gallery-title">
        <p class="gallery-kicker">Design lab / 10 concepts</p>
        <h1 id="gallery-title">Choose a direction.</h1>
        <p>Each concept is a real, responsive page with live election data and working Login, Register, and Live Results links. The current voting application stays untouched.</p>
    </section>
    <section class="variant-grid" aria-label="Landing page design concepts">
        <?php foreach ($variants as $slug => $variant): ?>
            <article class="variant-card">
                <div class="variant-card-top">
                    <span class="variant-number"><?= h($variant['number']) ?></span>
                    <div class="palette" aria-label="Concept color palette">
                        <?php foreach ($variant['colors'] as $color): ?>
                            <span style="background:<?= h($color) ?>"></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <h2><?= h($variant['name']) ?></h2>
                <p><?= h($variant['summary']) ?></p>
                <ul class="variant-tags">
                    <?php foreach ($variant['tags'] as $tag): ?>
                        <li><?= h($tag) ?></li>
                    <?php endforeach; ?>
                </ul>
                <a class="open-design" href="<?= appUrl('public/designs/view.php?design=' . urlencode($slug)) ?>">Open design <span aria-hidden="true">↗</span></a>
            </article>
        <?php endforeach; ?>
    </section>
</main>
<footer class="gallery-footer">
    <span>Aklan Catholic College student elections</span>
    <span>Concepts only — no election or student data is changed.</span>
</footer>
</body>
</html>
