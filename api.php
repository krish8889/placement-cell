<?php
declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db.php';

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function input(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    return is_array($data) ? $data : $_POST;
}

function requireStudent(): int
{
    if (($_SESSION['role'] ?? 'student') !== 'student' || empty($_SESSION['student_id'])) {
        respond(['ok' => false, 'message' => 'Please log in first.'], 401);
    }
    return (int) $_SESSION['student_id'];
}

function requireCompany(): int
{
    if (($_SESSION['role'] ?? '') !== 'company' || empty($_SESSION['company_id'])) {
        respond(['ok' => false, 'message' => 'Please log in as an approved company.'], 401);
    }
    return (int) $_SESSION['company_id'];
}

function requireAdmin(): int
{
    if (($_SESSION['role'] ?? '') !== 'admin' || empty($_SESSION['admin_id'])) {
        respond(['ok' => false, 'message' => 'Administrator access is required.'], 403);
    }
    return (int) $_SESSION['admin_id'];
}

function makeJobId(string $company, string $role): string
{
    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $company . '-' . $role), '-'));
    return substr($slug . '-' . bin2hex(random_bytes(3)), 0, 80);
}

function clean($value): string
{
    return trim((string) ($value ?? ''));
}

function sendSelectionEmail(string $email, string $studentName, string $company, string $role): bool
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $subject = 'Placement selection update - ' . $company;
    $message = "Hello {$studentName},\n\nCongratulations! Your application for {$role} at {$company} has been selected. The Placement Cell will share the next steps with you shortly.\n\nPlease contact the Placement Cell if you have any questions.\n\nPlacement Management Cell";
    $headers = "From: Placement Management Cell <placement@localhost>\r\n";
    $headers .= "Reply-To: placement@localhost\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    return mail($email, $subject, $message, $headers);
}

try {
    $action = clean($_GET['action'] ?? input()['action'] ?? 'session');
    $data = input();
    $pdo = db();

    if ($action === 'session') {
        if (($_SESSION['role'] ?? '') === 'company' && !empty($_SESSION['company_id'])) {
            $stmt = $pdo->prepare('SELECT id, name, email, phone, website, status FROM companies WHERE id = ?');
            $stmt->execute([(int) $_SESSION['company_id']]);
            $company = $stmt->fetch();
            respond(['ok' => true, 'authenticated' => (bool) $company, 'role' => 'company', 'company' => $company ?: null]);
        }
        if (($_SESSION['role'] ?? '') === 'admin' && !empty($_SESSION['admin_id'])) {
            $stmt = $pdo->prepare('SELECT id, name, email FROM admins WHERE id = ?');
            $stmt->execute([(int) $_SESSION['admin_id']]);
            $admin = $stmt->fetch();
            respond(['ok' => true, 'authenticated' => (bool) $admin, 'role' => 'admin', 'admin' => $admin ?: null]);
        }
        if (empty($_SESSION['student_id'])) {
            respond(['ok' => true, 'authenticated' => false]);
        }

        $stmt = $pdo->prepare('SELECT id, name, email, phone, branch, skills, summary FROM students WHERE id = ?');
        $stmt->execute([(int) $_SESSION['student_id']]);
        $student = $stmt->fetch();
        respond(['ok' => true, 'authenticated' => (bool) $student, 'role' => 'student', 'student' => $student ?: null]);
    }

    if ($action === 'company-register') {
        $name = clean($data['name'] ?? '');
        $email = strtolower(clean($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            respond(['ok' => false, 'message' => 'Enter a company name, valid email, and password with at least 6 characters.'], 422);
        }
        $stmt = $pdo->prepare('INSERT INTO companies (name, email, password_hash, phone, website) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), clean($data['phone'] ?? ''), clean($data['website'] ?? '')]);
        respond(['ok' => true, 'message' => 'Company registration submitted for admin approval.']);
    }

    if ($action === 'register') {
        $name = clean($data['name'] ?? '');
        $email = strtolower(clean($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $phone = clean($data['phone'] ?? '');
        $branch = clean($data['branch'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            respond(['ok' => false, 'message' => 'Enter a name, valid email, and password with at least 6 characters.'], 422);
        }

        $stmt = $pdo->prepare('INSERT INTO students (name, email, password_hash, phone, branch) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone, $branch]);
        $_SESSION = ['role' => 'student', 'student_id' => (int) $pdo->lastInsertId()];
        respond(['ok' => true, 'message' => 'Registration successful.', 'role' => 'student', 'student' => ['name' => $name, 'email' => $email]]);
    }

    if ($action === 'admin-register') {
        $name = clean($data['name'] ?? '');
        $email = strtolower(clean($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            respond(['ok' => false, 'message' => 'Enter a name, valid email, and password with at least 6 characters.'], 422);
        }
        $stmt = $pdo->prepare('INSERT INTO admins (name, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        respond(['ok' => true, 'message' => 'Admin account created. You can now log in.']);
    }

    if ($action === 'login') {
        $email = strtolower(clean($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $role = clean($data['role'] ?? 'student');
        if ($role === 'company') {
            $stmt = $pdo->prepare('SELECT id, name, email, password_hash, status FROM companies WHERE email = ?');
            $stmt->execute([$email]);
            $company = $stmt->fetch();
            if (!$company || !password_verify($password, $company['password_hash'])) {
                respond(['ok' => false, 'message' => 'The email or password is incorrect.'], 401);
            }
            if ($company['status'] !== 'approved') {
                respond(['ok' => false, 'message' => 'Your company registration is still awaiting admin approval.'], 403);
            }
            session_regenerate_id(true);
            $_SESSION = ['role' => 'company', 'company_id' => (int) $company['id']];
            respond(['ok' => true, 'role' => 'company', 'company' => ['name' => $company['name'], 'email' => $company['email']]]);
        }
        if ($role === 'admin') {
            $stmt = $pdo->prepare('SELECT id, name, email, password_hash FROM admins WHERE email = ?');
            $stmt->execute([$email]);
            $admin = $stmt->fetch();
            if (!$admin || !password_verify($password, $admin['password_hash'])) {
                respond(['ok' => false, 'message' => 'The email or password is incorrect.'], 401);
            }
            session_regenerate_id(true);
            $_SESSION = ['role' => 'admin', 'admin_id' => (int) $admin['id']];
            respond(['ok' => true, 'role' => 'admin', 'admin' => ['name' => $admin['name'], 'email' => $admin['email']]]);
        }
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash FROM students WHERE email = ?');
        $stmt->execute([$email]);
        $student = $stmt->fetch();

        if (!$student || !password_verify($password, $student['password_hash'])) {
            respond(['ok' => false, 'message' => 'The email or password is incorrect.'], 401);
        }

        session_regenerate_id(true);
        $_SESSION = ['role' => 'student', 'student_id' => (int) $student['id']];
        respond(['ok' => true, 'role' => 'student', 'student' => ['name' => $student['name'], 'email' => $student['email']]]);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        respond(['ok' => true]);
    }

    if ($action === 'contact') {
        $name = clean($data['name'] ?? '');
        $email = strtolower(clean($data['email'] ?? ''));
        $message = clean($data['message'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
            respond(['ok' => false, 'message' => 'Please complete all contact fields.'], 422);
        }
        $stmt = $pdo->prepare('INSERT INTO contact_messages (name, email, message) VALUES (?, ?, ?)');
        $stmt->execute([$name, $email, $message]);
        respond(['ok' => true, 'message' => 'Your message has been delivered.']);
    }

    if ($action === 'public-drives') {
        $stmt = $pdo->query('SELECT id, company, role, salary, location, eligibility, skills, apply_deadline AS deadline, description FROM jobs WHERE status = "open" AND (apply_deadline IS NULL OR apply_deadline >= CURDATE()) ORDER BY created_at DESC');
        respond(['ok' => true, 'drives' => $stmt->fetchAll()]);
    }

    if ($action === 'company-drives') {
        $companyId = requireCompany();
        $stmt = $pdo->prepare('SELECT id, company, role, salary, location, eligibility, skills, apply_deadline AS deadline, description, status, created_at FROM jobs WHERE company_id = ? ORDER BY created_at DESC');
        $stmt->execute([$companyId]);
        respond(['ok' => true, 'drives' => $stmt->fetchAll()]);
    }

    if ($action === 'company-drive-save') {
        $companyId = requireCompany();
        $name = clean($data['company'] ?? '');
        $role = clean($data['role'] ?? '');
        if ($name === '' || $role === '') {
            respond(['ok' => false, 'message' => 'Company name and job role are required.'], 422);
        }
        $id = clean($data['id'] ?? '') ?: makeJobId($name, $role);
        $stmt = $pdo->prepare('INSERT INTO jobs (id, company_id, company, role, salary, location, eligibility, skills, apply_deadline, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE company = VALUES(company), role = VALUES(role), salary = VALUES(salary), location = VALUES(location), eligibility = VALUES(eligibility), skills = VALUES(skills), apply_deadline = VALUES(apply_deadline), description = VALUES(description)');
        $owner = $pdo->prepare('SELECT company_id FROM jobs WHERE id = ?');
        $owner->execute([$id]);
        $existingOwner = $owner->fetchColumn();
        if ($existingOwner !== false && (int) $existingOwner !== $companyId) {
            respond(['ok' => false, 'message' => 'This drive belongs to another company.'], 403);
        }
        $stmt->execute([$id, $companyId, $name, $role, clean($data['salary'] ?? ''), clean($data['location'] ?? ''), clean($data['eligibility'] ?? ''), clean($data['skills'] ?? ''), clean($data['deadline'] ?? '') ?: null, clean($data['description'] ?? '')]);
        respond(['ok' => true, 'message' => 'Placement drive saved.']);
    }

    if ($action === 'company-applications') {
        $companyId = requireCompany();
        $stmt = $pdo->prepare('SELECT a.id, a.status, a.applied_at, s.id AS student_id, s.name, s.email, s.phone, s.branch, s.skills, s.summary, j.role, j.company FROM applications a JOIN students s ON s.id = a.student_id JOIN jobs j ON j.id = a.job_id WHERE j.company_id = ? ORDER BY a.applied_at DESC');
        $stmt->execute([$companyId]);
        respond(['ok' => true, 'applications' => $stmt->fetchAll()]);
    }

    if ($action === 'application-status') {
        $status = clean($data['status'] ?? '');
        if (!in_array($status, ['Applied', 'Shortlisted', 'Rejected', 'Selected'], true)) {
            respond(['ok' => false, 'message' => 'Invalid application status.'], 422);
        }
        $applicationId = (int) ($data['applicationId'] ?? 0);
        $lookup = 'SELECT a.status, s.name, s.email, j.company, j.role FROM applications a JOIN students s ON s.id = a.student_id JOIN jobs j ON j.id = a.job_id WHERE a.id = ?';
        $lookupParams = [$applicationId];
        if (($_SESSION['role'] ?? '') === 'company') {
            $companyId = requireCompany();
            $lookup .= ' AND j.company_id = ?';
            $lookupParams[] = $companyId;
        } else {
            requireAdmin();
        }
        $lookupStmt = $pdo->prepare($lookup);
        $lookupStmt->execute($lookupParams);
        $application = $lookupStmt->fetch();
        if (!$application) {
            respond(['ok' => false, 'message' => 'Application not found.'], 404);
        }
        if (($_SESSION['role'] ?? '') === 'company') {
            $stmt = $pdo->prepare('UPDATE applications a JOIN jobs j ON j.id = a.job_id SET a.status = ? WHERE a.id = ? AND j.company_id = ?');
            $stmt->execute([$status, $applicationId, $companyId]);
        } else {
            $stmt = $pdo->prepare('UPDATE applications SET status = ? WHERE id = ?');
            $stmt->execute([$status, $applicationId]);
        }
        $notificationSent = false;
        if ($status === 'Selected' && $application['status'] !== 'Selected') {
            $notificationSent = sendSelectionEmail($application['email'], $application['name'], $application['company'], $application['role']);
        }
        $message = $notificationSent ? 'Application selected and email notification sent.' : 'Application status updated.';
        respond(['ok' => true, 'message' => $message, 'notificationSent' => $notificationSent]);
    }

    if ($action === 'admin-overview') {
        requireAdmin();
        $stats = [];
        foreach (['students' => 'SELECT COUNT(*) FROM students', 'companies' => 'SELECT COUNT(*) FROM companies', 'drives' => 'SELECT COUNT(*) FROM jobs', 'applications' => 'SELECT COUNT(*) FROM applications', 'placements' => "SELECT COUNT(*) FROM applications WHERE status = 'Selected'"] as $key => $query) {
            $stats[$key] = (int) $pdo->query($query)->fetchColumn();
        }
        $companies = $pdo->query('SELECT id, name, email, status, created_at FROM companies ORDER BY created_at DESC')->fetchAll();
        $students = $pdo->query('SELECT id, name, email, phone, branch, skills, summary, created_at FROM students ORDER BY created_at DESC')->fetchAll();
        $applications = $pdo->query('SELECT a.id, a.status, a.applied_at, s.name AS student, s.email, j.company, j.role FROM applications a JOIN students s ON s.id = a.student_id JOIN jobs j ON j.id = a.job_id ORDER BY a.applied_at DESC')->fetchAll();
        $drives = $pdo->query('SELECT id, company, role, salary, location, eligibility, skills, apply_deadline AS deadline, status FROM jobs ORDER BY created_at DESC')->fetchAll();
        respond(['ok' => true, 'stats' => $stats, 'companies' => $companies, 'students' => $students, 'applications' => $applications, 'drives' => $drives]);
    }

    if ($action === 'admin-drive-save') {
        requireAdmin();
        $company = clean($data['company'] ?? '');
        $role = clean($data['role'] ?? '');
        if ($company === '' || $role === '') {
            respond(['ok' => false, 'message' => 'Company name and job role are required.'], 422);
        }
        $id = clean($data['id'] ?? '') ?: makeJobId($company, $role);
        $status = in_array(clean($data['status'] ?? 'open'), ['open', 'closed'], true) ? clean($data['status']) : 'open';
        $stmt = $pdo->prepare('INSERT INTO jobs (id, company, role, salary, location, eligibility, skills, apply_deadline, description, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE company = VALUES(company), role = VALUES(role), salary = VALUES(salary), location = VALUES(location), eligibility = VALUES(eligibility), skills = VALUES(skills), apply_deadline = VALUES(apply_deadline), description = VALUES(description), status = VALUES(status)');
        $stmt->execute([$id, $company, $role, clean($data['salary'] ?? ''), clean($data['location'] ?? ''), clean($data['eligibility'] ?? ''), clean($data['skills'] ?? ''), clean($data['deadline'] ?? '') ?: null, clean($data['description'] ?? ''), $status]);
        respond(['ok' => true, 'message' => 'Placement drive saved.']);
    }

    if ($action === 'admin-company-status') {
        requireAdmin();
        $status = clean($data['status'] ?? '');
        if (!in_array($status, ['approved', 'rejected', 'pending'], true)) {
            respond(['ok' => false, 'message' => 'Invalid company status.'], 422);
        }
        $stmt = $pdo->prepare('UPDATE companies SET status = ? WHERE id = ?');
        $stmt->execute([$status, (int) ($data['companyId'] ?? 0)]);
        respond(['ok' => true, 'message' => 'Company registration updated.']);
    }

    if ($action === 'admin-delete-company') {
        requireAdmin();
        $companyId = (int) ($data['companyId'] ?? 0);
        $pdo->prepare('DELETE FROM jobs WHERE company_id = ?')->execute([$companyId]);
        $stmt = $pdo->prepare('DELETE FROM companies WHERE id = ?');
        $stmt->execute([$companyId]);
        respond(['ok' => true, 'message' => 'Company removed.']);
    }

    $studentId = requireStudent();

    if ($action === 'profile') {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $stmt = $pdo->prepare('SELECT id, name, email, phone, branch, skills, summary FROM students WHERE id = ?');
            $stmt->execute([$studentId]);
            respond(['ok' => true, 'profile' => $stmt->fetch()]);
        }

        $stmt = $pdo->prepare('UPDATE students SET name = ?, phone = ?, branch = ?, skills = ?, summary = ? WHERE id = ?');
        $stmt->execute([
            clean($data['name'] ?? ''),
            clean($data['phone'] ?? ''),
            clean($data['branch'] ?? ''),
            clean($data['skills'] ?? ''),
            clean($data['summary'] ?? ''),
            $studentId,
        ]);
        respond(['ok' => true, 'message' => 'Profile saved.']);
    }

    if ($action === 'applications') {
        $stmt = $pdo->prepare('SELECT a.id, j.company, j.role, j.salary, j.location, j.id AS jobId, a.status, a.applied_at AS appliedOn FROM applications a JOIN jobs j ON j.id = a.job_id WHERE a.student_id = ? ORDER BY a.applied_at DESC');
        $stmt->execute([$studentId]);
        respond(['ok' => true, 'applications' => $stmt->fetchAll()]);
    }

    if ($action === 'apply') {
        $jobId = clean($data['jobId'] ?? '');
        if ($jobId === '') {
            respond(['ok' => false, 'message' => 'A valid job is required.'], 422);
        }

        $existing = $pdo->prepare('SELECT id FROM applications WHERE student_id = ? AND job_id = ?');
        $existing->execute([$studentId, $jobId]);
        if ($existing->fetch()) {
            respond(['ok' => false, 'message' => 'You have already applied to this job.'], 409);
        }

        $stmt = $pdo->prepare('INSERT INTO applications (student_id, job_id) SELECT ?, id FROM jobs WHERE id = ? AND status = "open"');
        $stmt->execute([$studentId, $jobId]);
        if ($stmt->rowCount() === 0) {
            respond(['ok' => false, 'message' => 'This job is unavailable or you have already applied.'], 409);
        }
        respond(['ok' => true, 'message' => 'Application submitted successfully.']);
    }

    respond(['ok' => false, 'message' => 'Unknown action.'], 404);
} catch (PDOException $error) {
    if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
        respond(['ok' => false, 'message' => 'An account with this email already exists. Please log in instead.'], 409);
    }

    $mysqlCode = (int) ($error->errorInfo[1] ?? 0);
    if (in_array($mysqlCode, [1045, 1049, 2002, 2003], true)) {
        respond(['ok' => false, 'message' => 'MySQL is not reachable. Start MySQL in XAMPP and check DB_USER/DB_PASS in db.php.'], 503);
    }

    respond(['ok' => false, 'message' => 'Database unavailable. Import schema.sql and check db.php settings.'], 500);
} catch (Throwable $error) {
    respond(['ok' => false, 'message' => 'Unexpected server error.'], 500);
}
