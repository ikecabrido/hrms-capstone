-- Add AUTO_INCREMENT to legacy ld_* tables whose `id` primary key was created
-- without it. Application code that inserts rows must supply `id` explicitly on
-- these tables until this migration is applied; after applying, new rows may
-- omit `id` and the server will assign it.
--
-- Safe to apply once. Not re-runnable (matches existing custom-migration
-- convention). Backward compatible: existing inserts that supply `id` keep
-- working; only newly-omitted `id` values are server-assigned.
SET FOREIGN_KEY_CHECKS=0;

ALTER TABLE `ld_rating` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_skill` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_grade` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_note` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_message` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_notification` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_module_skill` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_prerequisite` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_request` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_report` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ld_video_conference` MODIFY COLUMN `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

SET FOREIGN_KEY_CHECKS=1;
