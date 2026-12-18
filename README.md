# University Learning Management System (UniLMS)

## Project Description
UniLMS is a web-based learning management system for academic institutions. It gives instructors and students one place to manage courses, share learning materials, hand out and submit assignments, and release grades with feedback. This replaces scattered communication with a single portal, with a different workspace for each role.

## Objectives
- Provide a central hub for course enrollment, learning materials and assignments.
- Automate assignment submission and the delivery of grades and feedback.
- Keep access secure with role-based permissions for students, teachers and administrators.

## Key Features

### Accounts and roles
- Everyone registers as a **Student**. Only an **Admin** can change an account to **Teacher** (or back to Student) from the Users page.
- Admin accounts cannot be removed or demoted from the interface.
- Passwords are stored as bcrypt hashes. Older SHA-256 hashes are upgraded automatically at the next sign-in.

### Courses
- The admin creates, edits and deletes courses and assigns each one to a teacher. Deleting a course also removes its enrollments, assignments, submissions, grades, materials and uploaded files, after a confirmation that lists what will be lost.
- Every course (class code and class name) appears on the main dashboard of all students, with a **Join** button, or an **Enrolled** tag once joined.
- Students can also join with a class code.

### Materials and assignments
- Teachers publish materials as notes, a file, a link, or any mix of them.
- Teachers create assignments with a due date, instructions and an optional file for students.
- Students submit their work as an uploaded file, a link, or both, and every submission is timestamped.
- Supported file types: PDF, Word, PowerPoint, Excel, text, zip, JPG and PNG, up to 25 MB (or the server's own limit if lower).

### Grading
- Teachers grade submissions out of 100 with written feedback, and can edit a grade later.
- Students see their score and feedback under **Grades**.

### Interface
- A side panel that opens when the mouse moves to the left edge and closes when it leaves (a menu button on phones and tablets).
- Dashboards with summary cards, filters, sortable tables, page search, pop-up forms and notifications.
- The page refreshes itself every 20 seconds to show other people's changes.

## Target Users

| Role | What they can do |
| --- | --- |
| **Student** | Browse all classes, join classes, view materials and assignment files, submit work, review grades and feedback |
| **Teacher** | Publish materials, create assignments, view submissions and files, grade and edit grades (own courses only) |
| **Admin** | Create, edit and delete courses, assign teachers, change roles between Student and Teacher, remove users |

## Technology Stack
- **Language:** PHP 8.0 or newer (object-oriented, PDO)
- **Database:** MySQL / MariaDB
- **Front end:** HTML, CSS and vanilla JavaScript (single page, `index.html`), talking to a JSON API (`api.php`)
- **Web server:** Apache (developed with XAMPP)
- **Documentation / UML:** PlantUML / Mermaid.js / Markdown

## Project Structure

```text
Phase 1 (design)
└── docs/diagrams/
    ├── use_case_diagram.png
    ├── class_diagram.png
    ├── sequence_diagram.png
    └── activity_diagram.png

Phase 2 (implementation)
unilms/
├── index.html        Single-page interface (all three roles)
├── index.php         Redirects to index.html
├── api.php           JSON API: sign-in, registration, dashboards, all actions
├── download.php      Serves uploaded files to authorised users only
├── Database.php      PDO connection to MySQL / MariaDB
├── FileStore.php     Validates and stores uploaded files
├── User.php          Abstract base class
├── Student.php       Joins classes, submits assignments
├── Teacher.php       Publishes materials, grades submissions
├── Admin.php         Manages courses, users and roles
├── Course.php
├── Assignment.php
├── Submission.php
├── Grade.php
├── lms_db.sql        Database export (tables and sample data)
├── upgrade.sql       Adds the upload columns to an older database
├── .htaccess         Upload size limits
└── uploads/          Created on the first upload (not served directly)
```

## Installation

1. **Copy the project** into the web root, for example `C:\xampp\htdocs\unilms`.
2. **Start Apache and MySQL** from the XAMPP control panel.
3. **Create the database.** In phpMyAdmin, create a database named `lms_db` and import `lms_db.sql`.
4. **Upgrade an existing database (once).** If your `lms_db` was created before file uploads were added, import `upgrade.sql` into it. It only adds columns, so existing records are kept. Do not run it twice, because MySQL will report that the columns already exist.
5. **Check the connection settings** in `Database.php` (host `localhost`, database `lms_db`, user `root`, empty password by default). Change them if your setup differs.
6. **Open** `http://localhost/unilms/` in your browser.

### Upload size
The upload form shows the limit the server allows. To allow larger files, raise `upload_max_filesize` and `post_max_size` in `php.ini`, then restart Apache. The `.htaccess` file already requests 25 MB where PHP runs as an Apache module.

On Linux or macOS, the web server needs permission to write to the project folder so it can create `uploads/`.

## Getting Started

1. Sign in with the administrator account from your database.
2. Create a course and choose its instructor. If the instructor does not have a teacher account yet, ask them to register, then open **Users** and use **Make teacher**.
3. Students register, then find the class under **All classes** on their dashboard and click **Join**.
4. The teacher publishes materials and assignments. Students submit, and the teacher grades.

Change the default administrator password before using the system with real data.

## Security Notes
- Sessions use HTTP-only cookies, and the session ID is renewed at sign-in.
- Every change request must come from the app itself (a custom request header is required), which blocks forms posted from other sites.
- All database queries use prepared statements, and page output is escaped.
- Uploaded files are stored under random names in a folder the web server refuses to serve. They are downloaded through `download.php`, which checks that the person is the course's teacher, an enrolled student, or the admin. A student's submission is visible only to that student, the course teacher and the admin.
- Teachers can only change and grade their own courses, and students can only submit to classes they have joined.

## Limitations
- Teachers cannot yet edit or delete a single material or assignment after posting it.
- Joining a class is open to any student who has the class code or sees it on the dashboard. There is no approval step.
- The system sends no email notifications.
