<?php
/**
 * Import LD tables from a full backup file.
 *
 * Runs CREATE TABLE (schema) first, then INSERT (row data) — in one file, one
 * action. Mirrors the two-step restore (apply schema, then import data) but
 * accepts a single combined export so administrators can restore an entire
 * learning database from one download.
 *
 * POST /modules/learning/pages/admin/ajax/import-ld-tables.php
 * Headers: X-CSRF-Token
 * Body: multipart/form-data — sql_file (.sql), mode (validate|import), confirm (1)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
require_once dirname(__FILE__, 6) . '/database/db.php';
require_once dirname(__FILE__, 4) . '/classes/LearningRole.php';
require_once dirname(__FILE__, 4) . '/classes/LearningDatabaseTools.php';
require_once dirname(__FILE__, 4) . '/classes/CSRF.php';

function tablesResponse(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

// ── Guards ───────────────────────────────────────────────────────────────────
if (empty($_SESSION['employee_id'])) {
    tablesResponse(401, ['success' => false, 'message' => 'Your session has expired. Sign in again.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    tablesResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$submittedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
if (!CSRF::validate(is_string($submittedToken) ? $submittedToken : '')) {
    tablesResponse(403, ['success' => false, 'message' => 'Your page token expired. Reload the page and try again.']);
}

try {
    $appPdo = (new Database())->getConnection();
} catch (Throwable $e) {
    tablesResponse(500, ['success' => false, 'message' => 'The application database connection could not be opened.']);
}
if (LearningRole::forEmployee($appPdo, (int) $_SESSION['employee_id']) !== 'admin') {
    tablesResponse(403, ['success' => false, 'message' => 'Only administrators can import tables.']);
}

try {
    $pdo = LearningDatabaseTools::connection();
} catch (Throwable $e) {
    error_log('Learning tables import could not open its database connection: ' . $e->getMessage());
    tablesResponse(500, [
        'success' => false,
        'message' => 'The import database connection could not be opened. Check the import database credentials.',
    ]);
}

// ── Upload ───────────────────────────────────────────────────────────────────
$file = $_FILES['sql_file'] ?? null;
if (!$file) {
    tablesResponse(400, ['success' => false, 'message' => 'Choose a valid .sql file.']);
}
$uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
if ($uploadError !== UPLOAD_ERR_OK) {
    if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
        tablesResponse(413, [
            'success' => false,
            'message' => 'The SQL file exceeds the server upload limit. Increase PHP upload_max_filesize and post_max_size.',
        ]);
    }
    tablesResponse(400, ['success' => false, 'message' => 'The SQL file upload failed. Choose the file again and retry.']);
}
if (!is_uploaded_file($file['tmp_name'] ?? '') || ($file['size'] ?? 0) <= 0) {
    tablesResponse(400, ['success' => false, 'message' => 'Choose a valid, non-empty .sql file.']);
}
if (strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)) !== 'sql') {
    tablesResponse(415, ['success' => false, 'message' => 'Upload a file with a .sql extension.']);
}

$contents = file_get_contents($file['tmp_name']);
if ($contents === false || trim($contents) === '') {
    tablesResponse(400, ['success' => false, 'message' => 'Unable to read the uploaded file, or it is empty.']);
}

$validateOnly = ($_POST['mode'] ?? 'import') === 'validate';
$confirmed = (string) ($_POST['confirm'] ?? '') === '1';
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

// ── Split file into statements ───────────────────────────────────────────────
function ldTablesSplit(string $sql): array
{
    $statements = [];
    $buffer = '';
    $length = strlen($sql);
    $position = 0;
    $line = 1;
    $statementLine = 1;

    while ($position < $length) {
        $character = $sql[$position];
        $next = $position + 1 < $length ? $sql[$position + 1] : '';

        if (($character === '-' && $next === '-') || $character === '#') {
            while ($position < $length && $sql[$position] !== "\n") {
                $position++;
            }
            continue;
        }
        if ($character === '/' && $next === '*') {
            $position += 2;
            while ($position < $length && substr($sql, $position, 2) !== '*/') {
                if ($sql[$position] === "\n") {
                    $line++;
                }
                $position++;
            }
            $position += 2;
            continue;
        }

        if ($character === "'" || $character === '"' || $character === '`') {
            $quote = $character;
            $buffer .= $quote;
            $position++;

            while ($position < $length) {
                $current = $sql[$position];
                if ($current === '\\' && $quote !== '`') {
                    $buffer .= $current . ($sql[$position + 1] ?? '');
                    $position += 2;
                    continue;
                }
                if ($current === "\n") {
                    $line++;
                }
                if ($current === $quote) {
                    if (($sql[$position + 1] ?? '') === $quote) {
                        $buffer .= $quote . $quote;
                        $position += 2;
                        continue;
                    }
                    $buffer .= $quote;
                    $position++;
                    break;
                }
                $buffer .= $current;
                $position++;
            }
            continue;
        }

        if ($character === ';') {
            if (trim($buffer) !== '') {
                $statements[] = ['sql' => trim($buffer), 'line' => $statementLine];
            }
            $buffer = '';
            $position++;
            continue;
        }
        if ($character === "\n") {
            $line++;
            $buffer .= $character;
            $position++;
            continue;
        }
        if (trim($buffer) === '' && ctype_space($character)) {
            $position++;
            continue;
        }
        if ($buffer === '') {
            $statementLine = $line;
        }
        $buffer .= $character;
        $position++;
    }

    if (trim($buffer) !== '') {
        $statements[] = ['sql' => trim($buffer), 'line' => $statementLine];
    }

    return $statements;
}

function ldTablesMeaningfulSql(string $sql): string
{
    return (string) preg_replace([
        "/'(?:\\\\.|''|[^'\\\\])*'/s",
        '/"(?:\\\\.|""|[^"\\\\])*"/s',
    ], ' ', $sql);
}

function ldTablesExcerpt(string $sql): string
{
    $excerpt = trim((string) preg_replace('/\s+/', ' ', $sql));
    return strlen($excerpt) > 110 ? substr($excerpt, 0, 107) . '...' : $excerpt;
}

function ldTablesTableName(string $raw, string $database): string
{
    $name = trim(rtrim(trim($raw), ';'));

    if (!preg_match('/^(?:`((?:``|[^`])+)`|([A-Za-z0-9_$]+))(?:\.(?:`((?:``|[^`])+)`|([A-Za-z0-9_$]+)))?$/', $name, $matches)) {
        throw new InvalidArgumentException('Unrecognised table name: ' . ldTablesExcerpt($name));
    }

    $first = ($matches[1] ?? '') !== '' ? str_replace('``', '`', $matches[1]) : ($matches[2] ?? '');
    $second = ($matches[3] ?? '') !== '' ? str_replace('``', '`', $matches[3]) : ($matches[4] ?? '');

    if ($second !== '') {
        if (strcasecmp($first, $database) !== 0) {
            throw new InvalidArgumentException('Only tables in this database can be changed; "' . ldTablesExcerpt($name) . '" names another database.');
        }
        $table = $second;
    } else {
        $table = $first;
    }

    if (strlen($table) > 64) {
        throw new InvalidArgumentException('The table name is longer than MySQL allows: ' . ldTablesExcerpt($table));
    }
    if (stripos($table, 'ld_') !== 0) {
        throw new InvalidArgumentException('Only ld_ tables can be imported; "' . ldTablesExcerpt($table) . '" is not one.');
    }

    return $table;
}

function ldTablesClassify(string $statement, string $database): array
{
    $sql = trim($statement);

    if (preg_match('/^SET\s+(?:NAMES|FOREIGN_KEY_CHECKS)\b/i', $sql)) {
        return ['action' => 'session_setting', 'tables' => [], 'destructive' => false, 'skip' => true];
    }
    if (preg_match('/^SET\b/i', $sql)) {
        throw new InvalidArgumentException('Only SET NAMES and SET FOREIGN_KEY_CHECKS are accepted.');
    }

    if (preg_match('/^CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([^\s(]+)/i', $sql, $matches)) {
        $table = ldTablesTableName($matches[1], $database);
        $meaningful = ldTablesMeaningfulSql($sql);
        if (preg_match('/\bSELECT\b/i', $meaningful)) {
            throw new InvalidArgumentException('CREATE TABLE ... SELECT is not accepted.');
        }
        if (preg_match('/\bLIKE\s+([^\s(;]+)/i', $meaningful, $like)) {
            ldTablesTableName($like[1], $database);
        }
        return ['action' => 'create_table', 'tables' => [$table], 'destructive' => false, 'skip' => false];
    }

    if (preg_match('/^ALTER\s+TABLE\s+([^\s(]+)/i', $sql, $matches)) {
        $table = ldTablesTableName($matches[1], $database);
        $meaningful = ldTablesMeaningfulSql($sql);
        if (!preg_match('/\bRENAME\s+COLUMN\b/i', $meaningful)
            && preg_match('/\bRENAME\s+(?:TO\s+|AS\s+)?([^\s(;,]+)/i', $meaningful, $rename)) {
            ldTablesTableName($rename[1], $database);
        }
        return [
            'action' => 'alter_table',
            'tables' => [$table],
            'destructive' => (bool) preg_match('/\b(?:DROP|MODIFY|CHANGE|RENAME)\b/i', $meaningful),
            'skip' => false,
        ];
    }

    if (preg_match('/^RENAME\s+TABLE\s+(.+)$/is', $sql, $matches)) {
        $tables = [];
        foreach (preg_split('/\s*,\s*/', trim($matches[1])) as $pair) {
            if (!preg_match('/^([^\s,]+)\s+TO\s+([^\s,]+)$/i', trim($pair), $pairMatch)) {
                throw new InvalidArgumentException('RENAME TABLE must be written as `old_name` TO `new_name`.');
            }
            $tables[] = ldTablesTableName($pairMatch[1], $database);
            $tables[] = ldTablesTableName($pairMatch[2], $database);
        }
        return ['action' => 'rename_table', 'tables' => $tables, 'destructive' => true, 'skip' => false];
    }

    if (preg_match('/^DROP\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+EXISTS\s+)?(.+)$/is', $sql, $matches)) {
        $list = trim((string) preg_replace('/\s+(?:RESTRICT|CASCADE)\s*$/i', '', trim($matches[1])));
        $tables = [];
        foreach (explode(',', $list) as $name) {
            $tables[] = ldTablesTableName($name, $database);
        }
        return ['action' => 'drop_table', 'tables' => $tables, 'destructive' => true, 'skip' => false];
    }

    if (preg_match('/^CREATE\s+(?:UNIQUE\s+|FULLTEXT\s+|SPATIAL\s+)?INDEX\s+[^\s(]+\s+ON\s+([^\s(]+)/i', $sql, $matches)) {
        return [
            'action' => 'create_index',
            'tables' => [ldTablesTableName($matches[1], $database)],
            'destructive' => false,
            'skip' => false,
        ];
    }
    if (preg_match('/^DROP\s+INDEX\s+[^\s(]+\s+ON\s+([^\s(]+)/i', $sql, $matches)) {
        return [
            'action' => 'drop_index',
            'tables' => [ldTablesTableName($matches[1], $database)],
            'destructive' => true,
            'skip' => false,
        ];
    }

    if (preg_match('/^TRUNCATE\b/i', $sql)) {
        throw new InvalidArgumentException('TRUNCATE is not accepted by the tables importer.');
    }
    if (preg_match('/^(?:INSERT|UPDATE|DELETE|REPLACE|LOAD|CALL|DO)\b/i', $sql)) {
        // INSERT statements are handled by the data pass, not the schema pass.
        return ['action' => 'data_statement', 'tables' => [], 'destructive' => false, 'skip' => true];
    }
    if (preg_match('/^(?:CREATE|ALTER|DROP|GRANT|REVOKE|FLUSH|USE|LOCK|UNLOCK)\s+(?:DATABASE|SCHEMA|USER|SERVER|VIEW|EVENT|TRIGGER|FUNCTION|PROCEDURE|TABLESPACE)\b/i', $sql)
        || preg_match('/^USE\b/i', $sql)) {
        throw new InvalidArgumentException('Statements that target objects other than ld_ tables are not accepted.');
    }

    throw new InvalidArgumentException('Unrecognised statement: ' . ldTablesExcerpt($sql));
}

$statements = ldTablesSplit($contents);
if (!$statements) {
    tablesResponse(422, ['success' => false, 'message' => 'No SQL statements were found in the file.']);
}

$schemaPlan = [];
$dataStatements = [];
foreach ($statements as $statement) {
    try {
        $classified = ldTablesClassify($statement['sql'], $database);
    } catch (InvalidArgumentException $e) {
        tablesResponse(422, [
            'success' => false,
            'message' => 'Statement (line ' . $statement['line'] . '): ' . $e->getMessage(),
        ]);
    }

    if ($classified['action'] === 'data_statement') {
        $dataStatements[] = $statement;
        continue;
    }

    $schemaPlan[] = $classified + [
        'line' => $statement['line'],
        'sql' => $statement['sql'],
        'index' => count($schemaPlan) + 1,
    ];
}

// ── Pre-apply syntax check ───────────────────────────────────────────────────
foreach ($schemaPlan as $item) {
    if ($item['skip']) {
        continue;
    }
    $probeName = 'ld_tables_probe_' . $item['index'];
    try {
        $pdo->prepare('SET @ld_tables_candidate = ?')->execute([$item['sql']]);
        $pdo->exec('PREPARE ' . $probeName . ' FROM @ld_tables_candidate');
        $pdo->exec('DEALLOCATE PREPARE ' . $probeName);
    } catch (Throwable $e) {
        try {
            $pdo->exec('DEALLOCATE PREPARE ' . $probeName);
        } catch (Throwable $ignored) {}
        if (stripos($e->getMessage(), 'prepared statement protocol') !== false) {
            continue;
        }
        tablesResponse(422, [
            'success' => false,
            'message' => 'Statement ' . $item['index'] . ' (line ' . $item['line'] . ') has a syntax error: ' . $e->getMessage(),
        ]);
    }
}

// ── Destructive confirmation ─────────────────────────────────────────────────
$destructiveTables = [];
foreach ($schemaPlan as $item) {
    if ($item['destructive']) {
        $destructiveTables = array_merge($destructiveTables, $item['tables']);
    }
}
$destructiveTables = array_values(array_unique($destructiveTables));

if ($validateOnly) {
    $schemaCount = count($schemaPlan);
    $dataCount = count($dataStatements);
    tablesResponse(200, [
        'success' => true,
        'validated' => true,
        'schema_statements' => $schemaCount,
        'data_statements' => $dataCount,
        'destructiveTables' => $destructiveTables,
        'confirmRequired' => $destructiveTables !== [],
        'message' => 'Validation passed: ' . $schemaCount . ' schema statement' . ($schemaCount === 1 ? '' : 's')
            . ' and ' . $dataCount . ' data statement' . ($dataCount === 1 ? '' : 's')
            . '. No changes were made.'
            . ($destructiveTables ? ' Confirmation is required to apply it.' : ''),
    ]);
}

if ($destructiveTables && !$confirmed) {
    tablesResponse(409, [
        'success' => false,
        'needsConfirm' => true,
        'destructiveTables' => $destructiveTables,
        'message' => 'This file drops or rewrites existing structure ('
            . implode(', ', array_slice($destructiveTables, 0, 5))
            . (count($destructiveTables) > 5 ? ', ...' : '')
            . '). Tick the confirmation box, then validate and apply again.',
    ]);
}

// ── Apply schema first, then data ────────────────────────────────────────────
$log = [];
$appliedSchema = 0;
$importedRows = 0;
$foreignKeysDisabled = false;
$failure = null;

try {
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $foreignKeysDisabled = true;
    $pdo->beginTransaction();

    // ── Schema pass ──
    foreach ($schemaPlan as $item) {
        if ($item['skip']) {
            $log[] = [
                'index' => $item['index'],
                'line' => $item['line'],
                'action' => $item['action'],
                'tables' => $item['tables'],
                'status' => 'skipped',
                'message' => 'Ignored session setting.',
            ];
            continue;
        }
        try {
            $pdo->exec($item['sql']);
            $log[] = [
                'index' => $item['index'],
                'line' => $item['line'],
                'action' => $item['action'],
                'tables' => $item['tables'],
                'status' => 'applied',
                'message' => '',
            ];
            $appliedSchema++;
        } catch (Throwable $e) {
            $log[] = [
                'index' => $item['index'],
                'line' => $item['line'],
                'action' => $item['action'],
                'tables' => $item['tables'],
                'status' => 'failed',
                'message' => $e->getMessage(),
            ];
            $failure = ['item' => $item, 'error' => $e, 'phase' => 'schema'];
            break;
        }
    }

    // ── Data pass ──
    if (!$failure && $dataStatements) {
        // Build column metadata for INSERT validation
        $tableColumns = [];
        $metadata = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, 3) = 'ld_'
            ORDER BY TABLE_NAME, ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($metadata as $column) {
            $tableColumns[$column['TABLE_NAME']][] = $column['COLUMN_NAME'];
        }

        $insertPattern = '/^INSERT INTO `(ld_[A-Za-z0-9_]+)` \((`(?:``|[^`])+`(?:, `(?:``|[^`])+`)*)\) VALUES \((.*)\);$/D';
        $preparedStatements = [];

        function parseExportValueList(string $source): array
        {
            $values = [];
            $length = strlen($source);
            $position = 0;

            while ($position < $length) {
                while ($position < $length && ctype_space($source[$position])) {
                    $position++;
                }
                if ($position >= $length) {
                    throw new InvalidArgumentException('Invalid exported row: a value is missing.');
                }

                if ($source[$position] === "'") {
                    $position++;
                    $value = '';
                    $closed = false;
                    while ($position < $length) {
                        $character = $source[$position];
                        if ($character === "\\") {
                            if ($position + 1 >= $length) {
                                throw new InvalidArgumentException('Invalid exported row: incomplete string escape.');
                            }
                            $position++;
                            $escaped = $source[$position];
                            $escapeMap = [
                                '0' => "\0", 'b' => "\x08", 'n' => "\n", 'r' => "\r",
                                't' => "\t", 'Z' => "\x1a", '\\' => '\\', "'" => "'", '"' => '"',
                            ];
                            $value .= $escapeMap[$escaped] ?? $escaped;
                            $position++;
                            continue;
                        }
                        if ($character === "'") {
                            if ($position + 1 < $length && $source[$position + 1] === "'") {
                                $value .= "'";
                                $position += 2;
                                continue;
                            }
                            $position++;
                            $closed = true;
                            break;
                        }
                        $value .= $character;
                        $position++;
                    }
                    if (!$closed) {
                        throw new InvalidArgumentException('Invalid exported row: unterminated string.');
                    }
                    $values[] = $value;
                } else {
                    $remaining = substr($source, $position);
                    if (preg_match('/^NULL(?=\s*(?:,|$))/i', $remaining, $match)) {
                        $values[] = null;
                        $position += strlen($match[0]);
                    } elseif (preg_match('/^0x([0-9a-f]*)/i', $remaining, $match)) {
                        $values[] = hex2bin($match[1]);
                        $position += strlen($match[0]);
                    } elseif (preg_match('/^-?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?/', $remaining, $match)) {
                        $values[] = $match[0];
                        $position += strlen($match[0]);
                    } else {
                        throw new InvalidArgumentException('Unsupported SQL value in exported row.');
                    }
                }

                while ($position < $length && ctype_space($source[$position])) {
                    $position++;
                }
                if ($position === $length) {
                    break;
                }
                if ($source[$position] !== ',') {
                    throw new InvalidArgumentException('Invalid exported row: expected a comma between values.');
                }
                $position++;
            }

            return $values;
        }

        foreach ($dataStatements as $statement) {
            $line = $statement['line'];
            $sql = trim($statement['sql']);
            if (strpos($sql, 'INSERT INTO ') !== 0) {
                continue;
            }
            if (!preg_match($insertPattern, $sql, $matches)) {
                $failure = ['item' => ['line' => $line, 'sql' => $sql], 'error' => new InvalidArgumentException(
                    'The file contains an INSERT statement that is not in the Learning export format.'
                ), 'phase' => 'data'];
                break;
            }

            $table = $matches[1];
            if (!isset($tableColumns[$table])) {
                $failure = ['item' => ['line' => $line, 'sql' => $sql], 'error' => new InvalidArgumentException(
                    'The export references a table that does not exist in this database: ' . $table
                ), 'phase' => 'data'];
                break;
            }

            preg_match_all('/`((?:``|[^`])+)`/', $matches[2], $columnMatches);
            $columns = array_map(static function ($column) {
                return str_replace('``', '`', $column);
            }, $columnMatches[1]);
            if (!$columns || count($columns) !== count(array_unique($columns))) {
                $failure = ['item' => ['line' => $line, 'sql' => $sql], 'error' => new InvalidArgumentException(
                    'The export contains invalid or duplicate column names.'
                ), 'phase' => 'data'];
                break;
            }

            $availableColumns = array_flip($tableColumns[$table]);
            foreach ($columns as $column) {
                if (!isset($availableColumns[$column])) {
                    $failure = ['item' => ['line' => $line, 'sql' => $sql], 'error' => new InvalidArgumentException(
                        'The export references a column that does not exist in ' . $table . ': ' . $column
                    ), 'phase' => 'data'];
                    break 2;
                }
            }

            $values = parseExportValueList($matches[3]);
            if (count($values) !== count($columns)) {
                $failure = ['item' => ['line' => $line, 'sql' => $sql], 'error' => new InvalidArgumentException(
                    'The export row has a different number of values and columns.'
                ), 'phase' => 'data'];
                break;
            }

            $signature = $table . ':' . implode(',', $columns);
            if (!isset($preparedStatements[$signature])) {
                $quotedTable = '`' . str_replace('`', '``', $table) . '`';
                $quotedColumns = implode(', ', array_map(static function ($column) {
                    return '`' . str_replace('`', '``', $column) . '`';
                }, $columns));
                $placeholders = implode(', ', array_fill(0, count($columns), '?'));
                $preparedStatements[$signature] = $pdo->prepare('INSERT INTO ' . $quotedTable . ' (' . $quotedColumns . ') VALUES (' . $placeholders . ')');
            }
            $preparedStatements[$signature]->execute($values);

            $importedRows++;
            $log[] = [
                'index' => null,
                'line' => $line,
                'action' => 'insert_row',
                'tables' => [$table],
                'status' => 'applied',
                'message' => '',
            ];
        }
    }

    if (!$failure) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $failure = ['item' => null, 'error' => $e, 'phase' => 'unknown'];
} finally {
    if ($foreignKeysDisabled) {
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        } catch (Throwable $restoreError) {
            error_log('Could not restore foreign key checks after Learning tables import: ' . $restoreError->getMessage());
        }
    }
}

if ($failure !== null) {
    $detail = $failure['item']
        ? 'Statement (line ' . ($failure['item']['line'] ?? '?') . ') failed during ' . $failure['phase'] . ': ' . $failure['error']->getMessage()
        : 'The import could not be completed: ' . $failure['error']->getMessage();

    tablesResponse(422, [
        'success' => false,
        'log' => $log,
        'applied_schema' => $appliedSchema,
        'imported_rows' => $importedRows,
        'message' => $detail . ($appliedSchema > 0 || $importedRows > 0
            ? ' Partial changes were applied — table structures cannot be rolled back, so check the schema before retrying.'
            : ' No changes were applied.'),
    ]);
}

tablesResponse(200, [
    'success' => true,
    'validated' => false,
    'schema_statements' => count($schemaPlan),
    'data_statements' => count($dataStatements),
    'applied_schema' => $appliedSchema,
    'imported_rows' => $importedRows,
    'log' => $log,
    'message' => 'Imported ' . number_format($importedRows) . ' row' . ($importedRows === 1 ? '' : 's')
        . ' across ' . count(array_unique(array_column(array_filter($log, fn($e) => $e['action'] === 'insert_row'), 'tables'))) . ' table'
        . (count(array_unique(array_column(array_filter($log, fn($e) => $e['action'] === 'insert_row'), 'tables'))) === 1 ? '' : 's')
        . ', and applied ' . $appliedSchema . ' schema statement' . ($appliedSchema === 1 ? '' : 's') . '.',
]);
