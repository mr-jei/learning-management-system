<?php
// Hands out an uploaded file, but only to people who belong to that course.
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/FileStore.php';

function fail(int $code, string $message): void {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

$userId = $_SESSION['user']['user_id'] ?? null;
session_write_close();
if ($userId === null) fail(401, 'Please sign in first.');

$db = (new Database())->getConnection();
$stmt = $db->prepare("SELECT role FROM users WHERE user_id = ?");
$stmt->execute([$userId]);
$role = $stmt->fetchColumn();
if ($role === false) fail(401, 'Please sign in first.');

$queries = [
    'material'   => "SELECT m.file_name, m.stored_name, m.course_id, NULL AS student_id
                     FROM materials m WHERE m.material_id = ?",
    'assignment' => "SELECT a.file_name, a.stored_name, a.course_id, NULL AS student_id
                     FROM assignments a WHERE a.assignment_id = ?",
    'submission' => "SELECT s.file_name, s.stored_name, a.course_id, s.student_id
                     FROM submissions s JOIN assignments a ON s.assignment_id = a.assignment_id
                     WHERE s.submission_id = ?",
];
$type = (string) ($_GET['type'] ?? '');
if (!isset($queries[$type])) fail(404, 'File not found.');

$stmt = $db->prepare($queries[$type]);
$stmt->execute([(string) ($_GET['id'] ?? '')]);
$file = $stmt->fetch();
if (!$file || !$file['stored_name']) fail(404, 'File not found.');

$allowed = $role === 'Admin';
if ($role === 'Teacher') {
    $check = $db->prepare("SELECT 1 FROM courses WHERE course_id = ? AND teacher_id = ?");
    $check->execute([$file['course_id'], $userId]);
    $allowed = (bool) $check->fetch();
} elseif ($role === 'Student') {
    if ($type === 'submission') {
        $allowed = $file['student_id'] === $userId;
    } else {
        $check = $db->prepare("SELECT 1 FROM enrollments WHERE course_id = ? AND student_id = ?");
        $check->execute([$file['course_id'], $userId]);
        $allowed = (bool) $check->fetch();
    }
}
if (!$allowed) fail(403, 'You do not have access to this file.');

$path = FileStore::directory() . '/' . basename($file['stored_name']);
if (!is_file($path)) fail(404, 'The file is missing from the server.');

// PDFs and pictures open in the browser; everything else is downloaded.
$inline = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$disposition = isset($inline[$extension]) ? 'inline' : 'attachment';

header('Content-Type: ' . ($inline[$extension] ?? 'application/octet-stream'));
header("Content-Disposition: $disposition; filename*=UTF-8''" . rawurlencode($file['file_name']));
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
