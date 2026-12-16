-- ============================================================================
-- Quiz exam integrity: persisted exam events, written answers + grading,
-- pending-review sessions, parameterized question tokens.
-- Generated: 2026-12-15
-- Apply ONCE via Admin > Moderation > Export LD Database > Step 1
-- "Apply table structure" (confirm destructive changes), or mysql CLI.
-- Take a full backup FIRST. ALTERs are not re-runnable.
-- Parameter tokens (authored in question/option text, generated per session):
--   {n} {n2}        integer 2..99 (same name = same value within a question)
--   {n:10:99}       integer in explicit range
--   {d:1.5:9.5}     one-decimal value in explicit range
-- ============================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

-- Persisted exam-mode events (strikes survive page reloads; server-counted)
CREATE TABLE IF NOT EXISTS `ld_quiz_exam_event` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `quiz_session_id` int(10) unsigned NOT NULL,
  `learner_id` int(10) unsigned NOT NULL,
  `event_type` varchar(40) NOT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_exam_event_session` (`quiz_session_id`,`created_at`),
  KEY `idx_exam_event_learner` (`learner_id`,`created_at`),
  CONSTRAINT `fk_exam_event_session` FOREIGN KEY (`quiz_session_id`) REFERENCES `ld_quiz_session` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Written (free-text) quiz questions
ALTER TABLE `ld_quiz_question`
  MODIFY `question_type` enum('single_choice','multiple_choice','true_false','short_answer','long_answer') NOT NULL DEFAULT 'single_choice';

-- Sessions with ungraded written answers wait in pending_review
ALTER TABLE `ld_quiz_session`
  MODIFY `status` enum('in_progress','submitted','expired','pending_review') NOT NULL DEFAULT 'in_progress';

-- Written answer text + trainer grading
ALTER TABLE `ld_quiz_session_answer`
  ADD COLUMN `text_answer` text DEFAULT NULL AFTER `selected_option_id`,
  ADD COLUMN `grade_pct` decimal(5,2) DEFAULT NULL,
  ADD COLUMN `grader_id` int(11) DEFAULT NULL,
  ADD COLUMN `grader_comment` text DEFAULT NULL,
  ADD COLUMN `graded_at` datetime DEFAULT NULL;

SET FOREIGN_KEY_CHECKS=1;
