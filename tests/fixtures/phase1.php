<?php

return [
    'employees' => [
        101 => ['employee_id' => 101, 'name' => 'Assigned Instructor', 'employment_status' => 'Active'],
        202 => ['employee_id' => 202, 'name' => 'Assigned Learner', 'employment_status' => 'Active'],
        303 => ['employee_id' => 303, 'name' => 'Out-of-Scope Learner', 'employment_status' => 'Active'],
    ],
    'assignments' => [
        ['instructor_id' => 101, 'learner_id' => 202, 'course_id' => 501, 'status' => 'active'],
    ],
    'skills' => [
        601 => ['skill_id' => 601, 'name' => 'PHP', 'status' => 'active'],
        602 => ['skill_id' => 602, 'name' => 'Archived Skill', 'status' => 'archived'],
    ],
    'courses' => [
        501 => ['course_id' => 501, 'title' => 'PHP Foundations', 'status' => 'published', 'instructor_id' => 101],
        502 => ['course_id' => 502, 'title' => 'Archived Course', 'status' => 'archived', 'instructor_id' => 101],
    ],
    'evidence' => [
        'live' => ['source' => 'live', 'as_of' => '2026-11-26', 'freshness' => 'current', 'coverage' => 'complete'],
        'snapshot_recent' => ['source' => 'snapshot', 'as_of' => '2026-11-20', 'freshness' => 'current', 'coverage' => 'limited'],
        'snapshot_stale' => ['source' => 'snapshot', 'as_of' => '2026-10-01', 'freshness' => 'stale', 'coverage' => 'limited'],
    ],
];
