<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

namespace homm\hommpagecache\console\controllers;

use Craft;
use craft\helpers\FileHelper;
use homm\hommpagecache\migration\BlitzMigration;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * Switch from Blitz to HOMM Page Cache
 */
class MigrateController extends Controller
{
    /**
     * @var bool Write config/hommpagecache.php and rewrite the Twig calls (default: only report)
     */
    public bool $apply = false;

    /**
     * @var bool Overwrite an existing config/hommpagecache.php
     */
    public bool $force = false;

    /**
     * @var string[] Template folders to scan (comma separated, relative to the project root)
     */
    public string $templates = 'templates,modules';

    /**
     * @inheritdoc
     */
    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['apply', 'force', 'templates']);
    }

    /**
     * Reads the settings of Blitz (project config) and the Twig calls, reports what changes and with --apply
     * writes config/hommpagecache.php and rewrites the calls that have an equivalent.
     *
     * The command only prepares the project. Afterwards remove the Blitz package, its project config entry and
     * the Blitz rewrite rules (see HOMM-Tools `bin/blitz-to-pagecache`, which does all of it).
     *
     * @return int
     */
    public function actionFromBlitz(): int
    {
        $root = rtrim(Craft::getAlias('@root'), '/') . '/';
        $blitz = Craft::$app->getProjectConfig()->get('plugins.blitz.settings');

        if (!is_array($blitz)) {
            $this->stderr("No Blitz settings found in the project config (plugins.blitz.settings).\n", Console::FG_YELLOW);
            $blitz = [];
        }

        $mapped = BlitzMigration::mapSettings($blitz);

        $this->stdout("Settings\n", Console::BOLD);
        $configFile = Craft::$app->getPath()->getConfigPath() . '/hommpagecache.php';
        $config = BlitzMigration::renderConfig($mapped['settings']);

        foreach ($mapped['settings'] as $key => $value) {
            $this->stdout("  {$key} = " . json_encode($value, JSON_UNESCAPED_SLASHES) . "\n");
        }

        if ($mapped['settings'] === []) {
            $this->stdout("  (nothing to map)\n");
        }

        foreach ($mapped['notes'] as $note) {
            $this->stdout('  note: ' . $note . "\n", Console::FG_YELLOW);
        }

        foreach ($mapped['blocking'] as $text) {
            $this->stdout('  BLOCKING: ' . $text . "\n", Console::FG_RED);
        }

        $this->stdout("\nTemplates\n", Console::BOLD);
        $dirs = array_map(fn(string $dir) => $root . trim($dir), array_filter(explode(',', $this->templates)));
        $findings = BlitzMigration::scanTemplates($dirs, $this->apply, $root);

        $counts = [BlitzMigration::ACTION_AUTO => 0, BlitzMigration::ACTION_MANUAL => 0, BlitzMigration::ACTION_BLOCKING => 0];
        foreach ($findings as $finding) {
            $counts[$finding['action']]++;
            $color = match ($finding['action']) {
                BlitzMigration::ACTION_AUTO => Console::FG_GREEN,
                BlitzMigration::ACTION_MANUAL => Console::FG_YELLOW,
                default => Console::FG_RED,
            };
            $label = $finding['action'] === BlitzMigration::ACTION_AUTO && $this->apply ? 'rewritten' : $finding['action'];
            $this->stdout(sprintf("  [%s] %s:%d  %s\n      %s\n", $label, $finding['file'], $finding['line'], $finding['code'], $finding['note']), $color);
        }

        if ($findings === []) {
            $this->stdout("  no Blitz calls found\n");
        }

        $this->stdout(sprintf(
            "\n%d automatic, %d manual, %d blocking.\n",
            $counts[BlitzMigration::ACTION_AUTO],
            $counts[BlitzMigration::ACTION_MANUAL],
            $counts[BlitzMigration::ACTION_BLOCKING]
        ));

        if ($this->apply) {
            if (is_file($configFile) && !$this->force) {
                $this->stdout("config/hommpagecache.php exists, not overwritten (use --force).\n", Console::FG_YELLOW);
            } else {
                FileHelper::writeToFile($configFile, $config);
                $this->stdout("Wrote config/hommpagecache.php\n", Console::FG_GREEN);
            }
        } else {
            $this->stdout("\nconfig/hommpagecache.php would be:\n\n" . $config . "\nDry run, nothing changed. Run again with --apply.\n");
        }

        return ($mapped['blocking'] !== [] || $counts[BlitzMigration::ACTION_BLOCKING] > 0)
            ? ExitCode::UNSPECIFIED_ERROR
            : ExitCode::OK;
    }
}
