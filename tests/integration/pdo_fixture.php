<?php

function phase1PdoFixture(): PDO
{
    $dsn = getenv('LD_TEST_DSN') ?: '';
    $user = getenv('LD_TEST_DB_USER') ?: '';
    $pass = getenv('LD_TEST_DB_PASS') ?: '';

    if ($dsn !== '') {
        if (!preg_match('/dbname=([^;]+)/i', $dsn, $matches)
            && !preg_match('/database=([^;]+)/i', $dsn, $matches)
        ) {
            throw new RuntimeException('LD_TEST_DSN must identify a dedicated test database.');
        }
        $databaseName = strtolower(trim($matches[1]));
        if (!str_contains($databaseName, 'test')) {
            throw new RuntimeException('LD_TEST_DSN is not pointed at a dedicated test database.');
        }
        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    throw new RuntimeException('LD_TEST_DSN is not configured for PDO integration fixtures.');
}
