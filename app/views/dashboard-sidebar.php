<?php

declare(strict_types=1);

$dashboardNav = $dashboardNav ?? [];
$dashboardTitle = $dashboardTitle ?? 'Workspace';
$dashboardSubtitle = $dashboardSubtitle ?? '';
$dashboardUser = $dashboardUser ?? [
    'name' => current_user_name(),
    'role' => current_user_role(),
];
?>
<aside class="col-lg-3 col-xl-2 bb-dashboard-sidebar">
    <div class="card bb-card border-0 mb-3">
        <div class="card-body text-center">
            <div class="bb-avatar bb-avatar-lg mx-auto mb-2"><?= e(initials((string) $dashboardUser['name'])) ?></div>
            <h2 class="h6 mb-1"><?= e($dashboardUser['name']) ?></h2>
            <p class="text-secondary small mb-2"><?= e($dashboardUser['role']) ?></p>
            <?php if (!empty($dashboardUser['verification'])): ?>
                <?= verification_badge((string) $dashboardUser['verification']) ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="card bb-card border-0">
        <div class="card-header bg-transparent border-0 pt-3 pb-1">
            <span class="bb-eyebrow text-danger"><?= e($dashboardTitle) ?></span>
            <?php if ($dashboardSubtitle !== ''): ?>
                <p class="small text-secondary mb-0"><?= e($dashboardSubtitle) ?></p>
            <?php endif; ?>
        </div>
        <div class="list-group list-group-flush bb-dashboard-nav">
            <?php foreach ($dashboardNav as $item): ?>
                <?php if (($item['divider'] ?? false) === true): ?>
                    <div class="dropdown-divider"></div>
                    <?php continue; ?>
                <?php endif; ?>
                <a
                    class="list-group-item list-group-item-action <?= !empty($item['active']) ? 'active' : '' ?>"
                    href="<?= e($item['href']) ?>"
                >
                    <i class="bi bi-<?= e($item['icon'] ?? 'circle') ?> me-2"></i><?= e($item['label']) ?>
                    <?php if (!empty($item['badge'])): ?>
                        <span class="badge rounded-pill text-bg-danger ms-auto"><?= e((string) $item['badge']) ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</aside>
