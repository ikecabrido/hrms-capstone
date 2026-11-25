<?php

function phase1PdoFixture(): PDO
{
    $dsn = getenv('LD_TEST_DSN') ?: '';
    $user = getenv('LD_TEST_DB_USER') ?: '';
    $pass = getenv('LD_TEST_DB_PASS') ?: '';

    if ($dsn !== '') {
        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    throw new RuntimeException('LD_TEST_DSN is not configured for PDO integration fixtures.');
}
