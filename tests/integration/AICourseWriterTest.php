<?php

$root = dirname(__DIR__, 2);
$writerFile = $root . '/modules/learning/classes/AICourseWriter.php';

try {
    if (!is_file($writerFile)) {
        throw new RuntimeException('AICourseWriter.php is missing.');
    }
    require_once $writerFile;
    if (!class_exists('AICourseWriter')) {
        throw new RuntimeException('AICourseWriter class is missing.');
    }

    class Phase1FakeWriterStatement extends PDOStatement
    {
        private FakeWriterPDO $fakePdo;
        private string $sql;
        private array $params = [];

        public function __construct(FakeWriterPDO $pdo, string $sql)
        {
            $this->fakePdo = $pdo;
            $this->sql = $sql;
        }

        public function execute(?array $params = null): bool
        {
            $this->params = $params ?? [];
            if (stripos($this->sql, 'UPDATE ld_ai_course_job') !== false) {
                $this->fakePdo->jobStatus = 'applied';
                $this->fakePdo->courseId = (int) ($this->params[':course_id'] ?? 501);
            }
            if ($this->fakePdo->failLesson
                && stripos($this->sql, 'INSERT INTO ld_lesson') !== false
            ) {
                throw new RuntimeException('Injected lesson insert failure.');
            }
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (stripos($this->sql, 'SELECT * FROM ld_ai_course_job') !== false) {
                return $this->fakePdo->jobRow();
            }
            return false;
        }

        public function rowCount(): int
        {
            return stripos($this->sql, 'UPDATE ld_ai_course_job') !== false ? 1 : 1;
        }
    }

    class FakeWriterPDO extends PDO
    {
        public string $jobStatus = 'ready';
        public int $courseId = 501;
        public bool $failLesson = false;
        public int $rollbackCount = 0;
        private int $nextId = 500;

        public function __construct()
        {
        }

        public function beginTransaction(): bool
        {
            return true;
        }

        public function commit(): bool
        {
            return true;
        }

        public function rollBack(): bool
        {
            $this->rollbackCount++;
            return true;
        }

        public function inTransaction(): bool
        {
            return true;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new Phase1FakeWriterStatement($this, $query);
        }

        public function lastInsertId(?string $name = null): string|false
        {
            $this->nextId++;
            return (string) $this->nextId;
        }

        public function jobRow(): array
        {
            return [
                'id' => 77,
                'status' => $this->jobStatus,
                'course_id' => $this->jobStatus === 'applied' ? $this->courseId : null,
                'course_owner_id' => 101,
                'created_by' => 101,
                'blueprint_json' => json_encode([
                    'quality' => ['passed' => true, 'blocking' => []],
                    'course' => [
                        'title' => 'Test Course',
                        'description' => 'Test',
                        'category' => 'Testing',
                        'delivery_mode' => 'online',
                        'skill_ids' => [601],
                    ],
                    'modules' => [[
                        'title' => 'Module 1',
                        'description' => 'Test module',
                        'lessons' => [['title' => 'Lesson 1', 'content' => 'Test lesson']],
                        'quiz' => null,
                    ]],
                    'evaluation' => null,
                ]),
            ];
        }
    }

    $pdo = new FakeWriterPDO();
    $writer = new AICourseWriter($pdo);
    $first = $writer->apply(77, 101);
    if (!($first['success'] ?? false) || (int) ($first['course_id'] ?? 0) <= 0) {
        throw new RuntimeException('Writer did not create an applied draft course.');
    }
    $second = $writer->apply(77, 101);
    if (!($second['success'] ?? false) || (int) ($second['course_id'] ?? 0) !== 501) {
        throw new RuntimeException('Repeated apply did not return the existing course ID.');
    }
    $failedPdo = new FakeWriterPDO();
    $failedPdo->jobStatus = 'ready';
    $failedPdo->failLesson = true;
    $failedWriter = new AICourseWriter($failedPdo);
    $failed = $failedWriter->apply(77, 101);
    if (($failed['success'] ?? false) !== false || $failedPdo->rollbackCount < 1) {
        throw new RuntimeException('Writer failure did not roll back the draft course transaction.');
    }
    echo "PASS writer rollback and idempotency seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL writer rollback/idempotency: " . $e->getMessage() . "\n");
    exit(1);
}
