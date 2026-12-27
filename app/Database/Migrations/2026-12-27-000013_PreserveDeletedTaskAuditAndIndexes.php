<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class PreserveDeletedTaskAuditAndIndexes extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE `task_logs` DROP FOREIGN KEY `fk_task_logs_task`');
        $this->db->query('ALTER TABLE `task_logs` MODIFY COLUMN `task_id` INT(10) UNSIGNED NULL');
        $this->db->query("ALTER TABLE `task_logs` MODIFY COLUMN `action` ENUM('created', 'updated', 'approved', 'revision', 'deleted') NOT NULL");
        $this->db->query('ALTER TABLE `task_logs` ADD COLUMN `task_owner_id` INT(10) UNSIGNED NULL AFTER `task_id`, ADD COLUMN `task_title` VARCHAR(150) NULL AFTER `task_owner_id`');
        $this->db->query('UPDATE `task_logs` l JOIN `tasks` t ON t.id = l.task_id SET l.task_owner_id = t.user_id, l.task_title = t.title WHERE l.task_owner_id IS NULL');
        $this->db->query('ALTER TABLE `task_logs` ADD CONSTRAINT `fk_task_logs_task` FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON UPDATE CASCADE ON DELETE SET NULL');
        $this->db->query('ALTER TABLE `task_logs` ADD CONSTRAINT `fk_task_logs_owner` FOREIGN KEY (`task_owner_id`) REFERENCES `users`(`id`) ON UPDATE CASCADE ON DELETE SET NULL');
        $this->db->query('ALTER TABLE `task_logs` ADD INDEX `idx_task_logs_owner_created` (`task_owner_id`, `created_at`), ADD INDEX `idx_task_logs_created_id` (`created_at`, `id`)');
        $this->db->query('ALTER TABLE `attendance_logs` ADD INDEX `idx_attendance_logs_created_id` (`created_at`, `id`)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE `attendance_logs` DROP INDEX `idx_attendance_logs_created_id`');
        $this->db->query('ALTER TABLE `task_logs` DROP INDEX `idx_task_logs_owner_created`, DROP INDEX `idx_task_logs_created_id`');
        $this->db->query('ALTER TABLE `task_logs` DROP FOREIGN KEY `fk_task_logs_owner`, DROP FOREIGN KEY `fk_task_logs_task`');
        $this->db->query('ALTER TABLE `task_logs` DROP COLUMN `task_owner_id`, DROP COLUMN `task_title`');
        $this->db->query("DELETE FROM `task_logs` WHERE `task_id` IS NULL OR `action` = 'deleted'");
        $this->db->query('ALTER TABLE `task_logs` MODIFY COLUMN `task_id` INT(10) UNSIGNED NOT NULL');
        $this->db->query("ALTER TABLE `task_logs` MODIFY COLUMN `action` ENUM('created', 'updated', 'approved', 'revision') NOT NULL");
        $this->db->query('ALTER TABLE `task_logs` ADD CONSTRAINT `fk_task_logs_task` FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON UPDATE CASCADE ON DELETE CASCADE');

        if (! $this->db->tableExists('task_logs')) {
            throw new RuntimeException('Rollback migration failed: task_logs table missing.');
        }
    }
}
