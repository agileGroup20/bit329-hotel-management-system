<?php
declare(strict_types=1);

$pages = [
    'overview' => ['Overview', 'A clear view of today at the hotel.', 'overview'],
    'guests' => ['Guest Management', 'Register guests and view their saved information.', 'guests'],
    'rooms' => ['Room Management', 'Add hotel rooms, view the room list, and check room availability.', 'rooms'],
    'reservations' => ['Reservation Management', 'Create, view, update, and cancel room reservations.', 'reservations'],
    'checkin' => ['Check-in and Check-out', 'Check guests in and out, assign rooms, and view stay details.', 'checkin'],
    'payments' => ['Payment Management', 'Generate bills and receipts, record payments, and view payment history.', 'payments'],
];

$requestedPage = filter_input(INPUT_GET, 'page', FILTER_UNSAFE_RAW) ?: 'overview';
$pageKey = is_string($requestedPage) && array_key_exists($requestedPage, $pages) ? $requestedPage : 'overview';
[$pageTitle, $pageDescription, $pageIcon] = $pages[$pageKey];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#202b40">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | Hotel Desk</title>
    <link rel="stylesheet" href="assets/css/app.css?v=<?= (int) filemtime(__DIR__ . '/assets/css/app.css') ?>">
    <script src="assets/js/app.js" defer></script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <a class="brand" href="?page=overview" aria-label="Hotel Desk home">
            <span class="brand-mark" aria-hidden="true">H</span>
            <span class="brand-name">Hotel Desk<span>Management system</span></span>
        </a>

        <p class="nav-heading">Workspace</p>
        <nav class="primary-nav">
            <?php foreach ($pages as $key => [$label, $description, $icon]): ?>
                <a class="nav-link<?= $pageKey === $key ? ' is-active' : '' ?>"
                   href="?page=<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                   <?= $pageKey === $key ? 'aria-current="page"' : '' ?>>
                    <span class="nav-icon" aria-hidden="true"><svg class="icon"><use href="assets/images/icons.svg#icon-<?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>"></use></svg></span>
                    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-note">
            <span class="note-dot" aria-hidden="true"></span>
            <div><strong>Project shell</strong><span>Ready for team stories</span></div>
        </div>
        <div class="sidebar-footer">BIT 329 | Hotel management</div>
    </aside>

    <main class="main-area">
        <header class="topbar">
            <button class="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">
                <span></span><span></span><span></span>
            </button>
            <div class="breadcrumb">Hotel Desk <span aria-hidden="true">/</span> <strong><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div class="topbar-right"><span class="status-indicator"></span><span>Development workspace</span></div>
        </header>

        <div class="page-content">
            <section class="page-heading">
                <div>
                    <p class="eyebrow">Hotel management</p>
                    <h1><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
                    <p class="page-description"><?= htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <div class="date-chip"><svg class="calendar-icon icon" aria-hidden="true"><use href="assets/images/icons.svg#icon-calendar"></use></svg><span id="today-date">Today</span></div>
            </section>

            <?php if ($pageKey === 'overview'): ?>
                <section class="welcome-panel" aria-labelledby="welcome-title">
                    <div class="welcome-copy">
                        <p class="eyebrow">Team workspace</p>
                        <h2 id="welcome-title">A good stay starts<br>with a smooth day.</h2>
                        <p>This shared shell is the starting point for the hotel management system. Build each workflow from its assigned Jira story.</p>
                        <a class="text-link" href="?page=reservations">Explore the workspace <span aria-hidden="true">&gt;</span></a>
                    </div>
                    <div class="welcome-art" aria-hidden="true">
                        <div class="sun"></div><div class="arch"><div class="arch-window"></div></div>
                        <div class="plant plant-one"><i></i><i></i><i></i></div>
                        <div class="plant plant-two"><i></i><i></i></div>
                        <div class="floor-line"></div>
                    </div>
                </section>

                <section class="section-block" aria-labelledby="modules-title">
                    <div class="section-heading"><div><h2 id="modules-title">System areas</h2><p>Starting points for the team's work</p></div></div>
                    <div class="module-grid">
                        <?php foreach (array_slice($pages, 1, null, true) as $key => [$label, $description, $icon]): ?>
                            <a class="module-card" href="?page=<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>">
                                <span class="module-symbol" aria-hidden="true"><svg class="icon"><use href="assets/images/icons.svg#icon-<?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>"></use></svg></span>
                                <span class="module-card-copy"><strong><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></strong><span><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></span></span>
                                <span class="card-arrow" aria-hidden="true">&gt;</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section class="setup-strip"><span class="setup-check" aria-hidden="true">OK</span><p><strong>Shared foundation is ready.</strong> Pick up your Jira story and build on this structure in your own branch.</p></section>
            <?php elseif ($pageKey === 'guests'): ?>
                <?php require __DIR__ . '/pages/guests/index.php'; ?>
            <?php else: ?>
                <section class="placeholder-panel">
                    <span class="placeholder-icon" aria-hidden="true"><?= htmlspecialchars(substr($pageTitle, 0, 1), ENT_QUOTES, 'UTF-8') ?></span>
                    <h2><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> starts with a Jira story</h2>
                    <p>This area is part of the shared navigation. Add its screens and behavior when working on the related story.</p>
                    <a class="back-link" href="?page=overview">Return to overview</a>
                </section>
            <?php endif; ?>
            <footer class="page-footer">Hotel Desk | Team development shell</footer>
        </div>
    </main>
</div>
</body>
</html>
