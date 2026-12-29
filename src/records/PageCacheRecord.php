<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * Simple HTML Page Cache Plugin
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

namespace homm\hommpagecache\records;

use craft\db\ActiveRecord;

/**
 * @author    Benjamin Ammann
 * @package   HOMMPageCache
 * @since     0.0.1
 *
 * @property  int $id
 * @property  int $elementId
 * @property  int $siteId
 * @property  string $url
 * @property  array|null $tags
 * @property  \DateTime $dateUpdated
 */
class PageCacheRecord extends ActiveRecord
{
    // Public Static Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return '{{%hommpagecache_caches}}';
    }
}
