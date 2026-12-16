-- Talent HUB schema (MySQL). Safe to re-run on an existing database.
CREATE DATABASE IF NOT EXISTS talent_hub2;
USE talent_hub2;

CREATE TABLE IF NOT EXISTS `roles` (
    `name` enum('admin', 'recruiter', 'candidate') PRIMARY KEY
);

CREATE TABLE IF NOT EXISTS `users` (
    `id` int PRIMARY KEY AUTO_INCREMENT,
    `name` varchar(50) NOT NULL,
    `email` varchar(150) UNIQUE NOT NULL,
    `password` varchar(255) NOT NULL,
    -- Candidate profile fields (headline/skills feed job recommendations)
    `headline` varchar(150) NULL,
    `skills` varchar(500) NULL,
    `salary_expectation` decimal(10, 2) NULL,
    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
    `role_name` enum('admin', 'recruiter', 'candidate') NOT NULL,
    FOREIGN KEY (`role_name`) REFERENCES `roles` (`name`)
);

CREATE TABLE IF NOT EXISTS `recruiters` (
    `id` int PRIMARY KEY,
    `company_name` varchar(150) NOT NULL,
    FOREIGN KEY (`id`) REFERENCES `users` (`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `categories` (
    `name` varchar(100) PRIMARY KEY,
    `description` varchar(255) NULL
);

CREATE TABLE IF NOT EXISTS `tags` (
    `name` varchar(100) PRIMARY KEY
);

CREATE TABLE IF NOT EXISTS `job_offers` (
    `id` int PRIMARY KEY AUTO_INCREMENT,
    `title` varchar(150) NOT NULL,
    `description` text NOT NULL,
    `salary` decimal(10, 2),
    `is_archived` boolean DEFAULT false,
    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
    `category_name` varchar(100) NOT NULL,
    `recruiter_id` int NOT NULL,
    FOREIGN KEY (`category_name`) REFERENCES `categories` (`name`)
        ON UPDATE CASCADE,
    FOREIGN KEY (`recruiter_id`) REFERENCES `recruiters` (`id`) ON DELETE CASCADE,
    INDEX `idx_jobs_category` (`category_name`),
    INDEX `idx_jobs_recruiter` (`recruiter_id`),
    INDEX `idx_jobs_archived` (`is_archived`)
);

CREATE TABLE IF NOT EXISTS `cvs` (
    `id` int PRIMARY KEY AUTO_INCREMENT,
    `user_id` int NULL,
    `path` varchar(500),
    `filename` varchar(255),
    `uploaded_at` datetime DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `applications` (
    `id` int PRIMARY KEY AUTO_INCREMENT,
    `cv_id` int,
    `cover_letter` text NULL,
    `status` enum('pending', 'accepted', 'rejected') DEFAULT 'pending',
    `user_id` int NOT NULL,
    `job_offer_id` int NOT NULL,
    `applied_at` datetime DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_application` (`user_id`, `job_offer_id`),
    FOREIGN KEY (`cv_id`) REFERENCES `cvs` (`id`) ON DELETE SET NULL,
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    FOREIGN KEY (`job_offer_id`) REFERENCES `job_offers` (`id`) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS `job_offer_tags` (
    `id` int PRIMARY KEY AUTO_INCREMENT,
    `tag_name` varchar(100) NOT NULL,
    `job_offer_id` int NOT NULL,
    UNIQUE KEY `uniq_job_tag` (`job_offer_id`, `tag_name`),
    FOREIGN KEY (`tag_name`) REFERENCES `tags` (`name`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (`job_offer_id`) REFERENCES `job_offers` (`id`) ON DELETE CASCADE
);
