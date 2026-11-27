<?php
declare(strict_types=1);
$config = require dirname(__DIR__) . '/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
}
try {
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $config['host'], $config['port'], $config['database'], $config['charset']);
    $pdo = new PDO($dsn, $config['username'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    require_once __DIR__ . '/schema.php';
    avelia_install($pdo);
} catch (Throwable $exception) {
    http_response_code(503);
    $dbError = $exception->getMessage();
}
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $page, array $params=[]): string { return 'index.php?' . http_build_query(['page'=>$page] + $params); }
function current_user(PDO $pdo): ?array {
    if (empty($_SESSION['user_id'])) return null;
    $stmt=$pdo->prepare('SELECT u.id,u.name,u.email,r.name AS role, COALESCE(sp.avatar_color,tp.avatar_color,"#DCE8FF") AS avatar_color, COALESCE(sp.bio,tp.bio,"") AS bio, COALESCE(sp.avatar_path,tp.avatar_path) AS avatar_path, COALESCE(sp.cover_path,tp.cover_path) AS cover_path, COALESCE(sp.birth_date,tp.birth_date) AS birth_date, COALESCE(sp.city,tp.city) AS city, sp.approval_status, sg.code AS group_code, sg.id AS group_id, s.code AS specialty_code, s.title AS specialty_title FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN teacher_profiles tp ON tp.user_id=u.id LEFT JOIN student_groups sg ON sg.id=sp.group_id LEFT JOIN specialties s ON s.id=sg.specialty_id WHERE u.id=? AND u.is_active=1');
    $stmt->execute([$_SESSION['user_id']]); return $stmt->fetch() ?: null;
}
function csrf_field(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">'; }
function verify_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Срок действия формы истёк. Обновите страницу.'); } }
function require_login(): void { if (empty($_SESSION['user_id'])) { header('Location: index.php?page=login'); exit; } }
