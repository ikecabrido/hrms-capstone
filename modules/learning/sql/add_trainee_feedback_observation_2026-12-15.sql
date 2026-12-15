-- ============================================================================
-- Trainee -> trainer feedback, structured observation & trainee reflection
-- Generated: 2026-12-15
-- Apply: Admin > Moderation > Export LD Database > Step 1 "Apply table
--        structure" (auto-confirm destructive changes), or mysql CLI.
--        Take a full backup (Export LD Database > Full backup) FIRST.
-- Safe to re-run: CREATE TABLE IF NOT EXISTS + INSERT IGNORE seeds.
-- ============================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

-- ----------------------------------------------------------------------------
-- 1. Trainee feedback about a training program (one response per trainee)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ld_program_feedback` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `program_id` int(10) unsigned NOT NULL,
  `employee_id` int(11) NOT NULL,
  `trainer_effectiveness` tinyint(3) unsigned DEFAULT NULL,
  `content_quality` tinyint(3) unsigned DEFAULT NULL,
  `materials_quality` tinyint(3) unsigned DEFAULT NULL,
  `pace_and_organization` tinyint(3) unsigned DEFAULT NULL,
  `overall_satisfaction` tinyint(3) unsigned DEFAULT NULL,
  `would_recommend` tinyint(1) DEFAULT NULL,
  `what_worked` text DEFAULT NULL,
  `what_to_improve` text DEFAULT NULL,
  `additional_comments` text DEFAULT NULL,
  `status` enum('draft','submitted') NOT NULL DEFAULT 'draft',
  `submitted_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_program_feedback` (`program_id`,`employee_id`),
  KEY `idx_pfb_program_status` (`program_id`,`status`),
  CONSTRAINT `fk_pfb_program` FOREIGN KEY (`program_id`) REFERENCES `ld_program` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pfb_employee` FOREIGN KEY (`employee_id`) REFERENCES `em_employees` (`employee_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Optional per-trainer scores (one row per assigned trainer rated by a trainee)
CREATE TABLE IF NOT EXISTS `ld_program_feedback_trainer_score` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `feedback_id` int(10) unsigned NOT NULL,
  `trainer_id` int(11) NOT NULL,
  `score` tinyint(3) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pfb_trainer_score` (`feedback_id`,`trainer_id`),
  KEY `idx_pfbt_trainer` (`trainer_id`),
  CONSTRAINT `fk_pfbt_feedback` FOREIGN KEY (`feedback_id`) REFERENCES `ld_program_feedback` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pfbt_trainer` FOREIGN KEY (`trainer_id`) REFERENCES `em_employees` (`employee_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Custom feedback questions (program_id NULL = default template for all programs)
CREATE TABLE IF NOT EXISTS `ld_feedback_question` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `program_id` int(10) unsigned DEFAULT NULL,
  `question_key` varchar(60) NOT NULL,
  `category` varchar(40) NOT NULL DEFAULT 'general',
  `question_type` enum('likert_1_5','yes_no','text','choice') NOT NULL DEFAULT 'likert_1_5',
  `question_text` varchar(500) NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('active','archived') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_fbq_program` (`program_id`,`status`,`sort_order`),
  CONSTRAINT `fk_fbq_program` FOREIGN KEY (`program_id`) REFERENCES `ld_program` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `ld_program_feedback_answer` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `feedback_id` int(10) unsigned NOT NULL,
  `question_id` int(10) unsigned NOT NULL,
  `rating_value` tinyint(3) unsigned DEFAULT NULL,
  `text_value` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pfba_feedback_question` (`feedback_id`,`question_id`),
  CONSTRAINT `fk_pfba_feedback` FOREIGN KEY (`feedback_id`) REFERENCES `ld_program_feedback` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pfba_question` FOREIGN KEY (`question_id`) REFERENCES `ld_feedback_question` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Default template questions (used when a program has no questions of its own)
INSERT IGNORE INTO `ld_feedback_question`
  (`id`, `program_id`, `question_key`, `category`, `question_type`, `question_text`, `is_required`, `sort_order`)
VALUES
  (1, NULL, 'most_valuable_part', 'content', 'text', 'What was the most valuable part of this training?', 0, 10),
  (2, NULL, 'biggest_barrier', 'application', 'text', 'What is the biggest barrier to applying what you learned?', 0, 20),
  (3, NULL, 'follow_up_topic', 'application', 'text', 'Suggest a follow-up topic or coaching session you would like.', 0, 30);

-- ----------------------------------------------------------------------------
-- 2. Structured observation: trainer observes a trainee during training
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ld_training_observation` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `program_id` int(10) unsigned NOT NULL,
  `employee_id` int(11) NOT NULL,
  `trainer_id` int(11) NOT NULL,
  `session_id` int(10) unsigned DEFAULT NULL,
  `observed_at` datetime NOT NULL,
  `activity` varchar(255) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `strengths` text DEFAULT NULL,
  `gaps` text DEFAULT NULL,
  `follow_up_action` text DEFAULT NULL,
  `visibility` enum('trainer_only','shared_with_trainee') NOT NULL DEFAULT 'trainer_only',
  `status` enum('draft','shared') NOT NULL DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_obs_program_trainee` (`program_id`,`employee_id`,`observed_at`),
  KEY `idx_obs_trainer` (`trainer_id`),
  KEY `idx_obs_session` (`session_id`),
  CONSTRAINT `fk_obs_program` FOREIGN KEY (`program_id`) REFERENCES `ld_program` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_obs_employee` FOREIGN KEY (`employee_id`) REFERENCES `em_employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_obs_trainer` FOREIGN KEY (`trainer_id`) REFERENCES `em_employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_obs_session` FOREIGN KEY (`session_id`) REFERENCES `ld_video_conference` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `ld_observation_competency` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `observation_id` int(10) unsigned NOT NULL,
  `skill_id` int(10) unsigned NOT NULL,
  `rating` enum('not_yet','developing','competent','strong') NOT NULL,
  `evidence` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_obs_competency` (`observation_id`,`skill_id`),
  CONSTRAINT `fk_obsc_observation` FOREIGN KEY (`observation_id`) REFERENCES `ld_training_observation` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_obsc_skill` FOREIGN KEY (`skill_id`) REFERENCES `ld_skill` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------------------------------------------------------
-- 3. Trainee self-reflection (visible to the program's trainers)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ld_trainee_reflection` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `program_id` int(10) unsigned NOT NULL,
  `employee_id` int(11) NOT NULL,
  `session_id` int(10) unsigned DEFAULT NULL,
  `reflection_date` date NOT NULL,
  `learned` text DEFAULT NULL,
  `blockers` text DEFAULT NULL,
  `help_needed` text DEFAULT NULL,
  `confidence_before` tinyint(3) unsigned DEFAULT NULL,
  `confidence_after` tinyint(3) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_refl_program_employee` (`program_id`,`employee_id`,`reflection_date`),
  CONSTRAINT `fk_refl_program` FOREIGN KEY (`program_id`) REFERENCES `ld_program` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_refl_employee` FOREIGN KEY (`employee_id`) REFERENCES `em_employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_refl_session` FOREIGN KEY (`session_id`) REFERENCES `ld_video_conference` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS=1;
