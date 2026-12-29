<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * Simple HTML Page Cache Plugin
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

namespace homm\hommpagecache\elements\actions;

use Craft;
use craft\web\View;
use craft\base\ElementAction;
use homm\hommpagecache\HOMMPageCache;
use craft\elements\db\ElementQueryInterface;

/**
 * DeleteRedirects represents a Delete Redirect element action.
 *
 */
class PageCacheAction extends ElementAction
{
    /**
     * @deprecated since 2.0.0 - use PageCacheAction::ACTION_REFRESH
     */
    private const ACTION_RECREATE = 'refresh';
 
    private const ACTION_REFRESH = 'refresh';
    private const ACTION_DELETE = 'delete';

    /**
     * @var null|string Change/Delete the page cache
     */
    public $cache = null;

    // Public Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function getTriggerHtml(): ?string
    {
        \Craft::$app->view->setTemplateMode(View::TEMPLATE_MODE_CP);

        // Only enable for elements with url's
        Craft::$app->getView()->registerJsWithVars(fn($type) => <<<JS
(() => {
    new Craft.ElementActionTrigger({
        type: $type,
        validateSelection: \$selectedItems => {
            for (let i = 0; i < \$selectedItems.length; i++) {
                if (!Garnish.hasAttr(\$selectedItems.eq(i).find('.element'), 'data-url')) {
                    return false;
                }
            }
            return true;
        },
    });
})();
JS, [static::class]);

        return \Craft::$app->view->renderTemplate('hommpagecache/_actions/pagecache', [
            'enabled' => HOMMPageCache::$plugin->settings->enabled,
        ]);
    }

    /**
     * Performs the action on any elements that match the given criteria.
     *
     * @param ElementQueryInterface $query The element query defining which elements the action should affect.
     *
     * @return bool Whether the action was performed successfully.
     */
    public function performAction(ElementQueryInterface $query): bool
    {
        $entries = [];
        foreach ($query->all() as $element) {
            if (!$element->uri) {
                continue;
            }

            $entries[$element->id] = $element;
        }

        if ($this->cache == self::ACTION_DELETE) {
            HOMMPageCache::$plugin->deleteCacheService->deleteForElementWithQuery($entries);
        } else {
            if (!HOMMPageCache::$plugin->settings->enabled) {
                return true;
            }

            HOMMPageCache::$plugin->refreshCacheService->refreshForElements($entries);
        }

        $this->setMessage(\Craft::t('hommpagecache', 'Process page cache'));
        return true;
    }
}
