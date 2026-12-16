USE talent_hub2;

INSERT IGNORE INTO roles (name) VALUES
('admin'), ('recruiter'), ('candidate');

INSERT IGNORE INTO categories (name, description) VALUES
('Software Development', 'Engineering and IT roles'),
('Marketing', 'Marketing and communication roles'),
('Sales', 'Sales and business development roles'),
('HR', 'Human resources roles'),
('Finance', 'Finance and accounting roles'),
('Design', 'Product and graphic design roles');

INSERT IGNORE INTO tags (name) VALUES
('PHP'), ('JavaScript'), ('MySQL'), ('Remote'), ('Full-time'),
('Senior'), ('Junior'), ('React'), ('Laravel'), ('Python');

-- Demo accounts, password for all of them: pass
-- Change these passwords before any real deployment.
INSERT IGNORE INTO users (id, name, email, password, role_name, headline, skills, salary_expectation) VALUES
(1, 'Admin User', 'admin@talenthub.com', '$2y$12$ocENNKMN1NrnexaRDL3huecXv04oifjQFoY3HUy.K8NiIkGMM5hTm', 'admin', NULL, NULL, NULL),
(2, 'John Recruiter', 'john@techcorp.com', '$2y$12$ocENNKMN1NrnexaRDL3huecXv04oifjQFoY3HUy.K8NiIkGMM5hTm', 'recruiter', NULL, NULL, NULL),
(3, 'Jane Doe', 'jane.candidate@email.com', '$2y$12$ocENNKMN1NrnexaRDL3huecXv04oifjQFoY3HUy.K8NiIkGMM5hTm', 'candidate', 'PHP developer', 'PHP, MySQL, Laravel', 60000),
(4, 'Bob Smith', 'bob.smith@email.com', '$2y$12$ocENNKMN1NrnexaRDL3huecXv04oifjQFoY3HUy.K8NiIkGMM5hTm', 'candidate', 'Frontend developer', 'JavaScript, React', 50000);

INSERT IGNORE INTO recruiters (id, company_name) VALUES
(2, 'TechCorp Solutions');

INSERT IGNORE INTO job_offers (id, title, description, salary, category_name, recruiter_id) VALUES
(1, 'Senior PHP Developer', 'Looking for an experienced PHP developer with Laravel experience to build and maintain our recruitment platform APIs.', 65000.00, 'Software Development', 2),
(2, 'Frontend React Developer', 'Build modern UIs with React and TypeScript for candidate and recruiter dashboards.', 55000.00, 'Software Development', 2),
(3, 'Marketing Manager', 'Lead marketing campaigns and strategy for a growing recruitment platform.', 70000.00, 'Marketing', 2);

INSERT IGNORE INTO job_offer_tags (tag_name, job_offer_id) VALUES
('PHP', 1), ('Laravel', 1), ('Remote', 1),
('React', 2), ('Full-time', 2), ('Senior', 2);

-- Seeded applications carry no CV file; candidates upload one when applying.
INSERT IGNORE INTO applications (id, cv_id, cover_letter, status, user_id, job_offer_id) VALUES
(1, NULL, 'I have five years of PHP and Laravel experience and would love to join your team.', 'pending', 3, 1),
(2, NULL, 'Frontend developer specialised in React, available immediately.', 'accepted', 4, 2);
