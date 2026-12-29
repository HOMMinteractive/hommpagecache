<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

namespace homm\hommpagecache\db;

/**
 * Database tables of the plugin
 */
abstract class Table
{
    public const CACHES = '{{%hommpagecache_caches}}';
    public const QUEUE = '{{%hommpagecache_queue}}';

    /**
     * Elements rendered on a cached page
     */
    public const ELEMENTS = '{{%hommpagecache_elements}}';

    /**
     * Element queries executed on cached pages
     */
    public const QUERIES = '{{%hommpagecache_queries}}';

    /**
     * Which cached page executed which element query
     */
    public const CACHE_QUERIES = '{{%hommpagecache_cachequeries}}';
}
