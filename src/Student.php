<?php
require_once __DIR__ . '/User.php';
require_once __DIR__ . '/Submission.php';
require_once __DIR__ . '/FileStore.php';

class Student extends User {
    private string $studentId;
    private PDO $db;

    public function __construct(string $userId, string $name, string $email, string $studentId, PDO $db) {
        parent::__construct($userId, $name, $email);
        $this->studentId = $studentId;
        $this->db = $db;
    }

    public function joinClass(string $courseCode): string {
        $stmt = $this->db->prepare("SELECT course_id, title, course_code FROM courses WHERE course_code = ?");
        $stmt->execute([strtoupper($courseCode)]);
        $course = $stmt->fetch();

        if (!$course) {
            throw new InvalidArgumentException("Course code '{$courseCode}' not found.");
        }
        if ($this->isEnrolled($course['course_id'])) {
            throw new InvalidArgumentException("You are already enrolled in {$course['title']}.");
        }

        $enroll = $this->db->prepare("INSERT INTO enrollments (student_id, course_id) VALUES (?, ?)");
        $enroll->execute([$this->userId, $course['course_id']]);

        return "Enrolled in {$course['title']} ({$course['course_code']}).";
    }

    public function submitAssignment(string $assignmentId, string $fileUrl, ?array $upload = null): Submission {
        $stmt = $this->db->prepare("SELECT course_id FROM assignments WHERE assignment_id = ?");
        $stmt->execute([$assignmentId]);
        $courseId = $stmt->fetchColumn();

        if ($courseId === false || !$this->isEnrolled($courseId)) {
            throw new InvalidArgumentException("That assignment is not available to you.");
        }

        $file = FileStore::save($upload);
        if ($fileUrl === '' && $file === null) {
            throw new InvalidArgumentException("Attach a file or paste a link.");
        }

        $subId = "SUB-" . random_int(1000000000, 9999999999);
        $date = date("Y-m-d H:i:s");

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO submissions (submission_id, assignment_id, student_id, submission_date, file_url, file_name, stored_name)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$subId, $assignmentId, $this->userId, $date, $fileUrl,
                            $file['name'] ?? null, $file['stored'] ?? null]);
        } catch (Throwable $e) {
            FileStore::remove([$file['stored'] ?? null]);
            throw $e;
        }

        return new Submission($subId, $date, $fileUrl);
    }

    private function isEnrolled(string $courseId): bool {
        $stmt = $this->db->prepare("SELECT 1 FROM enrollments WHERE student_id = ? AND course_id = ?");
        $stmt->execute([$this->userId, $courseId]);
        return (bool) $stmt->fetch();
    }

    public function getStudentId(): string { return $this->studentId; }
}