<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

namespace homm\hommpagecache\legacy;

use Craft;
use craft\db\Query;
use craft\db\Table as CraftTable;
use craft\services\ProjectConfig;
use Throwable;

/**
 * Renames an installed "suhype/craft-pagecache" (handle `pagecache`) to this plugin (handle `hommpagecache`)
 * before Craft loads the plugins, so an update needs no manual steps:
 *
 * - the row in the `plugins` table
 * - the migration history (track `plugin:pagecache`), so no migration runs again
 * - `plugins.pagecache` in the project config
 * - the utility permission `utility:pagecache`
 * - the database tables
 *
 * The cached pages and the settings are kept. Remove with the next major release.
 */
class LegacyRenamer
{
    public const OLD_HANDLE = 'pagecache';
    public const NEW_HANDLE = 'hommpagecache';

    private const MUTEX = 'hommpagecache-rename';

    /**
     * Old table => new table
     */
    private const TABLES = [
        '{{%pagecache_pagecacherecords}}' => '{{%hommpagecache_caches}}',
        '{{%pagecache_pagecachequeuerecord}}' => '{{%hommpagecache_queue}}',
        '{{%pagecache_elements}}' => '{{%hommpagecache_elements}}',
        '{{%pagecache_queries}}' => '{{%hommpagecache_queries}}',
        '{{%pagecache_cachequeries}}' => '{{%hommpagecache_cachequeries}}',
    ];

    /**
     * Event handler for `Plugins::EVENT_BEFORE_LOAD_PLUGINS`
     */
    public static function handle(): void
    {
        try {
            if (!Craft::$app->getIsInstalled() || !self::isPending()) {
                return;
            }

            $mutex = Craft::$app->getMutex();
            if (!$mutex->acquire(self::MUTEX, 10)) {
                return;
            }

            try {
                // Another process may have renamed it while we waited for the lock
                if (self::isPending()) {
                    self::rename();
                }
            } finally {
                $mutex->release(self::MUTEX);
            }
        } catch (Throwable $e) {
            // Never break the request, the plugin keeps working under its old handle as long as the old package is there
            Craft::error('HOMM Page Cache could not rename the former plugin "pagecache": ' . $e->getMessage(), __METHOD__);
        }
    }

    private static function isPending(): bool
    {
        $db = Craft::$app->getDb();

        if (!$db->tableExists(CraftTable::PLUGINS)) {
            return false;
        }

        $handles = (new Query())
            ->select('handle')
            ->from(CraftTable::PLUGINS)
            ->where(['handle' => [self::OLD_HANDLE, self::NEW_HANDLE]])
            ->column($db);

        return in_array(self::OLD_HANDLE, $handles, true) && !in_array(self::NEW_HANDLE, $handles, true);
    }

    private static function rename(): void
    {
        $db = Craft::$app->getDb();

        $transaction = $db->beginTransaction();

        try {
            $db->createCommand()
                ->update(CraftTable::PLUGINS, ['handle' => self::NEW_HANDLE], ['handle' => self::OLD_HANDLE])
                ->execute();

            $db->createCommand()
                ->update(
                    CraftTable::MIGRATIONS,
                    ['track' => 'plugin:' . self::NEW_HANDLE],
                    ['track' => 'plugin:' . self::OLD_HANDLE]
                )
                ->execute();

            foreach (self::TABLES as $old => $new) {
                if ($db->tableExists($old) && !$db->tableExists($new)) {
                    $db->createCommand()->renameTable($old, $new)->execute();
                }
            }

            if ($db->tableExists(CraftTable::USERPERMISSIONS)) {
                $db->createCommand()
                    ->update(
                        CraftTable::USERPERMISSIONS,
                        ['name' => 'utility:' . self::NEW_HANDLE],
                        ['name' => 'utility:' . self::OLD_HANDLE]
                    )
                    ->execute();
            }

            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }

        $db->getSchema()->refresh();

        self::renameProjectConfig();

        Craft::info('HOMM Page Cache renamed the former plugin "pagecache" to "hommpagecache".', __METHOD__);
    }

    private static function renameProjectConfig(): void
    {
        $projectConfig = Craft::$app->getProjectConfig();

        // Allowed even if the project config is read only (allowAdminChanges = false), like Craft does when it installs a plugin
        $readOnly = $projectConfig->readOnly;
        $projectConfig->readOnly = false;

        try {
            $oldPath = ProjectConfig::PATH_PLUGINS . '.' . self::OLD_HANDLE;
            $newPath = ProjectConfig::PATH_PLUGINS . '.' . self::NEW_HANDLE;
            $config = $projectConfig->get($oldPath);

            if ($config !== null && $projectConfig->get($newPath) === null) {
                // The project config file in Git usually has the new entry already (renamed by the update). Use it,
                // the stored entry of the old plugin may have an older schemaVersion (pending migrations), which
                // would be written back to the file and make `craft up` refuse the project config.
                // Without a new timestamp: the file has the same one.
                $fromFile = $projectConfig->get($newPath, true);
                $projectConfig->set($newPath, is_array($fromFile) ? $fromFile : $config, 'Rename the “pagecache” plugin to “hommpagecache”', false);
            }

            if ($config !== null) {
                $projectConfig->set($oldPath, null, 'Remove the former “pagecache” plugin', false);
            }

            // Permission of user groups
            foreach ($projectConfig->get(ProjectConfig::PATH_USER_GROUPS) ?? [] as $uid => $group) {
                $permissions = $group['permissions'] ?? [];
                $index = array_search('utility:' . self::OLD_HANDLE, $permissions, true);

                if ($index !== false) {
                    $permissions[$index] = 'utility:' . self::NEW_HANDLE;
                    $projectConfig->set(ProjectConfig::PATH_USER_GROUPS . '.' . $uid . '.permissions', array_values($permissions), 'Rename the “pagecache” utility permission', false);
                }
            }
        } finally {
            $projectConfig->readOnly = $readOnly;
        }
    }
}
