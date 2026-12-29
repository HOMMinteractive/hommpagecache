<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

namespace homm\hommpagecache\utilities;

use Craft;
use craft\base\Utility;
use homm\hommpagecache\HOMMPageCache;

/**
 * Page Cache utility: overview, notices and actions for the whole cache
 *
 * @since 2.3.0
 */
class PageCacheUtility extends Utility
{
    public static function displayName(): string
    {
        return Craft::t('hommpagecache', 'Page Cache');
    }

    public static function id(): string
    {
        return 'hommpagecache';
    }

    public static function icon(): ?string
    {
        return Craft::getAlias('@homm/hommpagecache/icon-mask.svg');
    }

    public static function badgeCount(): int
    {
        try {
            return HOMMPageCache::$plugin->diagnosticsService->getWarningCount();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function contentHtml(): string
    {
        return Craft::$app->getView()->renderTemplate('hommpagecache/_utility/index', self::templateVariables());
    }

    /**
     * @return array<string, mixed>
     */
    public static function templateVariables(): array
    {
        $plugin = HOMMPageCache::$plugin;

        // Scan first, so the notice about template optimizations includes the scan result
        $findings = $plugin->templateAuditService->getFindings();

        $warnings = count(array_filter($findings, fn($finding) => $finding['level'] === 'warning'));
        $label = Craft::t('hommpagecache', 'Template optimizations');
        if (!empty($findings)) {
            $label .= ' (' . count($findings) . ')';
        }

        return [
            'pagecacheTabs' => [
                'pagecache-overview' => ['label' => Craft::t('hommpagecache', 'Overview'), 'url' => '#pagecache-overview'],
                'pagecache-templates' => ['label' => $label, 'url' => '#pagecache-templates', 'class' => $warnings ? ['error'] : []],
            ],
            'findings' => $findings,
            'combinedPrompt' => $plugin->templateAuditService->getCombinedPrompt(),
            'settings' => $plugin->settings,
            'notices' => $plugin->diagnosticsService->getNotices(),
            'stats' => $plugin->diagnosticsService->getStats(),
            'sites' => Craft::$app->getSites()->getAllSites(true),
        ];
    }
}
