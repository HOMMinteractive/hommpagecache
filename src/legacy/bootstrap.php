<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * Loaded by Composer on every request (autoload.files). Registers the one-time rename of the former
 * plugin "suhype/craft-pagecache" (handle "pagecache") before Craft loads the plugins.
 * Remove with the next major release.
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

use craft\services\Plugins;
use homm\hommpagecache\legacy\LegacyRenamer;
use yii\base\Event;

if (class_exists(Plugins::class)) {
    Event::on(Plugins::class, Plugins::EVENT_BEFORE_LOAD_PLUGINS, [LegacyRenamer::class, 'handle']);
}
