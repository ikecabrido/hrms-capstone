<?php

class AIEvidencePolicy
{
    public function evaluate(array $context, string $action = 'learning_recommendation'): array
    {
        $allowed = true;
        $warnings = [];
        $blocking = [];

        if (($context['employee_status'] ?? '') !== 'Active') {
            $allowed = false;
            $blocking[] = 'The trainee must be active.';
        }

        foreach ($context['evidence'] ?? [] as $entry) {
            if (!is_array($entry) || (bool) ($entry['critical'] ?? false) !== true) {
                continue;
            }
            $freshness = (string) ($entry['freshness'] ?? 'unknown');
            $coverage = (string) ($entry['coverage'] ?? 'limited');
            if ($freshness === 'stale'
                || $coverage === 'missing'
                || $coverage === 'limited'
                || $freshness === 'missing'
            ) {
                $allowed = false;
                $blocking[] = 'Critical evidence "' . (string) ($entry['key'] ?? 'unknown') . '" is stale or missing.';
            }
        }

        if (($context['skill_source'] ?? '') === 'snapshot'
            && (int) ($context['skill_snapshot_age_days'] ?? 0) > 30
        ) {
            $allowed = false;
            $blocking[] = 'The skill snapshot is more than 30 days old.';
        } elseif (($context['skill_source'] ?? '') === 'snapshot'
            && (int) ($context['skill_snapshot_age_days'] ?? 0) > 0
        ) {
            $warnings[] = 'The skill snapshot is dated; verify it before consequential use.';
        }

        if (($context['limited_evidence'] ?? false) === true) {
            $warnings[] = 'The trainee context is limited and should be used only with visible caveats.';
        }

        return [
            'allowed' => $allowed,
            'blocking' => array_values(array_unique($blocking)),
            'warnings' => array_values(array_unique($warnings)),
            'action' => $action,
        ];
    }
}
