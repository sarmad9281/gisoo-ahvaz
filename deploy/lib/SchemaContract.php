<?php

declare(strict_types=1);

namespace GisooRelease;

/**
 * Release-bound database schema requirements.
 *
 * Health (and the pre-activation preflight) evaluates what the TARGET RELEASE
 * ITSELF declares about the database, using two hash-verified sources that
 * ship inside the release artifact:
 *
 *  1. `database/schema.sql` (required file in every release): its CREATE TABLE
 *     declarations are parsed and every declared table and column must exist
 *     in the live database **and its definition must match** (type with
 *     UNSIGNED, nullability, default) under the compatibility policy below.
 *     This is what makes the check version-aware automatically: a release
 *     whose schema.sql declares `products.inventory_version BIGINT UNSIGNED
 *     NOT NULL DEFAULT 0` (Phase 4B) cannot become active until the database
 *     has that column **with that exact definition**, while an older release
 *     whose schema.sql does not declare it is unaffected by the extra column
 *     and can still be deployed/rolled back.
 *
 *  2. `database/schema-contract.json` (optional, recommended): additional
 *     explicit requirements for what the release's code depends on, e.g.
 *       {"format": 1, "release": "phase4b",
 *        "requires": [{"table": "products", "column": "inventory_version",
 *                      "type": "BIGINT UNSIGNED", "nullable": false,
 *                      "default": "0"}]}
 *     When present, every rule is enforced (existence + type + nullability +
 *     default) in addition to the schema.sql checks. When the file is absent
 *     the release is a no-contract release: the schema.sql checks (existence
 *     AND definition) still apply and the contract status is recorded
 *     `absent`. When the file exists but is unreadable, malformed, has an
 *     unknown format, duplicate/invalid rules, or does not match the digest
 *     recorded in the release manifest, the check FAILS closed (`invalid`).
 *
 * Compatibility policy for schema.sql definitions (application order: the
 * contract/digest checks and schema.sql parsing run first; then every declared
 * table must exist; then every declared column must exist; then type,
 * nullability and default are compared):
 *
 *  - Only tables/columns declared by the release are checked. Extra tables or
 *    columns in the live database never fail: an older release stays healthy
 *    on a database that already has newer additions (rollback safety).
 *  - Type: canonical comparison (case, spacing, integer display width such as
 *    `bigint(20)` vs `bigint`, and the `TINYINT(1)` boolean-like form are
 *    ignored; `BOOLEAN` equals `TINYINT`). UNSIGNED is part of the type and is
 *    compared exactly. Lengths/precisions of VARCHAR/CHAR/DECIMAL must match.
 *  - `ENUM(...)` (MySQL/MariaDB): the value list must match exactly
 *    (normalized for case and whitespace). On the SQLite test fixture ENUM
 *    columns are created as TEXT (fixture approximation), so on the SQLite
 *    driver only, the type of an ENUM column is accepted as TEXT.
 *  - `JSON`: accepted as `json` (MySQL) or `LONGTEXT` (MariaDB implements JSON
 *    as an alias of LONGTEXT with a json_valid CHECK); on the SQLite fixture
 *    accepted as TEXT.
 *  - Nullability: must match what schema.sql declares (NULL vs NOT NULL).
 *  - Default: compared after normalizing quotes and CURRENT_TIMESTAMP forms
 *    (`CURRENT_TIMESTAMP`, `current_timestamp()`, `CURRENT_TIMESTAMP(n)`). A
 *    schema.sql column without DEFAULT expects no database default (NULL).
 *  - AUTO_INCREMENT, ON UPDATE, keys, indexes, collations and comments are
 *    not compared (they do not change the column's storage contract).
 *  - Explicit contract rules (`schema-contract.json`) use their own declared
 *    type/nullable/default and the strict typesMatch/defaultsMatch rules; they
 *    are validated against schema.sql at artifact build time (a rule cannot
 *    contradict schema.sql).
 *
 * Trust model:
 *  - Both files come from the installed release directory, whose every file
 *    hash is verified against `release.json` (Artifact::verifyRelease) and
 *    whose commit tree is proven against the GitHub Git Data API by
 *    Provenance. The manifest also records the contract's SHA-256 and
 *    verifyRelease() rejects a mismatch. Nothing is read from the repository
 *    working tree, the environment or the database.
 *  - The declaration is only as trustworthy as the release provenance proof: a
 *    commit whose schema.sql/contract omits an object its code really reads is
 *    a release defect. The pre-activation health probe still executes the
 *    candidate application against the real database, so an object the render
 *    itself touches fails health anyway.
 *  - Artifact::buildRelease() parses schema.sql and validates the contract
 *    against it at build time, so an unparseable schema.sql or an inconsistent
 *    contract is rejected before it can be installed or staged.
 *
 * The checks are strictly read-only: information_schema.COLUMNS on
 * MySQL/MariaDB or PRAGMA table_info on SQLite. No DDL or migration is ever
 * executed here.
 */
final class SchemaContract
{
    /** Release-relative path of the contract file. */
    public const RELEASE_PATH = 'database/schema-contract.json';

    /** Release-relative path of the canonical schema file. */
    public const SCHEMA_PATH = 'database/schema.sql';

    /** Supported contract format version. */
    public const FORMAT = 1;

    /** Core tables checked for every release, contract or not. */
    public const LEGACY_TABLES = ['settings', 'categories', 'products'];

    /** Base SQL types a declared column may use. */
    private const ALLOWED_BASE_TYPES = [
        'BIGINT', 'INT', 'MEDIUMINT', 'SMALLINT', 'TINYINT',
        'VARCHAR', 'CHAR', 'TEXT', 'MEDIUMTEXT', 'LONGTEXT',
        'DATETIME', 'TIMESTAMP', 'DATE', 'DECIMAL', 'NUMERIC',
        'JSON', 'BOOLEAN',
    ];

    /** Types that accept a length/precision argument in the contract. */
    private const PARAM_TYPES = ['VARCHAR', 'CHAR', 'DECIMAL', 'NUMERIC'];

    /** Types that accept UNSIGNED. */
    private const UNSIGNABLE_TYPES = ['BIGINT', 'INT', 'MEDIUMINT', 'SMALLINT', 'TINYINT', 'DECIMAL', 'NUMERIC'];

    /**
     * Parse the CREATE TABLE declarations of a schema.sql file.
     *
     * Strict on purpose: lines inside a table body that are neither comments,
     * keys/constraints nor parseable column definitions produce a parse error,
     * so a malformed schema.sql cannot silently hide requirements.
     *
     * @return array{ok: bool, error: ?string, tables: array<string, array<string, array{type: string, nullable: bool, default: ?string}>>}
     */
    public static function parseSchemaSql(string $sql): array
    {
        $tables = [];
        $currentTable = null;
        $sawTable = false;
        $lineNo = 0;
        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            $lineNo++;
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
                continue;
            }
            if ($currentTable === null) {
                if (preg_match('/\ACREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?\s*\(/i', $trimmed, $m) === 1) {
                    $currentTable = strtolower($m[1]);
                    if (isset($tables[$currentTable])) {
                        return ['ok' => false, 'error' => 'duplicate table ' . $currentTable . ' (line ' . $lineNo . ')', 'tables' => []];
                    }
                    $tables[$currentTable] = [];
                    $sawTable = true;
                    continue;
                }
                if (preg_match('/\A(SET|USE|DROP|ALTER|CREATE\s+(?:DATABASE|INDEX|VIEW|UNIQUE|FULLTEXT)|INSERT|UPDATE|DELETE|REPLACE|LOCK|UNLOCK|START|BEGIN|COMMIT|DELIMITER)\b/i', $trimmed) === 1) {
                    continue;
                }
                return ['ok' => false, 'error' => 'unrecognised statement at line ' . $lineNo . ': ' . substr($trimmed, 0, 80), 'tables' => []];
            }
            if (str_starts_with($trimmed, ')')) {
                if ($tables[$currentTable] === []) {
                    return ['ok' => false, 'error' => 'table ' . $currentTable . ' has no column definitions', 'tables' => []];
                }
                $currentTable = null;
                continue;
            }
            if (preg_match('/\A(?:PRIMARY\b|UNIQUE\b|KEY\b|FULLTEXT\b|CONSTRAINT\b|INDEX\b|FOREIGN\b|CHECK\b|SPATIAL\b)/i', $trimmed) === 1) {
                continue;
            }
            if (preg_match('/\A`([A-Za-z0-9_]+)`\s+(.+?)\s*,?\s*\z/', $trimmed, $m) !== 1) {
                return ['ok' => false, 'error' => 'unparseable column definition in ' . $currentTable . ' at line ' . $lineNo . ': ' . substr($trimmed, 0, 80), 'tables' => []];
            }
            $name = strtolower($m[1]);
            $rest = $m[2];
            if (isset($tables[$currentTable][$name])) {
                return ['ok' => false, 'error' => 'duplicate column ' . $currentTable . '.' . $name . ' at line ' . $lineNo, 'tables' => []];
            }
            $type = $rest;
            if (preg_match('/\A(.+?)(?=\s+(?:NOT\s+NULL|NULL|DEFAULT|AUTO_INCREMENT|ON\s+UPDATE|COMMENT|UNIQUE|PRIMARY|CHARACTER\s+SET|COLLATE)\b|\z)/is', $rest, $tm) === 1) {
                $type = trim($tm[1]);
            }
            $nullable = true;
            if (preg_match('/\bNOT\s+NULL\b/i', $rest) === 1) {
                $nullable = false;
            } elseif (preg_match('/\bNULL\b/i', $rest) === 1) {
                $nullable = true;
            }
            $default = null;
            if (preg_match('/\bDEFAULT\s+(\'(?:[^\']|\'\')*\'|CURRENT_TIMESTAMP(?:\(\d*\))?|NULL|-?\d+(?:\.\d+)?|[A-Za-z_][A-Za-z0-9_]*)/i', $rest, $dm) === 1) {
                $default = $dm[1];
            }
            $tables[$currentTable][$name] = [
                'type' => $type,
                'nullable' => $nullable,
                'default' => $default,
            ];
        }
        if ($currentTable !== null) {
            return ['ok' => false, 'error' => 'unterminated CREATE TABLE block for ' . $currentTable, 'tables' => []];
        }
        if (!$sawTable) {
            return ['ok' => false, 'error' => 'no CREATE TABLE statement found', 'tables' => []];
        }
        return ['ok' => true, 'error' => null, 'tables' => $tables];
    }

    /**
     * Load and validate the contract of an installed release.
     *
     * @return array{status: string, error: ?string, contract: ?array<string, mixed>}
     *         status: "present" | "absent" | "invalid"
     */
    public static function loadFromRelease(string $releaseRoot): array
    {
        $root = rtrim($releaseRoot, '/');
        $path = $root . '/' . self::RELEASE_PATH;
        $manifestPath = $root . '/release.json';
        $manifestHasKey = false;
        $manifestRecorded = null;
        if (is_file($manifestPath)) {
            $rawManifest = @file_get_contents($manifestPath);
            $decodedManifest = is_string($rawManifest) ? json_decode($rawManifest, true) : null;
            if (!is_array($decodedManifest)) {
                return ['status' => 'invalid', 'error' => 'schema_contract_manifest_unreadable', 'contract' => null];
            }
            if (array_key_exists('schema_contract', $decodedManifest)) {
                $manifestHasKey = true;
                $manifestRecorded = $decodedManifest['schema_contract'];
                if ($manifestRecorded !== null
                    && (!is_array($manifestRecorded)
                        || ($manifestRecorded['path'] ?? null) !== self::RELEASE_PATH
                        || !Util::isValidSha256((string) ($manifestRecorded['sha256'] ?? '')))) {
                    return ['status' => 'invalid', 'error' => 'schema_contract_manifest_record_invalid', 'contract' => null];
                }
            }
        }

        if (!is_file($path)) {
            if ($manifestHasKey && $manifestRecorded !== null) {
                return ['status' => 'invalid', 'error' => 'schema_contract_missing_from_release', 'contract' => null];
            }
            return ['status' => 'absent', 'error' => null, 'contract' => null];
        }

        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return ['status' => 'invalid', 'error' => 'schema_contract_unreadable', 'contract' => null];
        }
        $sha256 = hash('sha256', $raw);
        if ($manifestHasKey && is_array($manifestRecorded)) {
            if (!hash_equals(strtolower((string) $manifestRecorded['sha256']), $sha256)) {
                return ['status' => 'invalid', 'error' => 'schema_contract_manifest_mismatch', 'contract' => null];
            }
        } elseif ($manifestHasKey && $manifestRecorded === null) {
            return ['status' => 'invalid', 'error' => 'schema_contract_not_in_manifest', 'contract' => null];
        }

        try {
            $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return ['status' => 'invalid', 'error' => 'schema_contract_not_json', 'contract' => null];
        }
        if (!is_array($data) || array_is_list($data)) {
            return ['status' => 'invalid', 'error' => 'schema_contract_not_object', 'contract' => null];
        }
        foreach (array_keys($data) as $key) {
            if (!in_array((string) $key, ['format', 'release', 'requires'], true)) {
                return ['status' => 'invalid', 'error' => 'schema_contract_unknown_field', 'contract' => null];
            }
        }
        if (($data['format'] ?? null) !== self::FORMAT) {
            return ['status' => 'invalid', 'error' => 'schema_contract_bad_format', 'contract' => null];
        }
        if (array_key_exists('release', $data)
            && (!is_string($data['release']) || preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $data['release']) !== 1)) {
            return ['status' => 'invalid', 'error' => 'schema_contract_bad_release_label', 'contract' => null];
        }
        $required = $data['requires'] ?? null;
        if (!is_array($required) || $required === [] || !array_is_list($required) || count($required) > 200) {
            return ['status' => 'invalid', 'error' => 'schema_contract_bad_requires', 'contract' => null];
        }
        $normalized = [];
        $seen = [];
        foreach ($required as $index => $rule) {
            $checked = self::validateRule($rule);
            if ($checked === null) {
                return ['status' => 'invalid', 'error' => 'schema_contract_bad_rule_' . $index, 'contract' => null];
            }
            $key = $checked['table'] . '.' . ($checked['column'] ?? '*');
            if (isset($seen[$key])) {
                return ['status' => 'invalid', 'error' => 'schema_contract_duplicate_rule', 'contract' => null];
            }
            $seen[$key] = true;
            $normalized[] = $checked;
        }
        return [
            'status' => 'present',
            'error' => null,
            'contract' => [
                'format' => self::FORMAT,
                'release' => is_string($data['release'] ?? null) ? $data['release'] : null,
                'requires' => $normalized,
                'sha256' => $sha256,
            ],
        ];
    }

    /**
     * Evaluate the release's complete schema requirements against the live DB.
     *
     * Requirements = every table/column declared in the release's schema.sql
     * (existence + definition under the compatibility policy in the class
     * docblock) + every rule of the optional contract (existence + type +
     * nullability + default). Read-only; never runs DDL.
     *
     * @return array{
     *   ok: bool,
     *   contract_status: string,
     *   contract_sha256: ?string,
     *   schema_sql_status: string,
     *   checked: int,
     *   missing: array<int, string>,
     *   error: ?string,
     *   reason: ?string
     * }
     */
    public static function evaluateRelease(string $releaseRoot, \PDO $pdo): array
    {
        $root = rtrim($releaseRoot, '/');
        $out = [
            'ok' => false,
            'contract_status' => 'absent',
            'contract_sha256' => null,
            'schema_sql_status' => 'invalid',
            'checked' => 0,
            'missing' => [],
            'error' => null,
            'reason' => null,
        ];

        $contract = self::loadFromRelease($root);
        $out['contract_status'] = $contract['status'];
        if ($contract['status'] === 'invalid') {
            $out['error'] = 'contract_' . (string) $contract['error'];
            $out['reason'] = 'schema_contract_invalid';
            return $out;
        }
        if ($contract['status'] === 'present' && is_array($contract['contract'])) {
            $out['contract_sha256'] = $contract['contract']['sha256'] ?? null;
        }

        $schemaFile = $root . '/' . self::SCHEMA_PATH;
        $rawSchema = @file_get_contents($schemaFile);
        if (!is_string($rawSchema) || $rawSchema === '') {
            $out['schema_sql_status'] = 'missing';
            $out['error'] = 'schema_sql_missing';
            $out['reason'] = 'schema_sql_invalid';
            return $out;
        }
        $parsed = self::parseSchemaSql($rawSchema);
        if (!$parsed['ok']) {
            $out['schema_sql_status'] = 'invalid';
            $out['error'] = 'schema_sql_unparseable: ' . (string) $parsed['error'];
            $out['reason'] = 'schema_sql_invalid';
            return $out;
        }
        $out['schema_sql_status'] = 'ok';
        $declared = $parsed['tables'];

        $rules = ($contract['status'] === 'present' && is_array($contract['contract']))
            ? ($contract['contract']['requires'] ?? [])
            : [];

        $tableNames = array_keys($declared);
        foreach ($rules as $rule) {
            if (is_array($rule) && is_string($rule['table'] ?? null) && !in_array($rule['table'], $tableNames, true)) {
                $tableNames[] = $rule['table'];
            }
        }
        try {
            $columns = self::fetchColumns($pdo, $tableNames);
        } catch (\Throwable $e) {
            $out['error'] = Util::sanitizeError($e->getMessage());
            $out['reason'] = 'schema_check_error';
            return $out;
        }
        $driver = strtolower((string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME));

        $unmet = [];
        $checked = 0;

        // 1) schema.sql requirements: every declared table and column exists,
        //    and the column definition matches under the compatibility policy
        //    documented at the top of this class. The definition comes from the
        //    release's own schema.sql, so it applies to releases without an
        //    explicit contract file/rule as well (digest-bound through the
        //    release manifest and verified file hashes).
        foreach ($declared as $table => $cols) {
            $checked++;
            if (!isset($columns[$table])) {
                $unmet[] = $table . ': table missing';
                continue;
            }
            $existing = [];
            foreach ($columns[$table] as $candidate) {
                $existing[strtolower($candidate['name'])] = $candidate;
            }
            foreach ($cols as $col => $def) {
                $checked++;
                if (!isset($existing[strtolower($col)])) {
                    $unmet[] = $table . '.' . $col . ': column missing';
                    continue;
                }
                $meta = $existing[strtolower($col)];
                $label = $table . '.' . $col;
                $checked += 3;
                if (!self::schemaTypesMatch((string) $def['type'], (string) $meta['type'], $driver)) {
                    $unmet[] = $label . ': type ' . $meta['type'] . ' does not match declared ' . $def['type'];
                }
                if ((bool) $def['nullable'] !== (bool) $meta['nullable']) {
                    $unmet[] = $label . ': nullable mismatch (actual '
                        . ((bool) $meta['nullable'] ? 'nullable' : 'not null') . ')';
                }
                if (!self::defaultsMatch($def['default'], $meta['default'])) {
                    $unmet[] = $label . ': default mismatch (actual '
                        . ($meta['default'] === null ? 'NULL' : (string) $meta['default']) . ')';
                }
            }
        }

        // 2) explicit contract rules: existence + type + nullability + default.
        foreach ($rules as $rule) {
            if (!is_array($rule) || !is_string($rule['table'] ?? null)) {
                continue;
            }
            $table = $rule['table'];
            $column = $rule['column'] ?? null;
            $knownTable = isset($columns[$table]);
            if ($column === null) {
                if ($knownTable) {
                    continue;
                }
                if (!in_array($table . ': table missing', $unmet, true)) {
                    $checked++;
                    $unmet[] = $table . ': table missing';
                }
                continue;
            }
            $meta = null;
            if ($knownTable) {
                foreach ($columns[$table] as $candidate) {
                    if (strcasecmp($candidate['name'], $column) === 0) {
                        $meta = $candidate;
                        break;
                    }
                }
            }
            if ($meta === null) {
                $missingMsg = $table . '.' . $column . ': column missing';
                if (!in_array($missingMsg, $unmet, true)
                    && !in_array($table . ': table missing', $unmet, true)) {
                    $checked++;
                    $unmet[] = $missingMsg;
                }
                continue;
            }
            $checked++;
            $label = $table . '.' . $column;
            if (array_key_exists('type', $rule) && !self::typesMatch((string) $rule['type'], (string) $meta['type'])) {
                $unmet[] = $label . ': type ' . $meta['type'] . ' does not match declared ' . $rule['type'];
            }
            if (array_key_exists('nullable', $rule) && (bool) $rule['nullable'] !== (bool) $meta['nullable']) {
                $unmet[] = $label . ': nullable mismatch (actual '
                    . ((bool) $meta['nullable'] ? 'nullable' : 'not null') . ')';
            }
            if (array_key_exists('default', $rule) && !self::defaultsMatch($rule['default'], $meta['default'])) {
                $unmet[] = $label . ': default mismatch (actual '
                    . ($meta['default'] === null ? 'NULL' : (string) $meta['default']) . ')';
            }
        }

        $out['checked'] = $checked;
        $out['missing'] = array_slice(array_values(array_unique($unmet)), 0, 25);
        $out['ok'] = $out['missing'] === [];
        $out['reason'] = $out['ok'] ? null : 'schema_mismatch';
        return $out;
    }

    /**
     * Read-only database readiness probe used by `deploy` BEFORE it closes the
     * serving release: proves the shared config opens a usable connection and
     * that column metadata can actually be read (the same information_schema /
     * PRAGMA read the schema evaluation depends on). Never runs DDL and never
     * returns credentials. Fail-closed: any error is a failed result.
     *
     * @return array{ok: bool, state: string, reason: string, error: ?string}
     */
    public static function probeDatabase(string $sharedConfig): array
    {
        try {
            $pdo = self::connectFromSharedConfig($sharedConfig);
        } catch (\Throwable $e) {
            $detail = self::describeConnectionError($e);
            return [
                'ok' => false,
                'state' => 'database_unavailable',
                'reason' => 'database is not reachable for the schema check: ' . $detail,
                'error' => 'database_unavailable: ' . $detail,
            ];
        }
        try {
            self::fetchColumns($pdo, self::LEGACY_TABLES);
        } catch (\Throwable $e) {
            $detail = Util::sanitizeError($e->getMessage());
            return [
                'ok' => false,
                'state' => 'metadata_unreadable',
                'reason' => 'schema metadata could not be read (database connected but column metadata is unavailable): ' . $detail,
                'error' => 'schema_metadata_unreadable: ' . $detail,
            ];
        }
        return ['ok' => true, 'state' => 'ok', 'reason' => '', 'error' => null];
    }

    /**
     * Sanitize a connection error for operator-facing output: single line,
     * bounded length, credential-like fragments redacted. Never returns the
     * config file contents or a password.
     */
    public static function describeConnectionError(\Throwable $e): string
    {
        $message = Util::sanitizeError($e->getMessage());
        $message = preg_replace('/\b(password|passwd|pwd)\s*[=:]\s*\S+/i', '$1=[redacted]', $message) ?? $message;
        $message = preg_replace('/\b(using password:\s*)\S+/i', '$1[redacted]', $message) ?? $message;
        return $message;
    }

    /**
     * Cross-check a contract against the schema parsed from schema.sql in the
     * same release. Every declared table and column must exist there, and any
     * declared type / nullability / default must match the CREATE TABLE
     * definition.
     *
     * @param array<string, array<string, array{type: string, nullable: bool, default: ?string}>> $schema
     * @param array<string, mixed> $contract normalized contract
     * @return array{ok: bool, problems: array<int, string>}
     */
    public static function compareWithSchema(array $schema, array $contract): array
    {
        $rules = is_array($contract['requires'] ?? null) ? $contract['requires'] : [];
        $problems = [];
        foreach ($rules as $rule) {
            if (!is_array($rule) || !is_string($rule['table'] ?? null)) {
                continue;
            }
            $table = $rule['table'];
            if (!isset($schema[$table])) {
                $problems[] = $table . ': table is not defined in database/schema.sql';
                continue;
            }
            $column = $rule['column'] ?? null;
            if ($column === null) {
                continue;
            }
            $label = $table . '.' . $column;
            if (!isset($schema[$table][$column])) {
                $problems[] = $label . ': column is not defined in database/schema.sql';
                continue;
            }
            $def = $schema[$table][$column];
            if (array_key_exists('type', $rule) && !self::schemaTypesMatch((string) $rule['type'], $def['type'], 'mysql')) {
                $problems[] = $label . ': declared type ' . $rule['type'] . ' differs from schema.sql (' . $def['type'] . ')';
            }
            if (array_key_exists('nullable', $rule) && (bool) $rule['nullable'] !== (bool) $def['nullable']) {
                $problems[] = $label . ': declared nullable differs from schema.sql';
            }
            if (array_key_exists('default', $rule) && !self::defaultsMatch($rule['default'], $def['default'])) {
                $problems[] = $label . ': declared default ' . var_export($rule['default'], true)
                    . ' differs from schema.sql (' . var_export($def['default'], true) . ')';
            }
        }
        return ['ok' => $problems === [], 'problems' => array_slice($problems, 0, 20)];
    }

    /**
     * Open a PDO connection from the shared config file for the `schema-check`
     * CLI command and the preflight (the health probe itself uses the
     * candidate application's own Database::connection()). Mirrors src/db.php:
     * a `db.dsn` override (used by the SQLite test fixtures) or the MySQL DSN
     * built from individual fields. Never logs credentials.
     */
    public static function connectFromSharedConfig(string $sharedConfig): \PDO
    {
        if (!is_file($sharedConfig)) {
            throw new \RuntimeException('shared config file not found: ' . $sharedConfig);
        }
        $config = require $sharedConfig;
        if (!is_array($config)) {
            throw new \RuntimeException('shared config did not return an array');
        }
        $db = is_array($config['db'] ?? null) ? $config['db'] : [];
        $dsn = trim((string) ($db['dsn'] ?? ''));
        if ($dsn === '') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                (string) ($db['host'] ?? '127.0.0.1'),
                (int) ($db['port'] ?? 3306),
                (string) ($db['name'] ?? ''),
                (string) ($db['charset'] ?? 'utf8mb4')
            );
        }
        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (str_starts_with($dsn, 'mysql:')) {
            $options[\PDO::ATTR_TIMEOUT] = (int) ($db['timeout'] ?? 5);
        }
        return new \PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), $options);
    }

    /**
     * Read column metadata for the given tables from the live database.
     *
     * @param array<int, string> $tables
     * @return array<string, array<int, array{name: string, type: string, nullable: bool, default: ?string}>>
     */
    private static function fetchColumns(\PDO $pdo, array $tables): array
    {
        $driver = strtolower((string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME));
        $out = [];
        if ($driver === 'sqlite') {
            foreach ($tables as $table) {
                $rows = $pdo->query('PRAGMA table_info("' . str_replace('"', '""', $table) . '")')->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $out[$table][] = [
                        'name' => (string) ($row['name'] ?? ''),
                        'type' => (string) ($row['type'] ?? ''),
                        'nullable' => ((int) ($row['notnull'] ?? 0)) === 0,
                        'default' => isset($row['dflt_value']) ? (string) $row['dflt_value'] : null,
                    ];
                }
            }
            return $out;
        }
        if ($driver === 'mysql') {
            if ($tables === []) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($tables), '?'));
            $stmt = $pdo->prepare(
                'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, COLUMN_TYPE AS column_type,'
                . ' IS_NULLABLE AS is_nullable, COLUMN_DEFAULT AS column_default'
                . ' FROM information_schema.COLUMNS'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $placeholders . ')'
                . ' ORDER BY TABLE_NAME, ORDINAL_POSITION'
            );
            $stmt->execute(array_values($tables));
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $table = strtolower((string) ($row['table_name'] ?? ''));
                if ($table === '') {
                    continue;
                }
                $out[$table][] = [
                    'name' => (string) ($row['column_name'] ?? ''),
                    'type' => (string) ($row['column_type'] ?? ''),
                    'nullable' => strtoupper((string) ($row['is_nullable'] ?? '')) === 'YES',
                    'default' => array_key_exists('column_default', $row) && $row['column_default'] !== null
                        ? (string) $row['column_default']
                        : null,
                ];
            }
            return $out;
        }
        throw new \RuntimeException('schema introspection unsupported for PDO driver ' . $driver);
    }

    /**
     * Validate + normalize one requirement rule, or return null when invalid.
     *
     * @param mixed $rule
     * @return array<string, mixed>|null
     */
    private static function validateRule($rule): ?array
    {
        if (!is_array($rule) || array_is_list($rule)) {
            return null;
        }
        foreach (array_keys($rule) as $key) {
            if (!in_array((string) $key, ['table', 'column', 'type', 'nullable', 'default'], true)) {
                return null;
            }
        }
        $table = $rule['table'] ?? null;
        if (!is_string($table) || preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $table) !== 1) {
            return null;
        }
        if (!array_key_exists('column', $rule)) {
            if (array_key_exists('type', $rule) || array_key_exists('nullable', $rule) || array_key_exists('default', $rule)) {
                return null;
            }
            return ['table' => $table, 'column' => null];
        }
        $column = $rule['column'];
        if (!is_string($column) || preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $column) !== 1) {
            return null;
        }
        $out = ['table' => $table, 'column' => $column];
        if (array_key_exists('type', $rule)) {
            $type = self::normalizeDeclaredType($rule['type']);
            if ($type === null) {
                return null;
            }
            $out['type'] = $type;
        }
        if (array_key_exists('nullable', $rule)) {
            if (!is_bool($rule['nullable'])) {
                return null;
            }
            $out['nullable'] = $rule['nullable'];
        }
        if (array_key_exists('default', $rule)) {
            $default = $rule['default'];
            if ($default === null) {
                $out['default'] = null;
            } elseif (is_int($default)) {
                $out['default'] = (string) $default;
            } elseif (is_bool($default)) {
                $out['default'] = $default ? '1' : '0';
            } elseif (is_string($default) && strlen($default) <= 64
                && preg_match('/\A[A-Za-z0-9_.\-]{1,64}\z/', $default) === 1) {
                $out['default'] = $default;
            } else {
                return null;
            }
        }
        return $out;
    }

    /**
     * Normalize a declared SQL type to uppercase "BASE[(n[,m])] [UNSIGNED]".
     * Only types in the conservative allowlist are accepted.
     *
     * @param mixed $type
     */
    private static function normalizeDeclaredType($type): ?string
    {
        if (!is_string($type)) {
            return null;
        }
        $t = strtoupper(trim(preg_replace('/\s+/', ' ', $type) ?? ''));
        if ($t === '' || strlen($t) > 64) {
            return null;
        }
        $unsigned = false;
        if (str_ends_with($t, ' UNSIGNED')) {
            $unsigned = true;
            $t = trim(substr($t, 0, -strlen(' UNSIGNED')));
        }
        $base = $t;
        $params = '';
        $paren = strpos($t, '(');
        if ($paren !== false) {
            if (!str_ends_with($t, ')')) {
                return null;
            }
            $base = trim(substr($t, 0, $paren));
            $params = preg_replace('/\s+/', '', substr($t, $paren)) ?? '';
            if ($base === 'TINYINT' && $params === '(1)') {
                // TINYINT(1) is the boolean-like display form of TINYINT.
                $params = '';
            } elseif (!in_array($base, self::PARAM_TYPES, true)
                || preg_match('/\A\(\d{1,4}(,\d{1,2})?\)\z/', $params) !== 1) {
                return null;
            }
        }
        if (!in_array($base, self::ALLOWED_BASE_TYPES, true)) {
            return null;
        }
        if ($unsigned && !in_array($base, self::UNSIGNABLE_TYPES, true)) {
            return null;
        }
        return $base . $params . ($unsigned ? ' UNSIGNED' : '');
    }

    /**
     * Canonicalize a type string for comparison: integer display widths
     * (MySQL 5.7 "bigint(20)", MySQL 8 "bigint") are ignored.
     *
     * @return array{base: string, params: string, unsigned: bool}
     */
    private static function canonicalType(string $type): array
    {
        $t = strtoupper(trim(preg_replace('/\s+/', ' ', $type) ?? ''));
        $unsigned = false;
        if (str_ends_with($t, ' UNSIGNED')) {
            $unsigned = true;
            $t = trim(substr($t, 0, -strlen(' UNSIGNED')));
        }
        $base = $t;
        $params = '';
        $paren = strpos($t, '(');
        if ($paren !== false) {
            $base = trim(substr($t, 0, $paren));
            $params = preg_replace('/\s+/', '', substr($t, $paren)) ?? '';
        }
        if (in_array($base, ['BIGINT', 'INT', 'MEDIUMINT', 'SMALLINT', 'TINYINT'], true)) {
            $params = '';
        }
        return ['base' => $base, 'params' => $params, 'unsigned' => $unsigned];
    }

    /**
     * Compare a type declared in the release's schema.sql with the type the
     * live database reports, under the compatibility policy documented at the
     * top of this class (MySQL/MariaDB COLUMN_TYPE forms and the SQLite test
     * fixture approximation).
     */
    public static function schemaTypesMatch(string $declared, string $actual, string $driver = 'mysql'): bool
    {
        $driver = strtolower($driver);
        $d = self::canonicalType($declared);
        $a = self::canonicalType($actual);

        // ENUM('a','b'): the value list and its order are the storage contract.
        if ($d['base'] === 'ENUM') {
            $declaredValues = self::enumValues($declared);
            $actualValues = self::enumValues($actual);
            if ($declaredValues !== null && $actualValues !== null) {
                if (count($declaredValues) !== count($actualValues)) {
                    return false;
                }
                foreach ($declaredValues as $index => $value) {
                    if (strcasecmp($value, $actualValues[$index]) !== 0) {
                        return false;
                    }
                }
                return true;
            }
            // The SQLite fixture creates ENUM columns as TEXT (approximation).
            return $driver === 'sqlite' && ($a['base'] === 'TEXT' || $a['base'] === '');
        }
        if ($a['base'] === 'ENUM') {
            return false;
        }

        // JSON: MySQL 8 reports json; MariaDB implements JSON as longtext with
        // a json_valid() CHECK; the SQLite fixture creates it as TEXT.
        if ($d['base'] === 'JSON') {
            if ($driver === 'sqlite') {
                return $a['base'] === 'TEXT' || $a['base'] === 'JSON' || $a['base'] === '';
            }
            return $a['base'] === 'JSON' || $a['base'] === 'LONGTEXT';
        }
        if ($a['base'] === 'JSON') {
            return false;
        }

        return self::typesMatch($declared, $actual);
    }

    /**
     * Parse the quoted value list of an ENUM(...) type. Returns null when the
     * string is not an ENUM declaration with a parseable value list.
     *
     * @return array<int, string>|null
     */
    private static function enumValues(string $type): ?array
    {
        if (preg_match('/\AENUM\s*\((.*)\)\s*\z/is', trim($type), $m) !== 1) {
            return null;
        }
        if (preg_match_all("/'((?:[^']|'')*)'/", $m[1], $parts) === 0) {
            return null;
        }
        $values = [];
        foreach ($parts[1] as $value) {
            $values[] = str_replace("''", "'", $value);
        }
        return $values === [] ? null : $values;
    }

    /** Compare a declared type with a database/schema-reported column type. */
    public static function typesMatch(string $declared, string $actual): bool
    {
        $d = self::canonicalType($declared);
        $a = self::canonicalType($actual);
        // BOOLEAN is stored as TINYINT by MySQL/MariaDB.
        if ($d['base'] === 'BOOLEAN' && $a['base'] === 'TINYINT') {
            return !$a['unsigned'];
        }
        if ($a['base'] === 'BOOLEAN' && $d['base'] === 'TINYINT') {
            return !$d['unsigned'];
        }
        if ($d['base'] !== $a['base'] || $d['unsigned'] !== $a['unsigned']) {
            return false;
        }
        if (in_array($d['base'], ['BIGINT', 'INT', 'MEDIUMINT', 'SMALLINT', 'TINYINT', 'BOOLEAN'], true)) {
            return true;
        }
        return $d['params'] === $a['params'];
    }

    /**
     * Compare a declared default with the database/schema-reported default.
     *
     * @param mixed $declared
     * @param mixed $actual
     */
    public static function defaultsMatch($declared, $actual): bool
    {
        $d = self::normalizeDefault($declared);
        $a = self::normalizeDefault($actual);
        return strcasecmp($d, $a) === 0;
    }

    /** @param mixed $value */
    private static function normalizeDefault($value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        $s = trim((string) $value);
        if ($s === '' || strcasecmp($s, 'NULL') === 0) {
            return 'NULL';
        }
        if (strlen($s) >= 2 && $s[0] === "'" && substr($s, -1) === "'") {
            $s = str_replace("''", "'", substr($s, 1, -1));
        }
        if (preg_match('/\ACURRENT_TIMESTAMP(?:\(\d*\))?\z/i', $s) === 1) {
            return 'CURRENT_TIMESTAMP';
        }
        return $s;
    }
}
