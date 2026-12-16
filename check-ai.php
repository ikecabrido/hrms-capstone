<?php
require 'modules/learning/classes/Database.php';
require 'modules/learning/classes/AIConfig.php';
require 'modules/learning/classes/AISecretBox.php';

echo "<h2>AI Assistant Diagnostic</h2>";

// Master key
$mk = getenv('LD_AI_MASTER_KEY');
echo "<p><b>LD_AI_MASTER_KEY:</b> " . ($mk ? "SET (" . strlen($mk) . " chars)" : "MISSING") . "</p>";
echo "<p><b>SecretBox:</b> ";
try {
    $s = AISecretBox::status();
    echo $s['configured'] ? "OK" : "FAIL — " . $s['message'];
} catch (Throwable $e) {
    echo "EXCEPTION: " . $e->getMessage();
}
echo "</p>";

try {
    $db = new Database();
    $pdo = $db->getConnection();
    $status = AIConfig::schemaStatus($pdo);
    echo "<p><b>Schema:</b> " . ($status['ready'] ? "READY" : "MISSING: " . implode(', ', $status['missing'])) . "</p>";

    $keys = $pdo->query("SELECT id, label, status, last_test_status FROM ld_ai_api_key WHERE provider='openrouter'")->fetchAll();
    echo "<p><b>OpenRouter keys:</b> " . count($keys) . "</p>";
    foreach ($keys as $k) {
        echo "  - #{$k['id']} {$k['label']} [{$k['status']}] test={$k['last_test_status']}<br>";
    }

    $models = $pdo->query("SELECT model_slug, enabled, prompt_price, completion_price FROM ld_ai_model WHERE provider='openrouter'")->fetchAll();
    echo "<p><b>Models:</b> " . count($models) . "</p>";
    foreach ($models as $m) {
        $free = (float)$m['prompt_price'] <= 0 && (float)$m['completion_price'] <= 0 && str_ends_with(strtolower($m['model_slug']), ':free');
        echo "  - {$m['model_slug']} enabled=" . ($m['enabled'] ? 'yes' : 'no') . " free=" . ($free ? 'yes' : 'no') . "<br>";
    }
} catch (Throwable $e) {
    echo "<p><b>DB error:</b> " . $e->getMessage() . "</p>";
}
?>
