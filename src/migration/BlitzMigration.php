<?php
/**
 * HOMM Page Cache plugin for Craft CMS
 *
 * @link      https://github.com/HOMMinteractive
 * @copyright Copyright (c) 2026 HOMM interactive
 */

namespace homm\hommpagecache\migration;

/**
 * Maps the settings of Blitz to the settings of HOMM Page Cache and rewrites the Twig calls of Blitz.
 * Pure functions on arrays and files, used by the console command `hommpagecache/migrate/from-blitz`.
 */
class BlitzMigration
{
    public const ACTION_AUTO = 'auto';
    public const ACTION_MANUAL = 'manual';
    public const ACTION_BLOCKING = 'blocking';

    /**
     * Blitz refreshMode: 0 expire, 1 clear, 2 expire and generate, 3 clear and generate
     */
    private const REFRESH_MODES = [
        0 => 'expireAndGenerate',
        1 => 'clear',
        2 => 'expireAndGenerate',
        3 => 'clearAndGenerate',
    ];

    /**
     * Twig calls that can be translated one to one: [pattern, replacement, description]
     */
    private const REWRITES = [
        [
            '/craft\.blitz\.options\(\s*\{\s*cachingEnabled:\s*false\s*,?\s*\}\s*\)/',
            'craft.hommpagecache.exclude()',
            'cachingEnabled: false -> craft.hommpagecache.exclude()',
        ],
        [
            '/craft\.blitz\.options\(\s*\{\s*tags:\s*(\[[^\]]*\])\s*,?\s*\}\s*\)/',
            'craft.hommpagecache.tags($1)',
            'tags -> craft.hommpagecache.tags()',
        ],
        [
            '/craft\.blitz\.csrfInput\(\s*\)/',
            'csrfInput({ async: true })',
            'craft.blitz.csrfInput() -> csrfInput({ async: true })',
        ],
    ];

    /**
     * @param array<string, mixed> $blitz Settings of the Blitz plugin (plugins.blitz.settings of the project config)
     * @return array{settings: array<string, mixed>, notes: string[], blocking: string[]}
     */
    public static function mapSettings(array $blitz): array
    {
        $settings = [];
        $notes = [];
        $blocking = [];

        // refreshMode
        $mode = (int) ($blitz['refreshMode'] ?? 3);
        $settings['refreshMode'] = self::REFRESH_MODES[$mode] ?? 'clearAndGenerate';
        if ($mode === 0) {
            $notes[] = 'refreshMode 0 (expire): Blitz keeps the old page until the next visit, HOMM Page Cache has no exact match. "expireAndGenerate" keeps the old page until the queue job generated the new one.';
        }

        // Query strings
        $queryStrings = (int) ($blitz['queryStringCaching'] ?? 0);
        $settings['cacheQueryStrings'] = $queryStrings === 1;
        if ($queryStrings === 1) {
            $notes[] = 'queryStringCaching 1: every query string creates its own cache file. The Apache rules serve them (the "@" variant), but the number of files is not limited, consider "excludedUrls".';
        } elseif ($queryStrings === 2) {
            $notes[] = 'queryStringCaching 2 (query strings cache the same page) has no match: pages with a query string are not cached.';
        }
        if (self::enabledRows($blitz['excludedQueryStringParams'] ?? [], 'queryStringParam') !== []) {
            $notes[] = 'excludedQueryStringParams (e.g. gclid, fbclid) are not supported: visits with such a parameter get the live page, not the cached one.';
        }

        // URL patterns
        $excluded = [];
        foreach (self::enabledRows($blitz['excludedUriPatterns'] ?? [], 'uriPattern', true) as $row) {
            $excluded[] = ['siteId' => $row['siteId'], 'path' => $row['value']];
        }
        if ($excluded !== []) {
            $settings['excludedUrls'] = $excluded;
        }
        $included = array_filter(
            self::enabledRows($blitz['includedUriPatterns'] ?? [], 'uriPattern'),
            fn(string $pattern) => !in_array(trim($pattern), ['', '.*', '*'], true)
        );
        if ($included !== []) {
            $notes[] = 'includedUriPatterns limits Blitz to these URIs (' . implode(', ', $included) . '). HOMM Page Cache caches all pages except the excluded ones, "includedUrls" only overrides exclusions. Add the opposite as "excludedUrls" if needed.';
        }

        // Generator
        $generator = self::assoc($blitz['cacheGeneratorSettings'] ?? []);
        if (isset($generator['concurrency']) && (int) $generator['concurrency'] > 0) {
            $settings['generateConcurrency'] = (int) $generator['concurrency'];
        }
        if (!empty($generator['useBasicAuth'])) {
            $settings['generateUsername'] = (string) ($generator['username'] ?? '');
            $password = (string) ($generator['password'] ?? '');
            if ($password !== '' && !str_starts_with($password, '$')) {
                $notes[] = 'The basic auth password of Blitz is stored as plain text. Put it into an environment variable and set "generatePassword" to e.g. \'$BASIC_AUTH_PASSWORD\'.';
                $password = '';
            }
            $settings['generatePassword'] = $password;
        }

        // Things HOMM Page Cache does not do
        if (!empty($blitz['esiEnabled']) || !empty($blitz['ssiEnabled'])) {
            $blocking[] = 'ESI/SSI includes are enabled: HOMM Page Cache has no dynamic includes (planned for a later release).';
        }
        if (!empty($blitz['cacheNonHtmlResponses'])) {
            $blocking[] = 'cacheNonHtmlResponses is enabled: HOMM Page Cache only caches HTML pages.';
        }
        $purger = (string) ($blitz['cachePurgerType'] ?? '');
        if ($purger !== '' && !str_ends_with($purger, 'DummyPurger')) {
            $notes[] = "Cache purger {$purger}: HOMM Page Cache does not purge a CDN, do it with your CDN settings.";
        }

        return ['settings' => $settings, 'notes' => $notes, 'blocking' => $blocking];
    }

    /**
     * Renders config/hommpagecache.php for the mapped settings
     *
     * @param array<string, mixed> $settings
     */
    public static function renderConfig(array $settings): string
    {
        $lines = [
            '<?php',
            '',
            'use craft\helpers\App;',
            '',
            'return [',
            '    // Controlled by PAGECACHE_ENABLED in .env (false locally, true on staging and production)',
            '    \'enabled\' => App::parseBooleanEnv(\'$PAGECACHE_ENABLED\') ?? false,',
            '    // Show the "Refresh cache" item in the main navigation of the control panel',
            '    \'showRefreshInCpNav\' => true,',
        ];

        foreach ($settings as $key => $value) {
            $lines[] = "    '{$key}' => " . self::export($value, 1) . ',';
        }

        $lines[] = '    // The rewrite rules serve gzip files, brotli files would not be used';
        $lines[] = "    'gzip' => true,";
        $lines[] = "    'brotli' => false,";
        $lines[] = '];';

        return implode("\n", $lines) . "\n";
    }

    /**
     * Finds the calls of Blitz in the templates and optionally rewrites those that can be translated
     *
     * @param string[] $dirs
     * @return array<int, array{file: string, line: int, code: string, action: string, note: string}>
     */
    public static function scanTemplates(array $dirs, bool $apply, string $root): array
    {
        $findings = [];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = $file->getPathname();
                if (!preg_match('/\.(twig|html)$/i', $path) || str_contains($path, '/node_modules/') || str_contains($path, '/lib/')) {
                    continue;
                }

                $content = file_get_contents($path);
                if ($content === false || !str_contains($content, 'blitz')) {
                    continue;
                }

                $relative = ltrim(str_replace($root, '', $path), '/');
                $changed = $content;

                foreach (self::REWRITES as [$pattern, $replacement, $description]) {
                    if (preg_match_all($pattern, $changed, $matches, PREG_OFFSET_CAPTURE)) {
                        foreach ($matches[0] as [$text, $offset]) {
                            $findings[] = [
                                'file' => $relative,
                                'line' => substr_count($changed, "\n", 0, $offset) + 1,
                                'code' => self::oneLine($text),
                                'action' => self::ACTION_AUTO,
                                'note' => $description,
                            ];
                        }
                        $changed = preg_replace($pattern, $replacement, $changed);
                    }
                }

                // Everything left over
                if (preg_match_all('/craft\.blitz\.\w+(?:\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))?/', $changed, $matches, PREG_OFFSET_CAPTURE)) {
                    foreach ($matches[0] as [$text, $offset]) {
                        $inComment = self::insideTwigComment($changed, $offset);
                        $dynamic = (bool) preg_match('/^craft\.blitz\.(includeDynamic|includeCached|getDynamic|getCached)/', $text);
                        $findings[] = [
                            'file' => $relative,
                            'line' => substr_count($changed, "\n", 0, $offset) + 1,
                            'code' => self::oneLine($text),
                            'action' => $dynamic && !$inComment ? self::ACTION_BLOCKING : self::ACTION_MANUAL,
                            'note' => $inComment
                                ? 'inside a Twig comment, remove it by hand'
                                : ($dynamic
                                    ? 'dynamic/cached include: no equivalent yet'
                                    : 'no automatic translation (e.g. expiryDate/cacheDuration): handle by hand'),
                        ];
                    }
                }

                if ($apply && $changed !== $content) {
                    file_put_contents($path, $changed);
                }
            }
        }

        return $findings;
    }

    // Helpers
    // =========================================================================

    private static function insideTwigComment(string $content, int $offset): bool
    {
        $start = strrpos(substr($content, 0, $offset), '{#');
        if ($start === false) {
            return false;
        }

        $end = strpos($content, '#}', $start);

        return $end === false || $end >= $offset;
    }

    private static function oneLine(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $text));

        return mb_strlen($text) > 110 ? mb_substr($text, 0, 107) . '...' : $text;
    }

    /**
     * Blitz stores lists of associative arrays; project config exports them as
     * `__assoc__` pairs in YAML, but Craft returns them already as arrays
     *
     * @return array<string, mixed>
     */
    private static function assoc(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        if (isset($value['__assoc__']) && is_array($value['__assoc__'])) {
            $result = [];
            foreach ($value['__assoc__'] as $pair) {
                if (is_array($pair) && count($pair) === 2) {
                    $result[(string) $pair[0]] = $pair[1];
                }
            }

            return $result;
        }

        return $value;
    }

    /**
     * Enabled rows of a Blitz pattern list
     *
     * @return array<int, string>|array<int, array{siteId: int|null, value: string}>
     */
    private static function enabledRows(mixed $rows, string $key, bool $withSite = false): array
    {
        $result = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $row = self::assoc($row);
            if (empty($row['enabled']) || (string) ($row[$key] ?? '') === '') {
                continue;
            }

            if ($withSite) {
                $site = $row['siteId'] ?? '';
                $result[] = ['siteId' => $site === '' || $site === null ? null : (int) $site, 'value' => (string) $row[$key]];
            } else {
                $result[] = (string) $row[$key];
            }
        }

        return $result;
    }

    private static function export(mixed $value, int $depth): string
    {
        if (is_array($value)) {
            if ($value === []) {
                return '[]';
            }

            $indent = str_repeat('    ', $depth + 1);
            $isList = array_is_list($value);
            $parts = [];
            foreach ($value as $k => $v) {
                $parts[] = $indent . ($isList ? '' : "'{$k}' => ") . self::export($v, $depth + 1) . ',';
            }

            return "[\n" . implode("\n", $parts) . "\n" . str_repeat('    ', $depth) . ']';
        }

        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string) $value) . "'";
    }
}
