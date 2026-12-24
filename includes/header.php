<?php
/**
 * Shared page header. Every page includes this file, then its own content, then footer.php.
 *
 * Set these variables BEFORE including it:
 *   $pageTitle   (string)  Browser tab title.
 *   $layout      (string)  'app'    signed-in pages: sidebar + top bar
 *                          'public' visitor pages: top navigation bar
 *                          'plain'  sign-in, certificate and pop-up pages (no menu)
 *   $bodyClass   (string)  Optional CSS class for <body>.
 *   $topbarLabel (string)  'app' layout: small text in the top bar.
 *   $topbarTitle (string)  'app' layout: main text in the top bar.
 *   $topbarLink  (array)   Optional button in the top bar: [href, icon, text].
 *   $activeMenu  (string)  Optional menu item to highlight (default: the current page).
 */

$layout    = $layout ?? 'plain';
$bodyClass = $bodyClass ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <base href="<?= e(APP_URL) ?>/">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> – EvenzA</title>
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
</head>
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>

<?php if ($layout === 'app'): ?>
    <?php
    $currentUser = $_SESSION['user'];
    // The path of the current page, e.g. "admin/events.php".
    $currentPage = $activeMenu ?? ltrim(substr((string) $_SERVER['SCRIPT_NAME'], strlen(APP_URL)), '/');
    ?>
    <aside class="sidebar">
        <a href="<?= e(home_for_role($currentUser['role'])) ?>" class="brand">
            <img src="assets/images/logo-full-white.png" class="brand-logo" alt="EvenzA">
        </a>

        <div class="side-label">WORKSPACE</div>
        <?php foreach (role_menu($currentUser['role'], $currentPage) as $item): ?>
            <a href="<?= e($item[2]) ?>" class="side-link <?= !empty($item[3]) ? 'active' : '' ?>">
                <i class="bi <?= e($item[1]) ?>"></i><?= e($item[0]) ?>
            </a>
        <?php endforeach; ?>

        <div class="side-label">MORE</div>
        <a href="events.php" class="side-link"><i class="bi bi-globe2"></i>Public events page</a>

        <div class="side-user">
            <?= avatar_html($currentUser) ?>
            <div><?= e($currentUser['name']) ?><small><?= e($currentUser['role']) ?></small></div>
            <form method="post" action="auth/logout.php" class="ms-auto m-0">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm p-0 border-0 text-secondary" title="Sign out" aria-label="Sign out">
                    <i class="bi bi-box-arrow-right fs-5"></i>
                </button>
            </form>
        </div>
    </aside>

    <div class="app-main">
        <header class="topbar">
            <div>
                <div class="sub"><?= e($topbarLabel) ?></div>
                <div class="fw-semibold"><?= e($topbarTitle) ?></div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($topbarLink)): ?>
                    <a class="btn-mini" href="<?= e($topbarLink[0]) ?>"><i class="bi <?= e($topbarLink[1]) ?> me-1"></i><?= e($topbarLink[2]) ?></a>
                <?php endif; ?>
                <?= avatar_html($currentUser) ?>
                <div class="d-none d-md-block small lh-sm">
                    <b><?= e($currentUser['name']) ?></b><br>
                    <span class="sub"><?= e($currentUser['role']) ?></span>
                </div>
            </div>
        </header>

        <main class="content">
            <?= flash_render() ?>

<?php elseif ($layout === 'public'): ?>
    <nav class="nav-top">
        <div class="wrap">
            <a href="events.php" class="brand">
                <img src="assets/images/logo-full.png" class="brand-logo" alt="EvenzA">
            </a>
            <div class="d-flex gap-2">
                <?php if (is_logged_in()): ?>
                    <a href="<?= e(home_for_role($_SESSION['user']['role'])) ?>" class="btn-ghost"><i class="bi bi-grid me-1"></i>My dashboard</a>
                    <form method="post" action="auth/logout.php" class="m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-evenza">Sign Out</button>
                    </form>
                <?php else: ?>
                    <a href="auth/login.php" class="btn-ghost">Sign In</a>
                    <a href="auth/register.php" class="btn btn-evenza">Sign Up</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>
<?php endif; ?>
