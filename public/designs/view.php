<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/design-variants/catalog.php';
require_once __DIR__ . '/../../includes/design-variants/helpers.php';

$variants = designVariantCatalog();
$design = trim((string) ($_GET['design'] ?? ''));
$assetPrefix = rtrim(appUrl(''), '/') . '/';

if (!isset($variants[$design])) {
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>accvote | Design not found</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= assetV('assets/design-variants/base.css', $assetPrefix) ?>">
    </head>
    <body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <main class="dv-shell dv-missing" id="main-content">
        <section class="dv-missing-card">
            <?= designVariantBrand('accvote') ?>
            <p class="dv-missing-code">404 / Design lab</p>
            <h1>That concept is not on the board.</h1>
            <p>Return to the gallery and choose one of the ten available directions.</p>
            <a class="dv-primary" href="<?= appUrl('public/designs/index.php') ?>">Back to design lab</a>
        </section>
    </main>
    </body>
    </html>
    <?php
    exit;
}

startSecureSession();
syncElectionStatuses(getDbConnection());

$elections = [];
try {
    $elections = getDbConnection()->query("
        SELECT e.name, e.type, e.department, e.status, e.end_date,
               sy.label AS school_year,
               sy.start_year AS target_school_year_start,
               d.name AS department_name
        FROM elections e
        LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
        LEFT JOIN departments d ON d.code = e.department
        WHERE e.status = 'ongoing'
        ORDER BY e.end_date ASC
    ")->fetchAll();
} catch (Throwable $e) {
    error_log('Design variant election load failed: ' . $e->getMessage());
}

$currentSchoolYearStart = currentSchoolYearStartYear();
$elections = array_values(array_filter($elections, function ($e) use ($currentSchoolYearStart) {
    return (int) ($e['target_school_year_start'] ?? 0) === $currentSchoolYearStart;
}));
$visibleElections = array_slice($elections, 0, 6);
$variant = $variants[$design];
$steps = designVariantSteps();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>accvote | <?= h($variant['name']) ?></title>
<meta name="description" content="<?= h($variant['summary']) ?> Aklan Catholic College student elections.">
<link rel="icon" href="<?= appUrl('assets/logo.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= assetV('assets/design-variants/base.css', $assetPrefix) ?>">
<link rel="stylesheet" href="<?= assetV('assets/design-variants/' . $design . '.css', $assetPrefix) ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<?php require __DIR__ . '/../../includes/design-variants/templates/' . $design . '.php'; ?>
</body>
</html>
