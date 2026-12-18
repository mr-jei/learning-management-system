<?php
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
header("Content-Type: application/json");

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Student.php';
require_once __DIR__ . '/Teacher.php';
require_once __DIR__ . '/Admin.php';
require_once __DIR__ . '/Course.php';
require_once __DIR__ . '/FileStore.php';

function respond(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// Bad input becomes a readable message; anything else is logged, not shown to the visitor.
set_exception_handler(function (Throwable $e) {
    if ($e instanceof InvalidArgumentException) {
        respond(["status" => "error", "message" => $e->getMessage()], 400);
    }
    error_log((string) $e);
    if ($e instanceof PDOException && preg_match('/Unknown column|no such column/i', $e->getMessage())) {
        respond(["status" => "error", "message" => "The database needs updating. Import upgrade.sql into lms_db."], 500);
    }
    respond(["status" => "error", "message" => "Something went wrong on the server. Check the PHP error log."], 500);
});

// Other websites cannot add this header, so they cannot post forms on a user's behalf.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'UniLMS') {
    respond(["status" => "error", "message" => "Unsupported request."], 403);
}

// PHP silently drops the whole request when it is bigger than post_max_size.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES)
    && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/') === 0) {
    respond(["status" => "error", "message" => "That file is too large for the server."], 413);
}

$database = new Database();
$db = $database->getConnection();

$input = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0
    ? (json_decode(file_get_contents("php://input"), true) ?? [])
    : $_POST;
$action = $_GET['action'] ?? ($input['action'] ?? '');

// --- PUBLIC AUTHENTICATION ENDPOINTS ---

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $userRow = $stmt->fetch();

    if ($userRow && (password_verify($password, $userRow['password']) || hash('sha256', $password) === $userRow['password'])) {
        // Automatically upgrade legacy SHA256 demo hash to bcrypt on first login
        if (hash('sha256', $password) === $userRow['password']) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $db->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $upd->execute([$newHash, $userRow['user_id']]);
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'user_id' => $userRow['user_id'],
            'name'    => $userRow['name'],
            'email'   => $userRow['email'],
            'role'    => $userRow['role']
        ];

        echo json_encode(["status" => "success", "message" => "Welcome back, {$userRow['name']}!"]);
    } else {
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => "Invalid email or password."]);
    }
    exit;
}

if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($input['name'] ?? '');
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    // Everyone registers as a Student. Only an admin can promote an account to Teacher.
    $role = 'Student';

    if (!$name || !$email || !$password) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Please fill out all fields properly."]);
        exit;
    }

    $check = $db->prepare("SELECT user_id FROM users WHERE email = ?");
    $check->execute([$email]);
    if ($check->fetch()) {
        http_response_code(409);
        echo json_encode(["status" => "error", "message" => "An account with this email already exists."]);
        exit;
    }

    $userId = "U-" . random_int(100000, 999999);
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $db->prepare("INSERT INTO users (user_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$userId, $name, $email, $hashedPassword, $role]);

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'user_id' => $userId,
        'name'    => $name,
        'email'   => $email,
        'role'    => $role
    ];

    echo json_encode(["status" => "success", "message" => "Account created! Logged in as {$name}."]);
    exit;
}

if ($action === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    session_destroy();
    echo json_encode(["status" => "success", "message" => "Logged out successfully."]);
    exit;
}

// --- PROTECTED ROUTES (REQUIRE LOGIN) ---

// Re-read the account on every request so removed users lose access immediately.
$currentUser = null;
if (isset($_SESSION['user'])) {
    $me = $db->prepare("SELECT user_id, name, email, role FROM users WHERE user_id = ?");
    $me->execute([$_SESSION['user']['user_id']]);
    $currentUser = $me->fetch() ?: null;
}

if ($currentUser === null) {
    unset($_SESSION['user']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        respond(["status" => "error", "message" => "Your session has ended. Please sign in again."], 401);
    }
    respond(["authenticated" => false]);
}

$role = $currentUser['role'];
$field = fn(string $key): string => trim((string) ($input[$key] ?? ''));

// Handle Authenticated POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = null;

    if ($role === 'Student') {
        $student = new Student($currentUser['user_id'], $currentUser['name'], $currentUser['email'], $currentUser['user_id'], $db);

        if ($action === 'join_class') {
            $message = $student->joinClass($field('course_code'));
        } elseif ($action === 'submit_assignment') {
            $student->submitAssignment($field('assignment_id'), $field('file_url'), $_FILES['file'] ?? null);
            $message = "Assignment submitted.";
        }
    } elseif ($role === 'Teacher') {
        $teacher = new Teacher($currentUser['user_id'], $currentUser['name'], $currentUser['email'], $currentUser['user_id'], $db);

        if ($action === 'upload_material') {
            $message = $teacher->uploadMaterials(
                $field('course_id'), $field('title'), $field('content'), $field('link_url'), $_FILES['file'] ?? null
            );
        } elseif ($action === 'create_assignment') {
            $teacher->assertOwnsCourse($field('course_id'));
            $title = $field('title');
            $dueDate = $field('due_date');
            if ($title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
                throw new InvalidArgumentException("Title and due date are required.");
            }
            $courseRow = $db->prepare("SELECT * FROM courses WHERE course_id = ?");
            $courseRow->execute([$field('course_id')]);
            $c = $courseRow->fetch();
            $courseObj = new Course($c['course_id'], $c['title'], $c['course_code'], $db);
            $file = FileStore::save($_FILES['file'] ?? null);
            try {
                $courseObj->addAssignment(new Assignment(
                    "A-" . random_int(100000, 999999), $title, $dueDate, $field('instructions'),
                    $file['name'] ?? null, $file['stored'] ?? null
                ));
            } catch (Throwable $e) {
                FileStore::remove([$file['stored'] ?? null]);
                throw $e;
            }
            $message = "Assignment '{$title}' published.";
        } elseif ($action === 'grade_submission') {
            if (!is_numeric($input['score'] ?? null)) {
                throw new InvalidArgumentException("Enter a score from 0 to 100.");
            }
            $teacher->gradeSubmission($field('submission_id'), (float) $input['score'], $field('feedback'));
            $message = "Grade saved and released to student.";
        }
    } elseif ($role === 'Admin') {
        $admin = new Admin($currentUser['user_id'], $currentUser['name'], $currentUser['email'], $db);

        if ($action === 'create_course') {
            $message = $admin->createCourse($field('title'), $field('course_code'), $field('teacher_id'));
        } elseif ($action === 'update_course') {
            $message = $admin->updateCourse($field('course_id'), $field('title'), $field('course_code'), $field('teacher_id'));
        } elseif ($action === 'delete_course') {
            $message = $admin->deleteCourse($field('course_id'));
        } elseif ($action === 'set_role') {
            $message = $admin->setRole($field('user_id'), $field('role'));
        } elseif ($action === 'delete_user') {
            $message = $admin->deleteUser($field('user_id'));
        }
    }

    if ($message === null) {
        respond(["status" => "error", "message" => "That action is not allowed."], 403);
    }
    respond(["status" => "success", "message" => $message]);
}

// Handle Authenticated GET Dashboard Data
$payload = [
    "authenticated" => true,
    "user" => $currentUser,
    "max_upload" => FileStore::maxBytes()
];

if ($role === 'Student') {
    $coursesStmt = $db->prepare("
        SELECT c.course_id, c.title, c.course_code, u.name AS teacher_name
        FROM enrollments e
        JOIN courses c ON e.course_id = c.course_id
        LEFT JOIN users u ON c.teacher_id = u.user_id
        WHERE e.student_id = ?
    ");
    $coursesStmt->execute([$currentUser['user_id']]);
    $payload['courses'] = $coursesStmt->fetchAll();

    // Every course in the system, so students can see what is on offer.
    $catalogStmt = $db->prepare("
        SELECT c.course_id, c.course_code, c.title, u.name AS teacher_name,
               EXISTS (SELECT 1 FROM enrollments e WHERE e.course_id = c.course_id AND e.student_id = ?) AS enrolled
        FROM courses c LEFT JOIN users u ON c.teacher_id = u.user_id
        ORDER BY c.course_code
    ");
    $catalogStmt->execute([$currentUser['user_id']]);
    $payload['catalog'] = $catalogStmt->fetchAll();

    $materialsStmt = $db->prepare("
        SELECT m.material_id, m.course_id, m.title, m.content, m.link_url, m.file_name, m.uploaded_at, c.course_code
        FROM materials m
        JOIN enrollments e ON m.course_id = e.course_id
        JOIN courses c ON m.course_id = c.course_id
        WHERE e.student_id = ?
        ORDER BY m.uploaded_at DESC
    ");
    $materialsStmt->execute([$currentUser['user_id']]);
    $payload['materials'] = $materialsStmt->fetchAll();

    $assignStmt = $db->prepare("
        SELECT a.assignment_id, a.title, a.due_date, a.instructions, a.file_name, c.course_code, c.course_id
        FROM assignments a
        JOIN enrollments e ON a.course_id = e.course_id
        JOIN courses c ON a.course_id = c.course_id
        WHERE e.student_id = ?
        ORDER BY a.due_date ASC
    ");
    $assignStmt->execute([$currentUser['user_id']]);
    $payload['assignments'] = $assignStmt->fetchAll();

    $subStmt = $db->prepare("
        SELECT s.submission_id, s.assignment_id, s.submission_date, s.file_url, s.file_name, a.title AS assignment_title,
               g.score, g.feedback
        FROM submissions s
        JOIN assignments a ON s.assignment_id = a.assignment_id
        LEFT JOIN grades g ON s.submission_id = g.submission_id
        WHERE s.student_id = ?
        ORDER BY s.submission_date DESC
    ");
    $subStmt->execute([$currentUser['user_id']]);
    $payload['submissions'] = $subStmt->fetchAll();

} elseif ($role === 'Teacher') {
    $coursesStmt = $db->prepare("
        SELECT c.*,
               (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.course_id) AS student_count,
               (SELECT COUNT(*) FROM assignments a WHERE a.course_id = c.course_id) AS assignment_count,
               (SELECT COUNT(*) FROM materials m WHERE m.course_id = c.course_id) AS material_count
        FROM courses c WHERE c.teacher_id = ?
    ");
    $coursesStmt->execute([$currentUser['user_id']]);
    $payload['courses'] = $coursesStmt->fetchAll();

    $materialsStmt = $db->prepare("
        SELECT m.material_id, m.course_id, m.title, m.content, m.link_url, m.file_name, m.uploaded_at, c.course_code
        FROM materials m JOIN courses c ON m.course_id = c.course_id
        WHERE c.teacher_id = ? ORDER BY m.uploaded_at DESC
    ");
    $materialsStmt->execute([$currentUser['user_id']]);
    $payload['materials'] = $materialsStmt->fetchAll();

    $assignStmt = $db->prepare("
        SELECT a.assignment_id, a.title, a.due_date, a.instructions, a.file_name, c.course_code, c.course_id
        FROM assignments a JOIN courses c ON a.course_id = c.course_id
        WHERE c.teacher_id = ? ORDER BY a.due_date ASC
    ");
    $assignStmt->execute([$currentUser['user_id']]);
    $payload['assignments'] = $assignStmt->fetchAll();

    $subStmt = $db->prepare("
        SELECT s.submission_id, s.submission_date, s.file_url, s.file_name, u.name AS student_name,
               a.title AS assignment_title, c.course_code, g.score, g.feedback
        FROM submissions s
        JOIN users u ON s.student_id = u.user_id
        JOIN assignments a ON s.assignment_id = a.assignment_id
        JOIN courses c ON a.course_id = c.course_id
        LEFT JOIN grades g ON s.submission_id = g.submission_id
        WHERE c.teacher_id = ?
        ORDER BY s.submission_date DESC
    ");
    $subStmt->execute([$currentUser['user_id']]);
    $payload['submissions'] = $subStmt->fetchAll();

} elseif ($role === 'Admin') {
    $admin = new Admin($currentUser['user_id'], $currentUser['name'], $currentUser['email'], $db);
    $payload['users'] = $admin->manageUsers();
    $payload['courses'] = $db->query("
        SELECT c.*, u.name AS teacher_name,
               (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.course_id) AS student_count,
               (SELECT COUNT(*) FROM assignments a WHERE a.course_id = c.course_id) AS assignment_count,
               (SELECT COUNT(*) FROM materials m WHERE m.course_id = c.course_id) AS material_count
        FROM courses c LEFT JOIN users u ON c.teacher_id = u.user_id
        ORDER BY c.course_code
    ")->fetchAll();
}

echo json_encode($payload);