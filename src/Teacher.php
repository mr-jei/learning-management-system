<?php
require_once __DIR__ . '/User.php';
require_once __DIR__ . '/Grade.php';
require_once __DIR__ . '/FileStore.php';

class Teacher extends User {
    private string $teacherId;
    private PDO $db;

    public function __construct(string $userId, string $name, string $email, string $teacherId, PDO $db) {
        parent::__construct($userId, $name, $email);
        $this->teacherId = $teacherId;
        $this->db = $db;
    }

    public function uploadMaterials(string $courseId, string $title, string $content,
                                    string $link = '', ?array $upload = null): string {
        $this->assertOwnsCourse($courseId);
        if ($title === '') {
            throw new InvalidArgumentException("A title is required.");
        }
        if ($link !== '' && !preg_match('#^https?://#i', $link)) {
            throw new InvalidArgumentException("Links must start with http:// or https://");
        }

        $file = FileStore::save($upload);
        if ($content === '' && $link === '' && $file === null) {
            throw new InvalidArgumentException("Add notes, a link or a file.");
        }

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO materials (material_id, course_id, title, content, link_url, file_name, stored_name)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                "MAT-" . random_int(1000000000, 9999999999), $courseId, $title, $content,
                $link ?: null, $file['name'] ?? null, $file['stored'] ?? null
            ]);
        } catch (Throwable $e) {
            FileStore::remove([$file['stored'] ?? null]);
            throw $e;
        }
        return "Uploaded learning material '{$title}' successfully.";
    }

    public function gradeSubmission(string $submissionId, float $score, string $feedback): Grade {
        if ($score < 0 || $score > 100) {
            throw new InvalidArgumentException("Score must be between 0 and 100.");
        }
        $own = $this->db->prepare(
            "SELECT 1 FROM submissions s
             JOIN assignments a ON s.assignment_id = a.assignment_id
             JOIN courses c ON a.course_id = c.course_id
             WHERE s.submission_id = ? AND c.teacher_id = ?"
        );
        $own->execute([$submissionId, $this->userId]);
        if (!$own->fetch()) {
            throw new InvalidArgumentException("You can only grade submissions from your own courses.");
        }

        $existing = $this->db->prepare("SELECT grade_id FROM grades WHERE submission_id = ?");
        $existing->execute([$submissionId]);
        $gradeId = $existing->fetchColumn();

        if ($gradeId !== false) {
            $stmt = $this->db->prepare("UPDATE grades SET score = ?, feedback = ? WHERE submission_id = ?");
            $stmt->execute([$score, $feedback, $submissionId]);
        } else {
            $gradeId = "GRD-" . random_int(1000000000, 9999999999);
            $stmt = $this->db->prepare(
                "INSERT INTO grades (grade_id, submission_id, score, feedback) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$gradeId, $submissionId, $score, $feedback]);
        }

        return new Grade($gradeId, $score, $feedback);
    }

    public function assertOwnsCourse(string $courseId): void {
        $stmt = $this->db->prepare("SELECT 1 FROM courses WHERE course_id = ? AND teacher_id = ?");
        $stmt->execute([$courseId, $this->userId]);
        if (!$stmt->fetch()) {
            throw new InvalidArgumentException("Please choose one of your own courses.");
        }
    }

    public function getTeacherId(): string { return $this->teacherId; }
}