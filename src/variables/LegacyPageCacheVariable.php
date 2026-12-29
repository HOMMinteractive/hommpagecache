<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

namespace homm\hommpagecache\variables;

use Craft;

/**
 * Twig variable `craft.pagecache` of the former handle, use `craft.hommpagecache` instead.
 * Remove with the next major release.
 */
class LegacyPageCacheVariable extends PageCacheVariable
{
    public function csrfInput()
    {
        $this->deprecate();

        return parent::csrfInput();
    }

    public function exclude(bool $exclude = true)
    {
        $this->deprecate();

        parent::exclude($exclude);
    }

    public function tags(array $tags)
    {
        $this->deprecate();

        parent::tags($tags);
    }

    private function deprecate(): void
    {
        Craft::$app->getDeprecator()->log(
            'hommpagecache.legacyVariable',
            '`craft.pagecache` is deprecated. Use `craft.hommpagecache` instead.'
        );
    }
}
