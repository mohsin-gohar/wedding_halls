<?php

declare(strict_types=1);

/**
 * Read schema metadata ONLY from the disposable CI MariaDB service.
 * Never accepts a host or database supplied by the user; never reads table rows.
 */
if (getenv('RIWAJ_SYNTHETIC_SCHEMA_QA') !== '1' || !getenv('CI')) {
    fwrite(STDERR, "Refusing non-CI or non-synthetic execution.\n");
    exit(1);
}

$password = getenv('RIWAJ_SCHEMA_QA_PASSWORD');
if (!is_string($password) || $password === '') {
    throw new RuntimeException('Missing ephemeral CI database credential.');
}

$db = new PDO(
    'mysql:host=127.0.0.1;port=3306;dbname=riwaj_grand_schema_qa;charset=utf8mb4',
    'riwaj_schema_qa',
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
);
$database = $db->query('SELECT DATABASE()')->fetchColumn();
$version = (string) $db->query('SELECT VERSION()')->fetchColumn();
if ($database !== 'riwaj_grand_schema_qa' || !str_starts_with($version, '12.3.4-MariaDB')) {
    throw new RuntimeException('Unexpected disposable MariaDB schema or engine.');
}

$queries = [
    'tables' => 'SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME',
    'columns' => 'SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_DEFAULT, IS_NULLABLE, DATA_TYPE, COLUMN_TYPE, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE, DATETIME_PRECISION, CHARACTER_SET_NAME, COLLATION_NAME, EXTRA, GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION',
    'indexes' => 'SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, COLLATION, SUB_PART, INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX',
    'foreign_keys' => 'SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.ORDINAL_POSITION, k.REFERENCED_TABLE_SCHEMA, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.UPDATE_RULE, r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON k.CONSTRAINT_SCHEMA=r.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME=r.CONSTRAINT_NAME AND k.TABLE_NAME=r.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
    'checks' => 'SELECT TABLE_NAME, CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME, CONSTRAINT_NAME',
    'triggers' => 'SELECT EVENT_OBJECT_TABLE, TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME',
];

$sha = getenv('GITHUB_SHA');
if (!is_string($sha) || !preg_match('/^[0-9a-f]{40}$/', $sha)) {
    throw new RuntimeException('Missing exact source revision.');
}
$snapshot = ['source_sha' => $sha, 'engine' => $version, 'schema' => $database];
foreach ($queries as $key => $query) {
    $snapshot[$key] = $db->query($query)->fetchAll();
}
if (count($snapshot['tables']) < 100 || count($snapshot['columns']) < 500 || count($snapshot['foreign_keys']) < 50) {
    throw new RuntimeException('Synthetic migrations did not produce the expected schema.');
}
$target = 'schema-snapshot.json';
$bytes = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
if (file_put_contents($target, $bytes, LOCK_EX) !== strlen($bytes)) {
    throw new RuntimeException('Could not write schema metadata.');
}
echo 'SCHEMA_SHA256 '.hash('sha256', $bytes)."\n";
foreach ($queries as $key => $_) {
    echo 'SCHEMA_COUNT '.$key.' '.count($snapshot[$key])."\n";
}
// Small compressed, integrity-checked metadata record also in CI logs. No user rows.
echo 'SCHEMA_BASE64 '.base64_encode(gzencode($bytes, 9))."\n";
