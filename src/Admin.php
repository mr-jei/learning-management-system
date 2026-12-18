<?php
require_once __DIR__ . '/User.php';
require_once __DIR__ . '/FileStore.php';

class Admin extends User {
    private PDO $db;

    public function __construct(string $userId, string $name, string $email, PDO $db) {
        parent::__construct($userId, $name, $email);
        $this->db = $db;
    }

    public function manageUsers(): array {
        return $this->db->query("SELECT user_id, name, email, role FROM users ORDER BY role, name")->fetchAll();
    }

    public function createCourse(string $title, string $courseCode, string $teacherId): string {
        $courseCode = strtoupper($courseCode);
        $this->validateCourse($title, $courseCode, $teacherId);

        $stmt = $this->db->prepare(
            "INSERT INTO courses (course_id, title, course_code, teacher_id) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute(["C-" . random_int(100000, 999999), $title, $courseCode, $teacherId]);
        return "Course '{$title}' ({$courseCode}) created successfully.";
    }

    public function updateCourse(string $courseId, string $title, string $courseCode, string $teacherId): string {
        $this->findCourse($courseId);
        $courseCode = strtoupper($courseCode);
        $this->validateCourse($title, $courseCode, $teacherId, $courseId);

        $stmt = $this->db->prepare("UPDATE courses SET title = ?, course_code = ?, teacher_id = ? WHERE course_id = ?");
        $stmt->execute([$title, $courseCode, $teacherId, $courseId]);
        return "Course '{$title}' updated.";
    }

    /** Removes a course together with everything that belongs to it. */
    public function deleteCourse(string $courseId): string {
        $course = $this->findCourse($courseId);

        $files = $this->storedFiles(
            "SELECT stored_name FROM materials WHERE course_id = ?
             UNION ALL SELECT stored_name FROM assignments WHERE course_id = ?
             UNION ALL SELECT s.stored_name FROM submissions s
                 JOIN assignments a ON s.assignment_id = a.assignment_id WHERE a.course_id = ?",
            [$courseId, $courseId, $courseId]
        );

        // Children first, so this works with or without foreign keys in the database.
        $this->runInTransaction([
            "DELETE FROM grades WHERE submission_id IN (
                SELECT s.submission_id FROM submissions s
                JOIN assignments a ON s.assignment_id = a.assignment_id
                WHERE a.course_id = ?)",
            "DELETE FROM submissions WHERE assignment_id IN (SELECT assignment_id FROM assignments WHERE course_id = ?)",
            "DELETE FROM assignments WHERE course_id = ?",
            "DELETE FROM materials WHERE course_id = ?",
            "DELETE FROM enrollments WHERE course_id = ?",
            "DELETE FROM courses WHERE course_id = ?",
        ], $courseId);
        FileStore::remove($files);

        return "Course '{$course['title']}' was deleted.";
    }

    public function setRole(string $userId, string $role): string {
        if (!in_array($role, ['Student', 'Teacher'], true)) {
            throw new InvalidArgumentException("Role must be Student or Teacher.");
        }
        $stmt = $this->db->prepare("SELECT name, role FROM users WHERE user_id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            throw new InvalidArgumentException("That user no longer exists.");
        }
        if ($user['role'] === 'Admin') {
            throw new InvalidArgumentException("Admin accounts are protected.");
        }
        if ($user['role'] === $role) {
            throw new InvalidArgumentException("{$user['name']} is already a {$role}.");
        }
        if ($role === 'Student') {
            $owned = $this->db->prepare("SELECT COUNT(*) FROM courses WHERE teacher_id = ?");
            $owned->execute([$userId]);
            if ((int) $owned->fetchColumn() > 0) {
                throw new InvalidArgumentException(
                    "{$user['name']} still teaches a course. Reassign or delete their courses first."
                );
            }
        }

        $this->db->prepare("UPDATE users SET role = ? WHERE user_id = ?")->execute([$role, $userId]);
        return "{$user['name']} is now a {$role}.";
    }

    public function deleteUser(string $userId): string {
        $stmt = $this->db->prepare("SELECT name, role FROM users WHERE user_id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            throw new InvalidArgumentException("That user no longer exists.");
        }
        if ($user['role'] === 'Admin') {
            throw new InvalidArgumentException("Admin accounts are protected.");
        }

        $owned = $this->db->prepare("SELECT COUNT(*) FROM courses WHERE teacher_id = ?");
        $owned->execute([$userId]);
        if ((int) $owned->fetchColumn() > 0) {
            throw new InvalidArgumentException(
                "{$user['name']} still teaches a course. Reassign or delete their courses first."
            );
        }

        $files = $this->storedFiles("SELECT stored_name FROM submissions WHERE student_id = ?", [$userId]);
        $this->runInTransaction([
            "DELETE FROM grades WHERE submission_id IN (SELECT submission_id FROM submissions WHERE student_id = ?)",
            "DELETE FROM submissions WHERE student_id = ?",
            "DELETE FROM enrollments WHERE student_id = ?",
            "DELETE FROM users WHERE user_id = ?",
        ], $userId);
        FileStore::remove($files);

        return "User '{$user['name']}' removed.";
    }

    private function storedFiles(string $sql, array $params): array {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function findCourse(string $courseId): array {
        $stmt = $this->db->prepare("SELECT * FROM courses WHERE course_id = ?");
        $stmt->execute([$courseId]);
        $course = $stmt->fetch();
        if (!$course) {
            throw new InvalidArgumentException("That course no longer exists.");
        }
        return $course;
    }

    private function validateCourse(string $title, string $courseCode, string $teacherId, string $ignoreId = ''): void {
        if ($title === '' || $courseCode === '') {
            throw new InvalidArgumentException("Course title and code are required.");
        }
        $teacher = $this->db->prepare("SELECT 1 FROM users WHERE user_id = ? AND role = 'Teacher'");
        $teacher->execute([$teacherId]);
        if (!$teacher->fetch()) {
            throw new InvalidArgumentException("Please choose an instructor.");
        }
        $dupe = $this->db->prepare("SELECT 1 FROM courses WHERE course_code = ? AND course_id <> ?");
        $dupe->execute([$courseCode, $ignoreId]);
        if ($dupe->fetch()) {
            throw new InvalidArgumentException("Course code {$courseCode} is already in use.");
        }
    }

    private function runInTransaction(array $queries, string $id): void {
        $this->db->beginTransaction();
        try {
            foreach ($queries as $sql) {
                $this->db->prepare($sql)->execute([$id]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
