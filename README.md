# 💼 Talent HUB — Recruitment Platform (MVC PHP From Scratch)

A multi-role recruitment platform connecting **candidates**, **recruiters**, and **administrators**, built with a hand-written PHP MVC stack — no framework. Visitors browse and search job offers; candidates build a profile with a CV and apply; recruiters publish offers and manage applications through pending / accepted / rejected; admins manage categories, tags, and offers with platform statistics.

---

## 📋 Table of Contents

-   [Overview](#overview)
-   [Key Features](#key-features)
-   [Technologies Used](#technologies-used)
-   [Project Structure](#project-structure)
-   [Routes](#routes)
-   [Installation](#installation)
-   [Tests](#tests)
-   [Performance Criteria](#performance-criteria)
-   [Implemented User Stories](#implemented-user-stories)
-   [Known Limitations](#known-limitations)
-   [Authors](#authors)
-   [Acknowledgments](#acknowledgments)
-   [License](#license)

---

## <div id="overview">🎯 Overview</div>

Talent HUB extends the earlier SAMVC authentication foundation into a complete job-board application, keeping the same discipline: own router (with route parameters and middleware), controllers, services, repositories over PDO, and Twig views. It was a collective training project (group brief, January 2026), later finished end-to-end so every flow below actually runs.

**Main objectives:**

-   Public job catalogue with keyword / category / tag search (dynamic, AJAX-refreshed, with a no-JS fallback).
-   Candidate profiles (headline, skills, salary expectation, private CV) and one-click applications reusing the profile CV.
-   Recruiter back office: offer CRUD with categories + tags, soft-delete (archive/restore), application review with CV download and status management.
-   Admin back office: category/tag CRUD, offer archive/restore, and statistics (offers per category, popular tags, active recruiters).
-   Security from scratch: hashed passwords, hardened sessions, CSRF on every POST, role middleware, ownership checks, private CV storage.

Design diagrams: [use cases](assets/TalentHub-UC.png) · [class diagram](assets/talentHub-class.png) · [ERD](assets/talentHub-erd.png)

---

## <div id="key-features">🛠 Key Features</div>

**1. Authentication & Roles**

-   Register as candidate or recruiter (company name required for recruiters); admin is seeded.
-   `password_hash()` / `password_verify()`, session id regenerated on login, HttpOnly + SameSite session cookie, POST-only logout.
-   Middleware chain per route (`AuthMiddleware`, `GuestMiddleware`, `RoleMiddleware`): guests are redirected to login, wrong roles get HTTP 403.
-   CSRF token on every form, verified centrally in the router; flash messages after each redirect.

**2. Public Catalogue & Search**

-   All active (non-archived) offers with company, category, salary, and tags; offer detail page.
-   Filters by keyword (title/description), category, and tags — combined, and refreshed dynamically via AJAX (`GET /jobs?format=json`) while the plain form keeps working without JavaScript.

**3. Candidate Space**

-   Dashboard with application counts by status and **recommended offers** matched on profile skills (tags) and salary expectation.
-   Profile: name, email, headline, skills, salary expectation, password change.
-   CV upload (PDF/DOC/DOCX, 5 MB, mime-checked) stored **privately** in `storage/cvs/`, never under `public/`.
-   Apply with a cover letter (≥ 50 characters) and either a fresh CV upload or the profile CV; duplicate applications are blocked in the UI, the service, and a database unique key.
-   Track applications and their status; withdraw while still pending; download your own CV.

**4. Recruiter Space**

-   Dashboard with real statistics (total/active offers, applications, pending review).
-   Offer CRUD: title, description, optional salary, category, tags — with validation and ownership checks on every action.
-   Archive (soft delete) and restore offers; archived offers disappear from the public catalogue.
-   Applications per offer and across all offers: candidate profile, cover letter, CV download, and status management (accept / reject / back to pending). Another recruiter's applications and CVs are unreachable.

**5. Admin Space**

-   Dashboard statistics: users, candidates, recruiters (and how many are active), active/archived offers, offers per category, popular tags.
-   Category and tag CRUD (rename cascades to offers/pivot rows; a category that still has offers cannot be deleted).
-   Archive/restore any offer.

---

## <div id="technologies-used">💻 Technologies Used</div>

-   **PHP 8.1+** (OOP, enums): hand-written MVC, no framework, no external auth package
-   **PDO + MySQL**: prepared statements, foreign keys with cascade rules, unique constraints
-   **Repository + Service layers**: `BaseRepository` with typed bindings, business rules in services
-   **Twig 3**: templates with auto-escaping
-   **Tailwind CSS** (CDN) + vanilla JavaScript for the dynamic search
-   **vlucas/phpdotenv**: `.env` configuration; **Composer** PSR-4 autoloading

---

## <div id="project-structure">📁 Project Structure</div>

```
📦 talentHub-Collectif
├── assets/                  # UC / class / ERD diagrams
├── public/
│   ├── .htaccess            # Apache rewrite to the front controller
│   └── index.php            # Single entry point, all route declarations
├── sql/
│   ├── ddl.sql              # Schema (re-runnable)
│   └── dml.sql              # Roles, categories, tags, demo data (re-runnable)
├── src/
│   ├── Controllers/         # Auth, Profile, Job, Application, Category, Tag, dashboards
│   ├── Services/            # Auth, Job, Application, CV, Category, Tag, Recruiter
│   ├── Repositories/        # BaseRepository + one repository per aggregate
│   ├── Models/              # User, Recruiter, Job, Application, CV, Category, Tag, Role
│   ├── Middleware/          # Auth / Guest / Role
│   ├── Core/                # Router (params + CSRF), Database (PDO), Csrf
│   ├── Views/               # Twig: jobs, candidate, recruiter, admin, profile, auth
│   ├── enumTypes/           # RoleName enum
│   └── View.php             # Twig rendering + flash messages
├── storage/cvs/             # Private CV uploads (git-ignored, served via authorized route)
├── tests/
│   └── integration.php      # End-to-end HTTP test suite (SQLite)
├── bootstrap.php            # Autoload + error logging
├── .env.example
└── composer.json
```

---

## <div id="routes">🖥 Routes</div>

| Method | Path                                              | Access    | Description                                  |
| ------ | ------------------------------------------------- | --------- | -------------------------------------------- |
| GET    | `/` , `/jobs`                                     | public    | Catalogue + search/filters (`?q=&category=&tags[]=`; `&format=json` for AJAX) |
| GET    | `/jobs/{id}`                                      | public    | Offer detail                                 |
| GET/POST | `/register` , `/login`                          | guest     | Registration / login                         |
| POST   | `/logout`                                         | logged in | Logout                                       |
| GET/POST | `/profile` , POST `/profile/password`           | logged in | Profile + password change                    |
| POST   | `/profile/cv` , `/profile/cv/{id}/delete`         | candidate | Upload / delete profile CV                   |
| GET    | `/candidate/dashboard`                            | candidate | Counts + recommended offers                  |
| GET/POST | `/jobs/{id}/apply`                              | candidate | Apply (cover letter + CV)                    |
| GET    | `/candidate/applications`                         | candidate | My applications + statuses                   |
| POST   | `/candidate/applications/{id}/withdraw`           | candidate | Withdraw a pending application               |
| GET    | `/recruiter/dashboard`                            | recruiter | Statistics                                   |
| GET    | `/recruiter/jobs` , `/recruiter/jobs/create`      | recruiter | My offers / publish form                     |
| POST   | `/recruiter/jobs`                                 | recruiter | Create offer                                 |
| GET    | `/recruiter/jobs/{id}/edit`                       | recruiter | Edit form (own offers only)                  |
| POST   | `/recruiter/jobs/{id}`                            | recruiter | Update offer                                 |
| POST   | `/recruiter/jobs/{id}/archive` · `/restore`       | recruiter | Soft-delete / restore own offer              |
| GET    | `/recruiter/applications`                         | recruiter | All received applications                    |
| GET    | `/recruiter/jobs/{id}/applications`               | recruiter | Applications for one offer                   |
| GET    | `/recruiter/applications/{id}`                     | recruiter | Application detail + cover letter            |
| POST   | `/recruiter/applications/{id}/accept` · `/reject` · `/pending` | recruiter | Status management              |
| GET    | `/applications/{id}/cv`                           | owner     | CV download (owning recruiter or candidate)  |
| GET    | `/admin/dashboard`                                | admin     | Platform statistics                          |
| GET    | `/admin/jobs`                                     | admin     | All offers                                   |
| POST   | `/admin/jobs/{id}/archive` · `/restore`           | admin     | Archive / restore any offer                  |
| GET/POST | `/admin/categories` (+ `/{name}/edit`, `/{name}`, `/{name}/delete`) | admin | Category CRUD     |
| GET/POST | `/admin/tags` (+ `/{name}/edit`, `/{name}`, `/{name}/delete`)       | admin | Tag CRUD          |

---

## <div id="installation">📥 Installation</div>

**Requirements:**

-   PHP 8.1 or newer with `pdo_mysql` and `fileinfo` extensions
-   MySQL 8 (or MariaDB 10.4+)
-   Composer

**Steps:**

1. Clone the repository and install dependencies
    ```bash
    git clone https://github.com/Sami-Regragui-Work/talentHub-Collectif.git
    cd talentHub-Collectif
    composer install
    ```
2. Create the database and seed it (both scripts are safe to re-run)
    ```bash
    mysql -u root -p < sql/ddl.sql
    mysql -u root -p < sql/dml.sql
    ```
3. Configure the environment
    ```bash
    cp .env.example .env
    ```
    Then edit `.env` with your MySQL credentials:
    ```ini
    DB_HOST=127.0.0.1
    DB_PORT=3306
    DB_USER=root
    DB_PASS=your-password
    DB_NAME=talent_hub2
    ```
4. Make sure CV uploads can be written (created automatically on first upload, but the parent must be writable by the web server):
    ```bash
    mkdir -p storage/cvs
    ```
5. Run the development server (document root must be `public/`)
    ```bash
    php -S localhost:8000 -t public
    ```
6. Open <http://localhost:8000> — the public catalogue. Demo accounts (password `pass` for all):
    -   Admin: `admin@talenthub.com`
    -   Recruiter: `john@techcorp.com` (TechCorp Solutions, owns the seeded offers)
    -   Candidates: `jane.candidate@email.com`, `bob.smith@email.com`
    -   ⚠️ Demo credentials only: change these passwords before any real deployment. Seeded applications intentionally carry no CV file — apply as a candidate to see the full CV flow.

**Apache:** point the virtual host document root at `public/` (the bundled `.htaccess` files handle rewriting and block access to `.env`, SQL, logs, and source files).

---

## <div id="tests">🧪 Tests</div>

An end-to-end integration suite boots the app on a throwaway SQLite database with the PHP built-in server and drives the real HTTP flows — recruiter registration/company rule, offer creation, public search/filters/JSON, candidate profile + CV upload (including a fake-PDF mime rejection), application + duplicate prevention, recruiter review/CV download/status changes, cross-recruiter isolation, withdraw rules, archive/restore, and admin category/tag/offer management:

```bash
php tests/integration.php
# ALL 51 CHECKS PASSED
```

No MySQL is needed for the tests (the app accepts a `DB_DSN` override, used only by the test harness). CV files uploaded by the test run are cleaned up afterwards.

---

## <div id="performance-criteria">⚙️ Performance Criteria</div>

-   Passwords hashed, sessions hardened, every POST CSRF-protected
-   Authorization in middleware **and** ownership checks in controllers (offers, applications, CVs)
-   Prepared statements everywhere; dynamic column names whitelisted in the base repository
-   CVs validated by extension **and** mime type, stored privately with random names, served only through an authorized route with a path-traversal guard
-   Database-level integrity: foreign keys, `UNIQUE(user_id, job_offer_id)` against duplicate applications, `UNIQUE(job_offer_id, tag_name)` on the pivot
-   Archived offers are soft-deleted (restorable), never lost

---

## <div id="implemented-user-stories">✅ Implemented User Stories</div>

**Visitor / candidate:**

-   Browse offers, open a detail page, search by keyword, filter by category and tags (dynamically).
-   Register, maintain a profile (headline, skills, salary expectation), upload a CV.
-   Apply with a cover letter + CV, follow the status, withdraw while pending, get skill/salary-based recommendations.

**Recruiter:**

-   Register with a company, publish/edit/archive/restore offers with categories and tags.
-   Review applications per offer or globally, read cover letters, download CVs, accept/reject/reset to pending.
-   See dashboard statistics (offers, applications, pending review).

**Admin:**

-   Manage categories and tags (create/rename/delete with integrity rules).
-   Archive/restore any offer; see platform statistics (offers per category, popular tags, active recruiters).

---

## <div id="known-limitations">⚠️ Known Limitations</div>

Honest gaps, by design or by scope of the original brief:

-   No email notifications, email verification, or password reset by email; no login rate limiting.
-   Recommendations are a simple skills/salary match, not a ranking engine; no pagination on long lists.
-   Categories and tags are deleted permanently (guarded: a category with offers cannot be deleted); only offers have soft delete.
-   Salary is a single optional number with no currency or range; no company logo/images upload.
-   Tailwind is loaded from the CDN, so the UI needs internet access and is not production-optimized.
-   Demo accounts share the password `pass` and seeded applications have no CV file — both must be replaced before any real deployment.

---

## <div id="authors">👤 Authors</div>

Collective project by Sami Regragui and teammates during the YouCode full-stack training (Talent HUB group brief, January 2026), on top of the SAMVC authentication foundation.

---

## <div id="acknowledgments">🙏 Acknowledgments</div>

-   YouCode / Simplon training team for the brief and supervision
-   Twig and phpdotenv maintainers

---

## <div id="license">📄 License</div>

Educational and open for internal/professional/commercial adaptation with this README attached.

---

**Tech stack:** PHP 8.1+ | Hand-written MVC | PDO/MySQL | Twig | Tailwind CSS | Vanilla JS (AJAX search)
**Goal:** A complete candidate/recruiter/admin recruitment platform — catalogue, search, profiles, CVs, applications, and status management — without any framework.
