<?php

include_once __DIR__ . '/../../../database/db.php';
include_once __DIR__ . '/program.php';
include_once __DIR__ . '/programfeedback.php';
include_once __DIR__ . '/trainingobservation.php';

/**
 * Minimized, dated evidence for the trainer AI assistant.
 *
 * Builds a provider-safe context from records the viewing trainer is
 * already allowed to see (program participants, trainer assessments,
 * observations, reflections, feedback aggregates, engagement/skill
 * snapshots). Personal identifiers are reduced to first name + last
 * initial; emails, phones, employee codes and other contact/HR fields are
 * never selected. Output is advisory evidence only — the assistant drafts
 * text for the trainer, who decides and saves through the normal screens.
 */
class TrainerAIAssistantContext
{
    private const MAX_PARTICIPANTS = 40;
    private const MAX_OBSERVATIONS_PER_TRAINEE = 3;

    private PDO $conn;

    public function __construct($pdo = null)
    {
        if ($pdo instanceof PDO) {
            $this->conn = $pdo;
            return;
        }

        $database = new Database();
        $this->conn = $database->getConnection();
    }

    /**
     * Cohort context for one program, or null when the viewer cannot train
     * this program (program instructor / assigned trainer / admin only).
     */
    public function programContext(int $programId, int $viewerId, bool $isAdmin = false): ?array
    {
        $programService = new Program($this->conn);
        $program = $programService->getById($programId);
        if (!$program || !$programService->canEvaluate($programId, $viewerId, $isAdmin)) {
            return null;
        }

        $participants = $programService->getParticipants($programId);
        $skills = [];
        try {
            foreach ($programService->getSkills($programId) as $skill) {
                $skills[] = (string) ($skill['name'] ?? '');
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::programContext skills failed: ' . $e->getMessage());
        }

        $entries = [];
        $truncated = false;
        foreach ($participants as $participant) {
            if (count($entries) >= self::MAX_PARTICIPANTS) {
                $truncated = true;
                break;
            }
            $entries[] = $this->participantEntry($programId, $participant, $viewerId, $isAdmin);
        }

        $feedbackSummary = null;
        $feedbackQuestions = [];
        try {
            $feedback = new ProgramFeedback($this->conn);
            if ($feedback->schemaReady()) {
                $summary = $feedback->summary($programId, $isAdmin);
                $feedbackSummary = [
                    'submitted' => $summary['submitted'],
                    'participants' => $summary['participants'],
                    'response_rate_pct' => $summary['response_rate'],
                    'suppressed_below_min_group' => $summary['suppressed'],
                    'averages' => $summary['averages'],
                    'would_recommend_pct' => $summary['would_recommend_pct'],
                ];
                foreach ($feedback->questionSummary($programId, $isAdmin) as $questionEntry) {
                    $feedbackQuestions[] = [
                        'question' => (string) ($questionEntry['question']['question_text'] ?? ''),
                        'responses' => $questionEntry['responses'],
                        'average' => $questionEntry['average'],
                        'sample_comments' => array_slice($questionEntry['texts'], 0, 5),
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::programContext feedback failed: ' . $e->getMessage());
        }

        return [
            'program' => [
                'title' => (string) ($program['title'] ?? ''),
                'delivery_mode' => (string) ($program['delivery_mode'] ?? ''),
                'starts_at' => $program['starts_at'] ?? null,
                'ends_at' => $program['ends_at'] ?? null,
                'status' => (string) ($program['status'] ?? ''),
                'skills' => array_values(array_filter($skills)),
            ],
            'assessment_summary' => $programService->getAssessmentSummary($programId),
            'feedback_summary' => $feedbackSummary,
            'feedback_questions' => $feedbackQuestions,
            'participants' => $entries,
            'participants_truncated' => $truncated,
            'evidence_generated_at' => date('c'),
            'warnings' => $truncated
                ? ['Cohort context was truncated to the first ' . self::MAX_PARTICIPANTS . ' trainees.']
                : [],
        ];
    }

    /** Single-trainee context for drafting evaluation comments. */
    public function traineeContext(int $programId, int $employeeId, int $viewerId, bool $isAdmin = false): ?array
    {
        $programService = new Program($this->conn);
        if (!$programService->canEvaluate($programId, $viewerId, $isAdmin)) {
            return null;
        }

        foreach ($programService->getParticipants($programId) as $participant) {
            if ((int) ($participant['employee_id'] ?? 0) === $employeeId) {
                $program = $programService->getById($programId);

                return [
                    'program' => [
                        'title' => (string) ($program['title'] ?? ''),
                        'delivery_mode' => (string) ($program['delivery_mode'] ?? ''),
                    ],
                    'trainee' => $this->participantEntry($programId, $participant, $viewerId, $isAdmin),
                    'evidence_generated_at' => date('c'),
                ];
            }
        }

        return null;
    }

    /**
     * Context for drafting a structured observation note for one trainee:
     * the same minimized trainee evidence as traineeContext plus the
     * program's skills (for competency suggestions) and an optional session.
     */
    public function observationContext(int $programId, int $employeeId, int $viewerId, bool $isAdmin = false, int $sessionId = 0): ?array
    {
        $context = $this->traineeContext($programId, $employeeId, $viewerId, $isAdmin);
        if ($context === null) {
            return null;
        }

        $programService = new Program($this->conn);
        $skills = [];
        try {
            foreach ($programService->getSkills($programId) as $skill) {
                $name = trim((string) ($skill['name'] ?? ''));
                if ($name !== '') {
                    $skills[] = $name;
                }
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::observationContext skills failed: ' . $e->getMessage());
        }
        $context['program']['skills'] = $skills;
        $context['competency_ratings_allowed'] = TrainingObservation::RATINGS;

        if ($sessionId > 0) {
            try {
                $stmt = $this->conn->prepare(
                    'SELECT title, scheduled_at, platform
                       FROM ld_video_conference
                      WHERE id = :id AND program_id = :program_id LIMIT 1'
                );
                $stmt->execute([':id' => $sessionId, ':program_id' => $programId]);
                $session = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($session) {
                    $context['session'] = [
                        'title' => $this->truncate((string) ($session['title'] ?? ''), 160),
                        'scheduled_at' => $session['scheduled_at'] ?? null,
                        'platform' => $session['platform'] ?? null,
                    ];
                }
            } catch (Throwable $e) {
                error_log('TrainerAIAssistantContext::observationContext session failed: ' . $e->getMessage());
            }
        }

        return $context;
    }

    /**
     * Feedback-only context for the digest feature. Respects the same
     * confidentiality suppression as the trainer dashboard: below the
     * minimum group size no averages or comment texts are included.
     */
    public function feedbackContext(int $programId, int $viewerId, bool $isAdmin = false): ?array
    {
        $programService = new Program($this->conn);
        $program = $programService->getById($programId);
        if (!$program || !$programService->canEvaluate($programId, $viewerId, $isAdmin)) {
            return null;
        }

        $context = [
            'program' => ['title' => (string) ($program['title'] ?? '')],
            'feedback' => null,
            'comments' => [],
            'questions' => [],
            'warnings' => [],
        ];

        try {
            $feedback = new ProgramFeedback($this->conn);
            if (!$feedback->schemaReady()) {
                $context['warnings'][] = 'Program feedback has not been enabled for this database yet.';
                return $context;
            }

            $summary = $feedback->summary($programId, $isAdmin);
            $context['feedback'] = [
                'participants' => $summary['participants'],
                'submitted' => $summary['submitted'],
                'response_rate_pct' => $summary['response_rate'],
                'suppressed_below_min_group' => $summary['suppressed'],
                'averages' => $summary['averages'],
                'would_recommend_pct' => $summary['would_recommend_pct'],
                'trainer_averages' => $summary['trainer_averages'],
            ];

            if (!$summary['suppressed']) {
                foreach (array_slice($summary['comments'], 0, 15) as $comment) {
                    $context['comments'][] = [
                        'what_worked' => $this->truncate((string) ($comment['what_worked'] ?? ''), 400),
                        'what_to_improve' => $this->truncate((string) ($comment['what_to_improve'] ?? ''), 400),
                        'additional_comments' => $this->truncate((string) ($comment['additional_comments'] ?? ''), 400),
                    ];
                }
                foreach ($feedback->questionSummary($programId, $isAdmin) as $questionEntry) {
                    $context['questions'][] = [
                        'question' => (string) ($questionEntry['question']['question_text'] ?? ''),
                        'responses' => $questionEntry['responses'],
                        'average' => $questionEntry['average'],
                        'sample_comments' => array_slice(array_map(
                            fn($text) => $this->truncate((string) $text, 300),
                            $questionEntry['texts']
                        ), 0, 5),
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::feedbackContext failed: ' . $e->getMessage());
            $context['warnings'][] = 'Feedback summary could not be loaded.';
        }

        return $context;
    }

    /**
     * Session-preparation context: program shape, upcoming sessions,
     * aggregate assessment/feedback signals and the most common skill gaps.
     * Individual trainee detail is intentionally excluded.
     */
    public function sessionPrepContext(int $programId, int $viewerId, bool $isAdmin = false): ?array
    {
        $programService = new Program($this->conn);
        $program = $programService->getById($programId);
        if (!$program || !$programService->canEvaluate($programId, $viewerId, $isAdmin)) {
            return null;
        }

        $skills = [];
        try {
            foreach ($programService->getSkills($programId) as $skill) {
                $skills[] = (string) ($skill['name'] ?? '');
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::sessionPrepContext skills failed: ' . $e->getMessage());
        }

        $courses = [];
        try {
            foreach ($programService->getCourses($programId) as $course) {
                $courses[] = [
                    'title' => (string) ($course['title'] ?? ''),
                    'delivery_mode' => (string) ($course['delivery_mode'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::sessionPrepContext courses failed: ' . $e->getMessage());
        }

        $sessions = [];
        try {
            $stmt = $this->conn->prepare(
                "SELECT title, scheduled_at, platform, duration_minutes
                   FROM ld_video_conference
                  WHERE program_id = :program_id
                  ORDER BY scheduled_at ASC LIMIT 5"
            );
            $stmt->execute([':program_id' => $programId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $session) {
                $sessions[] = [
                    'title' => mb_substr((string) ($session['title'] ?? ''), 0, 160),
                    'scheduled_at' => $session['scheduled_at'] ?? null,
                    'platform' => (string) ($session['platform'] ?? ''),
                    'duration_minutes' => isset($session['duration_minutes']) && $session['duration_minutes'] !== null ? (int) $session['duration_minutes'] : null,
                ];
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::sessionPrepContext sessions failed: ' . $e->getMessage());
        }

        $participants = $programService->getParticipants($programId);
        $gapCounts = [];
        foreach (array_slice($participants, 0, self::MAX_PARTICIPANTS) as $participant) {
            foreach ($this->latestSkillGaps((int) ($participant['employee_id'] ?? 0)) as $gapName) {
                $gapCounts[$gapName] = ($gapCounts[$gapName] ?? 0) + 1;
            }
        }
        arsort($gapCounts);
        $topGaps = [];
        foreach (array_slice($gapCounts, 0, 5, true) as $gapName => $count) {
            $topGaps[] = ['skill' => $gapName, 'trainees' => $count];
        }

        $feedbackAverages = null;
        $feedbackSuppressed = null;
        try {
            $feedback = new ProgramFeedback($this->conn);
            if ($feedback->schemaReady()) {
                $feedbackSummary = $feedback->summary($programId, $isAdmin);
                $feedbackAverages = $feedbackSummary['averages'];
                $feedbackSuppressed = $feedbackSummary['suppressed'];
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::sessionPrepContext feedback failed: ' . $e->getMessage());
        }

        $observationGaps = [];
        try {
            $observations = new TrainingObservation($this->conn);
            if ($observations->schemaReady()) {
                foreach (array_slice($observations->listForProgram($programId, $viewerId, $isAdmin), 0, 5) as $observation) {
                    $gapText = $this->truncate((string) ($observation['gaps'] ?? ''), 300);
                    if ($gapText !== null) {
                        $observationGaps[] = $gapText;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::sessionPrepContext observations failed: ' . $e->getMessage());
        }

        return [
            'program' => [
                'title' => (string) ($program['title'] ?? ''),
                'description' => $this->truncate((string) ($program['description'] ?? ''), 500),
                'delivery_mode' => (string) ($program['delivery_mode'] ?? ''),
                'location' => $program['location'] ?? null,
                'starts_at' => $program['starts_at'] ?? null,
                'ends_at' => $program['ends_at'] ?? null,
                'skills' => array_values(array_filter($skills)),
                'courses' => $courses,
                'upcoming_sessions' => $sessions,
            ],
            'participant_count' => count($participants),
            'assessment_summary' => $programService->getAssessmentSummary($programId),
            'top_skill_gaps' => $topGaps,
            'feedback_averages' => $feedbackAverages,
            'feedback_suppressed_below_min_group' => $feedbackSuppressed,
            'recent_observation_gaps' => $observationGaps,
            'evidence_generated_at' => date('c'),
            'warnings' => [],
        ];
    }

    private function participantEntry(int $programId, array $participant, int $viewerId, bool $isAdmin): array
    {
        $employeeId = (int) ($participant['employee_id'] ?? 0);

        $entry = [
            'trainee' => $this->displayName((string) ($participant['full_name'] ?? '')),
            'department' => $participant['department_name'] ?? null,
            'position' => $participant['position_name'] ?? null,
            'participant_status' => (string) ($participant['participant_status'] ?? ''),
            'assessment' => null,
            'observations' => [],
            'reflections' => [],
            'engagement' => null,
            'skill_gaps' => [],
            'feedback_submitted' => null,
        ];

        if (!empty($participant['assessment_id'])) {
            $entry['assessment'] = [
                'attendance' => $participant['attendance'] ?? null,
                'knowledge_score' => isset($participant['knowledge_score']) && $participant['knowledge_score'] !== null ? (int) $participant['knowledge_score'] : null,
                'skills_score' => isset($participant['skills_score']) && $participant['skills_score'] !== null ? (int) $participant['skills_score'] : null,
                'participation_score' => isset($participant['participation_score']) && $participant['participation_score'] !== null ? (int) $participant['participation_score'] : null,
                'overall_score' => isset($participant['overall_score']) && $participant['overall_score'] !== null ? (float) $participant['overall_score'] : null,
                'result' => $participant['result'] ?? null,
                'feedback' => $this->truncate((string) ($participant['feedback'] ?? ''), 600),
                'recommendations' => $this->truncate((string) ($participant['recommendations'] ?? ''), 400),
                'assessed_by' => $this->displayName((string) ($participant['trainer_name'] ?? '')),
                'assessed_at' => $participant['assessed_at'] ?? null,
            ];
        }

        $entry['engagement'] = $this->latestEngagement($employeeId);
        $entry['skill_gaps'] = $this->latestSkillGaps($employeeId);

        try {
            $observations = new TrainingObservation($this->conn);
            if ($observations->schemaReady()) {
                foreach (array_slice($observations->listForProgram($programId, $viewerId, $isAdmin, $employeeId), 0, self::MAX_OBSERVATIONS_PER_TRAINEE) as $observation) {
                    $competencies = [];
                    foreach ($observation['competencies'] ?? [] as $competency) {
                        $competencies[] = [
                            'skill' => (string) ($competency['skill_name'] ?? ''),
                            'rating' => (string) ($competency['rating'] ?? ''),
                        ];
                    }
                    $entry['observations'][] = [
                        'observed_at' => $observation['observed_at'] ?? null,
                        'activity' => $this->truncate((string) ($observation['activity'] ?? ''), 160),
                        'strengths' => $this->truncate((string) ($observation['strengths'] ?? ''), 400),
                        'gaps' => $this->truncate((string) ($observation['gaps'] ?? ''), 400),
                        'follow_up_action' => $this->truncate((string) ($observation['follow_up_action'] ?? ''), 300),
                        'competencies' => $competencies,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::participantEntry observations failed: ' . $e->getMessage());
        }

        try {
            $feedback = new ProgramFeedback($this->conn);
            if ($feedback->schemaReady()) {
                $own = $feedback->getForParticipant($programId, $employeeId);
                $entry['feedback_submitted'] = $own ? ($own['status'] ?? null) : null;
                foreach (array_slice($feedback->reflectionsForProgram($programId, $employeeId), 0, 2) as $reflection) {
                    $entry['reflections'][] = [
                        'date' => $reflection['reflection_date'] ?? null,
                        'learned' => $this->truncate((string) ($reflection['learned'] ?? ''), 300),
                        'blockers' => $this->truncate((string) ($reflection['blockers'] ?? ''), 300),
                        'help_needed' => $this->truncate((string) ($reflection['help_needed'] ?? ''), 300),
                        'confidence_before' => isset($reflection['confidence_before']) && $reflection['confidence_before'] !== null ? (int) $reflection['confidence_before'] : null,
                        'confidence_after' => isset($reflection['confidence_after']) && $reflection['confidence_after'] !== null ? (int) $reflection['confidence_after'] : null,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::participantEntry feedback failed: ' . $e->getMessage());
        }

        return $entry;
    }

    private function latestEngagement(int $employeeId): ?array
    {
        try {
            $stmt = $this->conn->prepare(
                'SELECT risk_score, risk_factors, days_since_last_activity, avg_score, courses_in_progress
                   FROM ld_engagement_snapshot
                  WHERE learner_id = :learner_id
                  ORDER BY snapshot_date DESC LIMIT 1'
            );
            $stmt->execute([':learner_id' => $employeeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }

            $factors = [];
            $decoded = json_decode((string) ($row['risk_factors'] ?? ''), true);
            if (is_array($decoded)) {
                foreach ($decoded as $factor) {
                    if (is_string($factor) && $factor !== '') {
                        $factors[] = $this->truncate($factor, 120);
                    } elseif (is_array($factor)) {
                        $label = $factor['label'] ?? $factor['factor'] ?? $factor['name'] ?? null;
                        if (is_string($label) && $label !== '') {
                            $factors[] = $this->truncate($label, 120);
                        }
                    }
                }
            }

            return [
                'risk_score' => isset($row['risk_score']) && $row['risk_score'] !== null ? (float) $row['risk_score'] : null,
                'risk_factors' => array_slice($factors, 0, 5),
                'days_since_last_activity' => isset($row['days_since_last_activity']) && $row['days_since_last_activity'] !== null ? (int) $row['days_since_last_activity'] : null,
                'average_score' => isset($row['avg_score']) && $row['avg_score'] !== null ? (float) $row['avg_score'] : null,
                'courses_in_progress' => isset($row['courses_in_progress']) ? (int) $row['courses_in_progress'] : null,
            ];
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::latestEngagement failed: ' . $e->getMessage());
            return null;
        }
    }

    private function latestSkillGaps(int $employeeId): array
    {
        try {
            $stmt = $this->conn->prepare(
                'SELECT gap_skills, gap_count, snapshot_date
                   FROM ld_skill_snapshot
                  WHERE learner_id = :learner_id
                  ORDER BY snapshot_date DESC LIMIT 1'
            );
            $stmt->execute([':learner_id' => $employeeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return [];
            }

            $names = [];
            $decoded = json_decode((string) ($row['gap_skills'] ?? ''), true);
            if (is_array($decoded)) {
                foreach ($decoded as $gap) {
                    if (is_string($gap) && $gap !== '') {
                        $names[] = $gap;
                    } elseif (is_array($gap)) {
                        $name = $gap['name'] ?? $gap['skill_name'] ?? $gap['skill'] ?? null;
                        if (is_string($name) && $name !== '') {
                            $names[] = $name;
                        }
                    }
                }
            }

            return array_slice($names, 0, 10);
        } catch (Throwable $e) {
            error_log('TrainerAIAssistantContext::latestSkillGaps failed: ' . $e->getMessage());
            return [];
        }
    }

    /** "Juan Dela Cruz" -> "Juan D." (bounded identifier for provider payloads). */
    private function displayName(string $fullName): string
    {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        $parts = array_values(array_filter($parts, static fn($part) => $part !== ''));
        if (!$parts) {
            return 'Trainee';
        }
        if (count($parts) === 1) {
            return $parts[0];
        }
        return $parts[0] . ' ' . mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1)) . '.';
    }

    private function truncate(string $value, int $max): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) . '…' : $value;
    }
}
