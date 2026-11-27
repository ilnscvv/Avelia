<?php
require __DIR__ . '/includes/bootstrap.php';
if (isset($dbError)) { ?>    <!doctype html>
    <html lang="ru">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Avelia — подключение БД</title>
    <link rel="stylesheet" href="assets/css/style.css?v=10.1">

    <body class="setup-body">
        <main class="setup-card">
            <div class="brand-mark" aria-label="Avelia"><i></i><i></i><i></i></div>
            <h1>Не удалось подключиться к MySQL</h1>
            <p>Проверь, что MySQL запущен в XAMPP, база <b>courses</b> существует, а настройки в <code>config.php</code>
                верны.</p>
            <details>
                <summary>Техническая информация</summary>
                <pre><?= e($dbError) ?></pre>
            </details>
            <p>Таблицы создаются автоматически после успешного подключения.</p>
        </main>
    </body>

    </html><?php exit;
}
$page = $_GET['page'] ?? 'dashboard';
$user = current_user($pdo);
$role = $user['role'] ?? '';
$notice = '';
if (isset($_GET['download_submission'])) {
    require_login();
    $sid = (int) $_GET['download_submission'];
    $q = $pdo->prepare('SELECT ls.*,l.title lesson_title,m.course_id,c.title course_title,c.teacher_id,u.name student_name FROM lesson_submissions ls JOIN lessons l ON l.id=ls.lesson_id JOIN modules m ON m.id=l.module_id JOIN courses c ON c.id=m.course_id JOIN users u ON u.id=ls.user_id WHERE ls.id=?');
    $q->execute([$sid]);
    $fileRow = $q->fetch();
    $allowedDownload = false;
    if ($fileRow) {
        if (($user['role'] ?? '') === 'admin')
            $allowedDownload = true;
        elseif (($user['role'] ?? '') === 'student' && (int) $fileRow['user_id'] === (int) $user['id'])
            $allowedDownload = true;
        elseif (($user['role'] ?? '') === 'teacher') {
            $own = $pdo->prepare('SELECT 1 FROM courses c WHERE c.id=? AND EXISTS(SELECT 1 FROM course_specialties cs JOIN teacher_specialties ts ON ts.specialty_id=cs.specialty_id WHERE cs.course_id=c.id AND ts.teacher_id=?)');
            $own->execute([$fileRow['course_id'], $user['id'], $user['id']]);
            $allowedDownload = (bool) $own->fetchColumn();
        }
    }
    $base = realpath(__DIR__ . '/assets/uploads/submissions');
    $target = ($allowedDownload && $base && $fileRow) ? realpath(__DIR__ . '/' . $fileRow['stored_path']) : false;
    if (!$allowedDownload || !$target || !$base || !str_starts_with($target, $base . DIRECTORY_SEPARATOR) || !is_file($target)) {
        http_response_code(404);
        exit('Файл не найден или доступ запрещён.');
    }
    $downloadName = str_replace(["\\", "\"", "\r", "\n"], '_', basename($fileRow['original_name']));
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($target));
    header("Content-Disposition: attachment; filename=\"file\"; filename*=UTF-8''" . rawurlencode($downloadName));
    header('X-Content-Type-Options: nosniff');
    readfile($target);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'submit_assignment') {
        require_login();
        if (($user['role'] ?? '') !== 'student') { http_response_code(403); exit('Недостаточно прав.'); }
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $answer = trim((string)($_POST['answer'] ?? ''));
        $check = $pdo->prepare("SELECT a.id,a.course_id FROM assignments a JOIN enrollments en ON en.course_id=a.course_id AND en.user_id=? WHERE a.id=?");
        $check->execute([$user['id'], $assignmentId]);
        $assignment = $check->fetch();
        if (!$assignment || $answer === '' || mb_strlen($answer) > 12000) {
            header('Location: '.url('tasks',['invalid'=>1])); exit;
        }
        $save = $pdo->prepare("INSERT INTO submissions(assignment_id,user_id,answer) VALUES(?,?,?) ON DUPLICATE KEY UPDATE answer=VALUES(answer),submitted_at=CURRENT_TIMESTAMP");
        $save->execute([$assignmentId,$user['id'],$answer]);
        header('Location: '.url('tasks',['sent'=>1])); exit;
    }
    if ($action === 'grade_assignment') {
        require_login();
        if (($user['role'] ?? '') !== 'teacher' && ($user['role'] ?? '') !== 'admin') { http_response_code(403); exit('Недостаточно прав.'); }
        $submissionId = (int)($_POST['submission_id'] ?? 0);
        $score = filter_var($_POST['score'] ?? null, FILTER_VALIDATE_FLOAT);
        $feedback = trim((string)($_POST['feedback'] ?? ''));
        $check = $pdo->prepare("SELECT sub.id,c.id course_id FROM submissions sub JOIN assignments a ON a.id=sub.assignment_id JOIN courses c ON c.id=a.course_id WHERE sub.id=? AND (?='admin' OR EXISTS(SELECT 1 FROM course_specialties cs JOIN teacher_specialties ts ON ts.specialty_id=cs.specialty_id WHERE cs.course_id=c.id AND ts.teacher_id=?))");
        $check->execute([$submissionId,$user['role'],$user['id']]);
        if (!$check->fetch() || $score === false || $score < 0 || $score > 100 || mb_strlen($feedback) > 3000) {
            header('Location: '.url('teacher',['grade_error'=>1])); exit;
        }
        $pdo->prepare("INSERT INTO grades(submission_id,teacher_id,score,feedback) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE teacher_id=VALUES(teacher_id),score=VALUES(score),feedback=VALUES(feedback),graded_at=CURRENT_TIMESTAMP")
            ->execute([$submissionId,$user['id'],$score,$feedback !== '' ? $feedback : null]);
        header('Location: '.url('teacher',['graded'=>1])); exit;
    }
    if (in_array($action, ['save_attendance','add_event','add_resource','issue_certificate'], true)) {
        require_login();
        if (!in_array(($user['role'] ?? ''), ['teacher','admin'], true)) { http_response_code(403); exit('Недостаточно прав.'); }
        if ($action === 'save_attendance') {
            $groupId=(int)($_POST['group_id']??0); $date=$_POST['lesson_date']??date('Y-m-d');
            $dateOk=(bool)preg_match('/^\d{4}-\d{2}-\d{2}$/',$date);
            $groupCheck=$pdo->prepare("SELECT sg.id,sg.specialty_id FROM student_groups sg WHERE sg.id=? AND (?='admin' OR EXISTS(SELECT 1 FROM teacher_specialties ts WHERE ts.teacher_id=? AND ts.specialty_id=sg.specialty_id))");
            $groupCheck->execute([$groupId,$user['role'],$user['id']]); $g=$groupCheck->fetch();
            if(!$g||!$dateOk){header('Location: '.url($user['role']==='admin'?'admin':'teacher',['attendance_error'=>1]));exit;}
            $students=$pdo->prepare("SELECT sp.user_id FROM student_profiles sp JOIN users u ON u.id=sp.user_id JOIN roles r ON r.id=u.role_id WHERE sp.group_id=? AND r.name='student'");$students->execute([$groupId]);
            $save=$pdo->prepare("INSERT INTO attendance_records(student_id,group_id,lesson_date,status,comment,teacher_id) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE group_id=VALUES(group_id),status=VALUES(status),comment=VALUES(comment),teacher_id=VALUES(teacher_id)");
            foreach($students->fetchAll(PDO::FETCH_COLUMN) as $sid){$st=$_POST['status'][$sid]??'present';if(!in_array($st,['present','late','absent'],true))$st='present';$cm=trim((string)($_POST['comment'][$sid]??''));$save->execute([$sid,$groupId,$date,$st,mb_substr($cm,0,500)?:null,$user['id']]);}
            header('Location: '.url($user['role']==='admin'?'admin':'teacher',['attendance_saved'=>1,'group_id'=>$groupId,'date'=>$date]));exit;
        }
        if ($user['role']!=='admin') { http_response_code(403); exit('Только администратор может публиковать общие ресурсы.'); }
        if($action==='add_event'){$title=trim((string)($_POST['title']??''));$date=trim((string)($_POST['event_date']??''));$location=trim((string)($_POST['location']??''));$desc=trim((string)($_POST['description']??''));if($title!==''&&mb_strlen($title)<=190&&strtotime($date)&&mb_strlen($desc)<=3000){$pdo->prepare('INSERT INTO college_events(title,event_date,location,description,created_by) VALUES(?,?,?,?,?)')->execute([$title,date('Y-m-d H:i:s',strtotime($date)),mb_substr($location,0,190)?:null,$desc?:null,$user['id']]);}header('Location: '.url('admin',['event_added'=>1]));exit;}
        if($action==='add_resource'){$title=trim((string)($_POST['title']??''));$category=trim((string)($_POST['category']??'Материалы'));$url=trim((string)($_POST['resource_url']??''));$desc=trim((string)($_POST['description']??''));if($title!==''&&filter_var($url,FILTER_VALIDATE_URL)&&in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)&&mb_strlen($title)<=190&&mb_strlen($desc)<=3000){$pdo->prepare('INSERT INTO library_resources(title,category,resource_url,description,created_by) VALUES(?,?,?,?,?)')->execute([$title,mb_substr($category,0,90),$url,$desc?:null,$user['id']]);}header('Location: '.url('admin',['resource_added'=>1]));exit;}
        if($action==='issue_certificate'){$studentId=(int)($_POST['student_id']??0);$title=trim((string)($_POST['certificate_title']??''));$date=$_POST['issued_at']??date('Y-m-d');$note=trim((string)($_POST['note']??''));$valid=$pdo->prepare("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name='student'");$valid->execute([$studentId]);if($valid->fetchColumn()&&$title!==''&&mb_strlen($title)<=190&&strtotime($date)){$code='AVELIA-'.strtoupper(bin2hex(random_bytes(4)));$pdo->prepare('INSERT INTO certificates(student_id,title,issued_at,code,note,created_by) VALUES(?,?,?,?,?,?)')->execute([$studentId,$title,date('Y-m-d',strtotime($date)),$code,mb_substr($note,0,500)?:null,$user['id']]);}header('Location: '.url('admin',['certificate_added'=>1]));exit;}
    }
    if ($action === 'support_message') {
        require_login();
        $message = trim((string)($_POST['message'] ?? ''));
        if ($message !== '' && mb_strlen($message) <= 3000) {
            if (($user['role'] ?? '') === 'admin') {
                $recipient = (int)($_POST['recipient_id'] ?? 0);
                $valid = $pdo->prepare("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name IN ('student','teacher') AND EXISTS (SELECT 1 FROM support_messages sm WHERE sm.sender_id=u.id AND sm.recipient_id=?)");
                $valid->execute([$recipient, $user['id']]);
                if ($valid->fetchColumn()) $pdo->prepare('INSERT INTO support_messages(sender_id,recipient_id,message) VALUES(?,?,?)')->execute([$user['id'],$recipient,$message]);
                header('Location: '.url('support',['with'=>$recipient])); exit;
            } else {
                $adminId = (int)$pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='admin' ORDER BY u.id LIMIT 1")->fetchColumn();
                if ($adminId) $pdo->prepare('INSERT INTO support_messages(sender_id,recipient_id,message) VALUES(?,?,?)')->execute([$user['id'],$adminId,$message]);
            }
        }
        header('Location: '.url('support')); exit;
    }
    if ($action === 'login') {
        $stmt = $pdo->prepare('SELECT u.id,u.password_hash,u.is_active FROM users u WHERE u.email=?');
        $stmt->execute([trim($_POST['email'] ?? '')]);
        $row = $stmt->fetch();
        if ($row && $row['is_active'] && password_verify($_POST['password'] ?? '', $row['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $row['id'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $pdo->prepare('INSERT INTO activity_log(user_id,action,details) VALUES(?,?,?)')->execute([$row['id'], 'Вход в аккаунт', 'Успешная авторизация']);
            header('Location: index.php');
            exit;
        }
        $notice = 'Неверный email или пароль.';
        $page = 'login';
    }
    if ($action === 'register') {
        $name = trim($_POST['name'] ?? '');
        $email = mb_strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            $notice = 'Проверь имя, email и пароль (не менее 8 символов).';
            $page = 'register';
        } else {
            try {
                $roleId = (int) $pdo->query("SELECT id FROM roles WHERE name='student'")->fetchColumn();
                $ins = $pdo->prepare('INSERT INTO users(role_id,name,email,password_hash) VALUES(?,?,?,?)');
                $ins->execute([$roleId, $name, $email, password_hash($password, PASSWORD_DEFAULT)]);
                $newId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO student_profiles(user_id,bio,avatar_color) VALUES(?,?,?)')->execute([$newId, 'Новый участник Avelia', '#DCE8FF']);
                session_regenerate_id(true);
                $_SESSION['user_id'] = $newId;
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                header('Location: index.php?page=dashboard&registered=1');
                exit;
            } catch (PDOException $ex) {
                $notice = 'Аккаунт с таким email уже существует.';
                $page = 'register';
            }
        }
    }
    if ($action === 'assign_group') {
        require_login();
        if (($user['role'] ?? '') !== 'admin') {
            http_response_code(403);
            exit('Недостаточно прав.');
        }
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $check = $pdo->prepare("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name='student'");
        $check->execute([$studentId]);
        if ($check->fetchColumn()) {
            $g = $pdo->prepare('SELECT id,specialty_id FROM student_groups WHERE id=?');
            $g->execute([$groupId]);
            $group = $g->fetch();
            if ($group) {
                $pdo->prepare("UPDATE student_profiles SET group_id=?,approval_status='assigned' WHERE user_id=?")->execute([$groupId, $studentId]);
                $pdo->prepare('DELETE en FROM enrollments en LEFT JOIN course_specialties cs ON cs.course_id=en.course_id AND cs.specialty_id=? WHERE en.user_id=? AND cs.course_id IS NULL')->execute([$group['specialty_id'], $studentId]);
                $pdo->prepare('INSERT IGNORE INTO enrollments(user_id,course_id) SELECT ?,course_id FROM course_specialties WHERE specialty_id=?')->execute([$studentId, $group['specialty_id']]);
                $pdo->prepare('INSERT INTO activity_log(user_id,action,details) VALUES(?,?,?)')->execute([$studentId, 'Назначение учебной группы', 'Группа назначена администратором Avelia']);
            }
        }
        header('Location: index.php?page=admin&assigned=1');
        exit;
    }
    if ($action === 'save_profile') {
        require_login();
        $name = trim($_POST['name'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        $birth = trim($_POST['birth_date'] ?? '');
        $city = trim($_POST['city'] ?? '');
        if (mb_strlen($name) < 2 || ($birth !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth) || $birth > date('Y-m-d')))) {
            $notice = 'Проверь имя и дату рождения.';
            $page = 'profile';
        } else {
            $uploadDir = __DIR__ . '/assets/uploads';
            if (!is_dir($uploadDir))
                mkdir($uploadDir, 0755, true);
            $paths = ['avatar' => $user['avatar_path'] ?? null, 'cover' => $user['cover_path'] ?? null];
            foreach (['avatar' => 'avatar_file', 'cover' => 'cover_file'] as $kind => $field) {
                if (!empty($_FILES[$field]['name']) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $file = $_FILES[$field];
                    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
                        $notice = 'Фото должно быть не больше 5 МБ.';
                        $page = 'profile';
                        break;
                    }
                    $info = @getimagesize($file['tmp_name']);
                    $mime = $info['mime'] ?? '';
                    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
                    if (!$ext) {
                        $notice = 'Поддерживаются только JPG, PNG и WEBP.';
                        $page = 'profile';
                        break;
                    }
                    $filename = $kind . '_' . $user['id'] . '_' . bin2hex(random_bytes(8)) . '.jpg';
                    $saved = false; $savedName = $filename;
                    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                        $raw = @file_get_contents($file['tmp_name']);
                        $source = $raw !== false ? @imagecreatefromstring($raw) : false;
                        if ($source) {
                            $sw = imagesx($source); $sh = imagesy($source);
                            if ($sw * $sh <= 25000000) {
                                $maxW = $kind === 'avatar' ? 700 : 1800;
                                $maxH = $kind === 'avatar' ? 700 : 1000;
                                $scale = min(1, $maxW / max(1, $sw), $maxH / max(1, $sh));
                                $dw = max(1, (int)round($sw * $scale)); $dh = max(1, (int)round($sh * $scale));
                                $dest = imagecreatetruecolor($dw, $dh);
                                $white = imagecolorallocate($dest, 255, 255, 255); imagefill($dest, 0, 0, $white);
                                imagecopyresampled($dest, $source, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
                                $saved = imagejpeg($dest, $uploadDir . '/' . $filename, 82);
                                imagedestroy($dest);
                            }
                            imagedestroy($source);
                        }
                    }
                    if (!$saved) {
                        $savedName = $kind . '_' . $user['id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                        $saved = move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $savedName);
                    }
                    if ($saved) {
                        $paths[$kind] = 'assets/uploads/' . $savedName;
                    } else {
                        $notice = 'Не удалось сохранить изображение. Проверь права на папку assets/uploads.';
                        $page = 'profile';
                        break;
                    }
                }
            }
            if ($page !== 'profile' || $notice === '') {
                $pdo->prepare('UPDATE users SET name=? WHERE id=?')->execute([$name, $user['id']]);
                $table = ($user['role'] ?? '') === 'teacher' ? 'teacher_profiles' : 'student_profiles';
                if ($table === 'teacher_profiles')
                    $pdo->prepare('INSERT IGNORE INTO teacher_profiles(user_id,bio,avatar_color) VALUES(?,?,?)')->execute([$user['id'], $bio, $user['avatar_color']]);
                else
                    $pdo->prepare('INSERT IGNORE INTO student_profiles(user_id,bio,avatar_color) VALUES(?,?,?)')->execute([$user['id'], $bio, $user['avatar_color']]);
                $pdo->prepare("UPDATE {$table} SET bio=?,birth_date=?,city=?,avatar_path=?,cover_path=? WHERE user_id=?")->execute([$bio, $birth !== '' ? $birth : null, $city !== '' ? $city : null, $paths['avatar'], $paths['cover'], $user['id']]);
                $pdo->prepare('INSERT INTO activity_log(user_id,action,details) VALUES(?,?,?)')->execute([$user['id'], 'Обновление профиля', 'Изменены личные данные и оформление профиля']);
                header('Location: index.php?page=profile&saved=1');
                exit;
            }
        }
    }
    if ($action === 'submit_lesson') {
        require_login();
        if (($user['role'] ?? '') !== 'student') {
            http_response_code(403);
            exit('Отправлять работы может только студент.');
        }
        $lessonId = (int) ($_POST['lesson_id'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');
        $check = $pdo->prepare('SELECT l.id,m.course_id,c.title FROM lessons l JOIN modules m ON m.id=l.module_id JOIN courses c ON c.id=m.course_id JOIN enrollments en ON en.course_id=c.id AND en.user_id=? WHERE l.id=? AND c.is_published=1');
        $check->execute([$user['id'], $lessonId]);
        $lessonAccess = $check->fetch();
        if (!$lessonAccess) {
            http_response_code(403);
            exit('Этот урок не входит в твой учебный план.');
        }
        $file = $_FILES['work_file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) $file['size'] < 1 || (int) $file['size'] > 15 * 1024 * 1024) {
            $notice = 'Прикрепи файл размером не более 15 МБ.';
            $page = 'course';
            $_GET['id'] = $lessonAccess['course_id'];
        } else {
            $allowedExt = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf', 'zip', 'rar', '7z', 'png', 'jpg', 'jpeg', 'webp'];
            $original = basename(str_replace('\\', '/', (string) $file['name']));
            $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']) ?: 'application/octet-stream';
            if (!in_array($ext, $allowedExt, true) || in_array($mime, ['text/x-php', 'application/x-php', 'application/x-httpd-php', 'text/html'], true)) {
                $notice = 'Этот тип файла не поддерживается.';
                $page = 'course';
                $_GET['id'] = $lessonAccess['course_id'];
            } else {
                $dir = __DIR__ . '/assets/uploads/submissions';
                if (!is_dir($dir))
                    mkdir($dir, 0755, true);
                $stored = bin2hex(random_bytes(18)) . '.' . $ext;
                if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
                    $notice = 'Не удалось сохранить файл. Проверь права на папку uploads.';
                    $page = 'course';
                    $_GET['id'] = $lessonAccess['course_id'];
                } else {
                    $pdo->prepare("INSERT INTO lesson_submissions(lesson_id,user_id,original_name,stored_path,mime_type,file_size,comment,status) VALUES(?,?,?,?,?,?,?,'submitted')")->execute([$lessonId, $user['id'], $original, 'assets/uploads/submissions/' . $stored, $mime, (int) $file['size'], $comment !== '' ? $comment : null]);
                    $pdo->prepare('INSERT INTO activity_log(user_id,action,details) VALUES(?,?,?)')->execute([$user['id'], 'Отправка работы', mb_substr('Урок: ' . $lessonAccess['title'], 0, 250)]);
                    header('Location: index.php?page=course&id=' . (int) $lessonAccess['course_id'] . '&submitted=1');
                    exit;
                }
            }
        }
    }
    if ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: index.php?page=login');
        exit;
    }
    if ($action === 'enroll') {
        require_login();
        http_response_code(403);
        exit('Запись на курсы недоступна: учебный план назначается колледжем.');
        $cid = (int) ($_POST['course_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id FROM courses WHERE id=? AND is_published=1');
        $stmt->execute([$cid]);
        if ($stmt->fetch()) {
            $pdo->prepare('INSERT IGNORE INTO enrollments(user_id,course_id) VALUES(?,?)')->execute([$user['id'], $cid]);
            $pdo->prepare('INSERT INTO activity_log(user_id,action,details) VALUES(?,?,?)')->execute([$user['id'], 'Запись на курс', 'Курс #' . $cid]);
            header('Location: ' . url('course', ['id' => $cid, 'joined' => 1]));
            exit;
        }
    }
    if ($action === 'complete_lesson') {
        require_login();
        if (($user['role'] ?? '') !== 'student') {
            http_response_code(403);
            exit('Отмечать прохождение уроков может только студент.');
        }
        $lid = (int) ($_POST['lesson_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT l.id FROM lessons l JOIN modules m ON m.id=l.module_id JOIN enrollments en ON en.course_id=m.course_id WHERE l.id=? AND en.user_id=?');
        $stmt->execute([$lid, $user['id']]);
        if ($stmt->fetch())
            $pdo->prepare('INSERT IGNORE INTO lesson_progress(user_id,lesson_id) VALUES(?,?)')->execute([$user['id'], $lid]);
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
        exit;
    }
}
$user = current_user($pdo);
if ($page === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php?page=login');
    exit;
}
$publicPages = ['login', 'register'];
if (!$user && !in_array($page, $publicPages, true)) {
    $page = 'login';
}
if ($user && in_array($page, ['login', 'register'], true))
    $page = 'dashboard';
$role = $user['role'] ?? 'student';
if ($user && $role === 'student' && $page === 'catalog') {
    $page = 'my-courses';
}
if ($user && $role !== 'student' && $page === 'my-courses') {
    $page = 'catalog';
}
$allowed = ['dashboard', 'catalog', 'my-courses', 'course', 'profile', 'progress', 'tasks', 'schedule', 'announcements', 'teacher', 'admin', 'support', 'attendance', 'certificates', 'college-events', 'library', 'login', 'register'];
if (!in_array($page, $allowed, true))
    $page = 'dashboard';
if (in_array($page, ['attendance','certificates','college-events','library'], true) && $role !== 'student') $page = 'dashboard';
if (in_array($page, ['teacher'], true) && !in_array($role, ['teacher', 'admin'], true))
    $page = 'dashboard';
if ($page === 'support' && !in_array($role, ['student','teacher','admin'], true)) $page = 'dashboard';
if ($page === 'admin' && $role !== 'admin')
    $page = 'dashboard';
$titleMap = ['dashboard' => 'Главная', 'catalog' => 'Каталог курсов', 'my-courses' => 'Мои курсы', 'course' => 'Курс', 'profile' => 'Профиль', 'progress' => 'Мой прогресс', 'tasks' => 'Задания', 'schedule' => 'Расписание', 'announcements' => 'Объявления', 'teacher' => 'Кабинет преподавателя', 'admin' => 'Администрирование', 'support' => 'Центр поддержки', 'attendance' => 'Посещаемость', 'certificates' => 'Сертификаты', 'college-events' => 'События колледжа', 'library' => 'Библиотека', 'login' => 'Вход', 'register' => 'Регистрация'];
$title = $titleMap[$page] ?? 'Avelia';
$courseId = (int) ($_GET['id'] ?? 0);
$courseStmt = $pdo->prepare('SELECT c.*,u.name AS teacher_name,tp.avatar_path AS teacher_avatar FROM courses c LEFT JOIN users u ON u.id=c.teacher_id LEFT JOIN teacher_profiles tp ON tp.user_id=u.id WHERE c.id=? AND c.is_published=1');
$courseStmt->execute([$courseId]);
$course = $page === 'course' ? $courseStmt->fetch() : null;
if ($page === 'course' && $course && $role === 'student') {
    $access = $pdo->prepare('SELECT 1 FROM enrollments WHERE user_id=? AND course_id=?');
    $access->execute([$user['id'], $courseId]);
    if (!$access->fetchColumn())
        $course = null;
}
if ($page === 'course' && !$course)
    $page = $role === 'student' ? 'my-courses' : 'catalog';
$enrolled = [];
$stats = ['courses' => 0, 'lessons' => 0, 'hours' => 0, 'grade' => '—'];
$courseProgress = [];
if ($user && $role === 'student') {
    $st = $pdo->prepare('SELECT c.*,u.name teacher_name,en.enrolled_at FROM enrollments en JOIN courses c ON c.id=en.course_id LEFT JOIN users u ON u.id=c.teacher_id WHERE en.user_id=? ORDER BY en.enrolled_at DESC');
    $st->execute([$user['id']]);
    $enrolled = $st->fetchAll();
    $stats['courses'] = count($enrolled);
    $st = $pdo->prepare('SELECT COUNT(*) FROM lesson_progress WHERE user_id=?');
    $st->execute([$user['id']]);
    $stats['lessons'] = (int) $st->fetchColumn();
    $stats['hours'] = round($stats['lessons'] * 0.35, 1);
    $st = $pdo->prepare('SELECT AVG(g.score)/20 FROM grades g JOIN submissions s ON s.id=g.submission_id WHERE s.user_id=?');
    $st->execute([$user['id']]);
    $avg = $st->fetchColumn();
    $stats['grade'] = $avg ? number_format((float) $avg, 1) : '—';
    foreach ($enrolled as $ec) {
        $q = $pdo->prepare('SELECT COUNT(*) FROM lessons l JOIN modules m ON m.id=l.module_id WHERE m.course_id=?');
        $q->execute([$ec['id']]);
        $total = (int) $q->fetchColumn();
        $q = $pdo->prepare('SELECT COUNT(*) FROM lesson_progress lp JOIN lessons l ON l.id=lp.lesson_id JOIN modules m ON m.id=l.module_id WHERE m.course_id=? AND lp.user_id=?');
        $q->execute([$ec['id'], $user['id']]);
        $done = (int) $q->fetchColumn();
        $courseProgress[$ec['id']] = ['total' => $total, 'done' => $done, 'percent' => $total ? min(100, (int) round($done / $total * 100)) : 0];
    }
}
$search = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');
$level = trim($_GET['level'] ?? '');
$sql = 'SELECT c.*,u.name teacher_name FROM courses c LEFT JOIN users u ON u.id=c.teacher_id WHERE c.is_published=1';
$args = [];
if ($user && $role === 'student') {
    $sql .= ' AND EXISTS(SELECT 1 FROM enrollments own WHERE own.course_id=c.id AND own.user_id=?)';
    $args[] = $user['id'];
}
if ($search !== '') {
    $sql .= ' AND (c.title LIKE ? OR c.description LIKE ? OR u.name LIKE ?)';
    array_push($args, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
}
if ($category !== '') {
    $sql .= ' AND c.category=?';
    $args[] = $category;
}
if ($level !== '') {
    $sql .= ' AND c.level=?';
    $args[] = $level;
}
$sql .= ' ORDER BY c.id';
$st = $pdo->prepare($sql);
$st->execute($args);
$catalog = $st->fetchAll();
$categories = $pdo->query('SELECT DISTINCT category FROM courses WHERE is_published=1 ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
function app_asset(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '')
        return 'assets/img/hero-classroom.png';
    if (preg_match('~^(https?://|data:)~i', $path))
        return $path;
    $base = str_replace('\\\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = $base === '/' ? '' : rtrim($base, '/');
    return $base . '/' . ltrim($path, '/');
}
function photo(?string $src): string
{
    return app_asset($src ?: 'assets/img/hero-classroom.png');
}
function course_photo(array $course): string
{
    $local = 'assets/img/course-' . str_pad((string)(((int)($course['id'] ?? 1) - 1) % 25 + 1), 2, '0', STR_PAD_LEFT) . '.jpg';
    return is_file(__DIR__ . '/' . $local) ? app_asset($local) : photo($course['image_url'] ?? null);
}
function render_course_card(array $c, array $enrolledIds = [], int $index = 0): void
{
    $joined = in_array((int) $c['id'], $enrolledIds, true);
    $courseImage = course_photo($c);
    $loading = $index < 2 ? 'eager' : 'lazy'; ?>
    <article class="course-card"><a class="course-image" href="<?= url('course', ['id' => $c['id']]) ?>"><img
                src="<?= e($courseImage) ?>" alt="Обложка курса <?= e($c['title']) ?>" loading="<?= $loading ?>" decoding="async" fetchpriority="<?= $index === 0 ? 'high' : 'auto' ?>"
                onerror="this.onerror=null;this.src='<?= e(app_asset('assets/img/course-placeholder.svg')) ?>'"><span class="image-shade"></span><span
                class="course-category"><?= e($c['category']) ?></span><span class="image-arrow">↗</span></a>
        <div class="course-card-content">
            <div class="card-meta"><span><?= e($c['level']) ?></span><span>★ <?= e($c['rating']) ?></span></div>
            <h3><a href="<?= url('course', ['id' => $c['id']]) ?>"><?= e($c['title']) ?></a></h3>
            <p><?= e($c['description']) ?></p>
            <div class="course-card-info"><span>▤ <?= (int) $c['lessons_count'] ?> уроков</span><span>◷ <?= e($c['hours']) ?>
                    ч</span></div>
            <div class="course-card-footer"><span><?= e($c['teacher_name'] ?? 'Команда Avelia') ?></span><a
                    href="<?= url('course', ['id' => $c['id']]) ?>"><?= $joined ? 'Мой курс' : 'Подробнее' ?> →</a></div>
        </div>
    </article>
<?php }
$enrolledIds = array_map('intval', array_column($enrolled, 'id'));
$activityDays = [];
if ($user) {
    $activityStmt = $pdo->prepare('SELECT DATE(event_time) event_day FROM (SELECT completed_at event_time FROM lesson_progress WHERE user_id=? UNION ALL SELECT created_at event_time FROM activity_log WHERE user_id=?) events WHERE event_time>=DATE_SUB(CURDATE(),INTERVAL 6 DAY)');
    $activityStmt->execute([$user['id'], $user['id']]);
    $activityDays = array_column($activityStmt->fetchAll(), 'event_day');
}
?>
<!doctype html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#f5f8ff">
    <title><?= e($title) ?> — Avelia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=10.1">
</head>

<body>
    <?php if ($page === 'register'): ?>
        <main class="login-page">
            <section class="login-visual">
                <div class="login-brand"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span> avelia</div>
                <div class="login-visual-copy"><span class="eyebrow">ТВОЁ НОВОЕ НАЧАЛО</span>
                    <h1>Открой для себя<br><em>новые знания.</em></h1>
                    <p>Создай аккаунт и собирай собственную траекторию обучения.</p>
                </div><img
                    src="https://images.unsplash.com/photo-1521737711867-e3b97375f902?auto=format&fit=crop&w=1300&q=85"
                    alt="Студенты за совместной работой">
            </section>
            <section class="login-panel">
                <div class="login-box">
                    <div class="eyebrow">ПРИСОЕДИНЯЙСЯ К AVELIA</div>
                    <h2>Создать аккаунт</h2>
                    <p>Регистрация ученика колледжа Avelia</p><?php if ($notice): ?>
                        <div class="alert"><?= e($notice) ?></div><?php endif; ?>
                    <form method="post" class="login-form"><?= csrf_field() ?><input type="hidden" name="action"
                            value="register"><label>Имя и фамилия<input name="name" required minlength="2"
                                placeholder="Как к тебе обращаться"></label><label>Email<input type="email" name="email"
                                required placeholder="name@example.com"></label><label>Пароль<input type="password"
                                name="password" required minlength="8" placeholder="Минимум 8 символов"></label><button
                            class="primary-button full-button">Отправить заявку на регистрацию
                            <span>→</span></button><small>После регистрации администратор назначит тебе учебную
                            группу.</small></form>
                    <p style="margin-top:18px"><a class="text-action" href="index.php?page=login">Уже есть аккаунт?
                            Войти</a></p>
                </div>
            </section>
        </main>
    <?php elseif ($page === 'login'): ?>
        <main class="login-page">
            <section class="login-visual">
                <div class="login-brand"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span> avelia</div>
                <div class="login-visual-copy"><span class="eyebrow">ТВОЯ УЧЕБНАЯ СРЕДА</span>
                    <h1>Учись сегодня.<br><em>Создавай завтра.</em></h1>
                    <p>Курсы, преподаватели и твой личный путь развития — в одном пространстве.</p>
                </div><img
                    src="https://images.unsplash.com/photo-1521737711867-e3b97375f902?auto=format&fit=crop&w=1300&q=85"
                    alt="Студенты за совместной работой">
            </section>
            <section class="login-panel">
                <div class="login-box">
                    <div class="eyebrow">С РАДОСТЬЮ ВИДИМ ТЕБЯ</div>
                    <h2>Добро пожаловать!</h2>
                    <p>Войди в свой аккаунт Avelia</p><?php if ($notice): ?>
                        <div class="alert"><?= e($notice) ?></div><?php endif; ?>
                    <form method="post" class="login-form"><?= csrf_field() ?><input type="hidden" name="action"
                            value="login"><label>Email<input type="email" name="email" required
                                placeholder="name@example.com" autocomplete="username"></label><label>Пароль<input
                                type="password" name="password" required placeholder="Твой пароль"
                                autocomplete="current-password"></label><button class="primary-button full-button">Войти в
                            платформу <span>→</span></button></form>
                    <p class="login-register-link"><a class="text-action" href="index.php?page=register">Нет аккаунта?
                            Создать аккаунт →</a></p>
                </div>
            </section>
        </main>
    <?php else: ?>
        <div class="app-shell">
            <aside class="sidebar" id="sidebar"><a class="brand" href="index.php"><span
                        class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span>avelia</span></a>
                <div class="nav-label">ПЛАТФОРМА</div>
                <nav class="nav-list"><a class="nav-link <?= $page === 'dashboard' ? 'active' : '' ?>"
                        href="index.php"><span>⌂</span>Главная</a><?php if ($role === 'student'): ?><a
                            class="nav-link <?= $page === 'my-courses' ? 'active' : '' ?>"
                            href="<?= url('my-courses') ?>"><span>▣</span>Мои дисциплины
                            <small><?= count($enrolled) ?></small></a><?php else: ?><a
                            class="nav-link <?= $page === 'catalog' ? 'active' : '' ?>" href="<?= url('catalog') ?>"><span>⌕</span>Каталог
                            курсов</a><?php endif; ?><?php if ($role === 'student'): ?><a
                            class="nav-link <?= $page === 'tasks' ? 'active' : '' ?>"
                            href="<?= url('tasks') ?>"><span>☷</span>Задания</a><a
                            class="nav-link <?= $page === 'progress' ? 'active' : '' ?>" href="<?= url('progress') ?>"><span>⌁</span>Мой
                            прогресс</a><a class="nav-link <?= $page === 'schedule' ? 'active' : '' ?>"
                            href="<?= url('schedule') ?>"><span>▦</span>Расписание</a><a class="nav-link <?= $page === 'attendance' ? 'active' : '' ?>" href="<?= url('attendance') ?>"><span>◷</span>Посещаемость</a><a class="nav-link <?= $page === 'certificates' ? 'active' : '' ?>" href="<?= url('certificates') ?>"><span>✧</span>Сертификаты</a><a class="nav-link <?= $page === 'college-events' ? 'active' : '' ?>" href="<?= url('college-events') ?>"><span>◈</span>События колледжа</a><a class="nav-link <?= $page === 'library' ? 'active' : '' ?>" href="<?= url('library') ?>"><span>▤</span>Библиотека</a><?php endif; ?></nav>
                <div class="nav-label nav-label-spaced">ОБЩЕЕ</div>
                <nav class="nav-list"><a class="nav-link <?= $page === 'announcements' ? 'active' : '' ?>"
                        href="<?= url('announcements') ?>"><span>◌</span>Объявления</a><a
                        class="nav-link <?= $page === 'profile' ? 'active' : '' ?>"
                        href="<?= url('profile') ?>"><span>♙</span>Профиль</a><?php if ($role === 'teacher'): ?><a class="nav-link" href="<?= url('teacher') ?>"><span>▤</span>Кабинет преподавателя</a><?php endif; ?><?php if ($role === 'admin'): ?><a class="nav-link"
                            href="<?= url('admin') ?>"><span>⚙</span>Администрирование</a><a class="nav-link <?= $page === 'schedule' ? 'active' : '' ?>" href="<?= url('schedule') ?>"><span>▦</span>Расписание групп</a><a class="nav-link <?= $page === 'support' ? 'active' : '' ?>" href="<?= url('support') ?>"><span>✉</span>Сообщения</a><?php endif; ?></nav>
                <div class="sidebar-bottom">
                    <div class="help-card"><strong>Нужна помощь?</strong>
                        <p>Мы рядом, если возникнут вопросы по платформе.</p><a href="<?= url('support') ?>"><?= $role === 'admin' ? 'Открыть центр сообщений ↗' : 'Чат с администратором ↗' ?></a>
                    </div>
                    <div class="sidebar-foot"><i></i> Учебная среда активна</div>
                </div>
            </aside>
            <main class="main-area">
                <header class="topbar"><button class="menu-toggle" id="menuToggle">☰</button>
                    <div class="breadcrumb"><span>Платформа</span><b>/</b><strong><?= e($title) ?></strong></div><a
                        class="topbar-user" href="<?= url('profile') ?>"><?php if (!empty($user['avatar_path'])): ?><img
                                class="avatar" src="<?= e(app_asset($user['avatar_path'])) ?>"
                                alt="Фото профиля"><?php else: ?><span class="avatar"
                                style="background:<?= e($user['avatar_color']) ?>"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span><?php endif; ?><span><b><?= e($user['name']) ?></b><small><?= ['student' => 'Студент', 'teacher' => 'Преподаватель', 'admin' => 'Администратор'][$role] ?></small></span><span
                            class="profile-chevron">⌄</span></a>
                </header>
                <div class="page-content">
                    <?php if ($page === 'dashboard'): ?>
                        <section class="welcome-banner"><img src="assets/img/hero-classroom.png" alt="Аудитория колледжа Avelia"
                                loading="eager" fetchpriority="high" decoding="async">
                            <div class="banner-overlay"></div>
                            <div class="welcome-copy"><span class="eyebrow">— КОЛЛЕДЖ AVELIA · ТВОЯ УЧЕБНАЯ СРЕДА</span>
                                <h1>Добро пожаловать,<br><em><?= e($user['name']) ?>!</em></h1>
                                <p><?php if ($role === 'student' && empty($user['group_id'])): ?>Твой аккаунт создан. Администратор
                                        скоро назначит тебе учебную группу и учебный
                                        план.<?php elseif ($role === 'student'): ?><?= e($user['group_code']) ?> ·
                                        <?= e($user['specialty_title']) ?>. Твои дисциплины и результаты собраны в одном
                                        месте.<?php else: ?>Образовательное пространство, преподаватели и студенты колледжа
                                        Avelia.<?php endif; ?></p><?php if ($role !== 'student' || !empty($user['group_id'])): ?><a
                                        class="primary-button"
                                        href="<?= url($enrolled ? 'my-courses' : 'catalog') ?>"><?= $enrolled ? 'Продолжить обучение' : 'Открыть обучение' ?>
                                        <span>→</span></a><?php endif; ?>
                            </div>
                            <div class="banner-caption">Твой путь начинается здесь <span>✦</span></div>
                        </section>
                        <?php if ($role === 'student' && empty($user['group_id'])): ?>
                            <section class="panel pending-group-panel"><span class="eyebrow">СЛЕДУЮЩИЙ ШАГ</span>
                                <h2>Ожидаем назначения учебной группы</h2>
                                <p>После проверки заявки администратор выберет специальность и группу. Четыре профильных курса
                                    появятся здесь автоматически.</p><img
                                    src="https://images.unsplash.com/photo-1523580494863-6f3031224c94?auto=format&fit=crop&w=1200&q=85"
                                    alt="Студенты колледжа">
                            </section><section class="student-shortcuts"><a class="student-shortcut" href="<?= url('attendance') ?>"><span class="shortcut-icon">◷</span><div><b>Посещаемость</b><small>История отметок</small></div><span class="shortcut-arrow">↗</span></a><a class="student-shortcut" href="<?= url('certificates') ?>"><span class="shortcut-icon">✧</span><div><b>Сертификаты</b><small>Мои достижения</small></div><span class="shortcut-arrow">↗</span></a><a class="student-shortcut" href="<?= url('college-events') ?>"><span class="shortcut-icon">◈</span><div><b>События</b><small>Календарь колледжа</small></div><span class="shortcut-arrow">↗</span></a><a class="student-shortcut" href="<?= url('library') ?>"><span class="shortcut-icon">▤</span><div><b>Библиотека</b><small>Учебные ресурсы</small></div><span class="shortcut-arrow">↗</span></a></section><?php elseif ($role === 'student'): ?>
                            <section class="group-summary panel">
                                <div><span class="eyebrow">ТВОЯ УЧЕБНАЯ ГРУППА</span>
                                    <h2><?= e($user['group_code']) ?></h2>
                                    <p><?= e($user['specialty_title']) ?></p>
                                </div><span class="group-mark"><?= e($user['specialty_code']) ?></span>
                            </section>
                            <section class="stats-grid">
                                <article class="stat-card">
                                    <div class="stat-top"><span class="stat-icon blue">▣</span><span class="stat-pill">Твоё
                                            обучение</span></div><strong><?= sprintf('%02d', $stats['courses']) ?></strong><b>Активных
                                        курсов</b><small>Твои образовательные направления</small>
                                </article>
                                <article class="stat-card">
                                    <div class="stat-top"><span class="stat-icon violet">✓</span><span class="stat-pill">Отличный
                                            темп</span></div><strong><?= $stats['lessons'] ?></strong><b>Выполнено
                                        уроков</b><small>Уроки, которые ты завершила</small>
                                </article>
                                <article class="stat-card">
                                    <div class="stat-top"><span class="stat-icon orange">◷</span><span class="stat-pill">Шаг за
                                            шагом</span></div><strong><?= e($stats['hours']) ?><i> ч</i></strong><b>Время
                                        обучения</b><small>Расчёт по завершённым урокам</small>
                                </article>
                                <article class="stat-card">
                                    <div class="stat-top"><span class="stat-icon green">♙</span><span class="stat-pill">Твой
                                            результат</span></div><strong><?= e($stats['grade']) ?></strong><b>Средний
                                        балл</b><small>По проверенным преподавателем работам</small>
                                </article>
                            </section>
                            <section class="student-shortcuts"><a class="student-shortcut" href="<?= url('attendance') ?>"><span class="shortcut-icon">◷</span><div><b>Посещаемость</b><small>История отметок и статистика</small></div><span class="shortcut-arrow">↗</span></a><a class="student-shortcut" href="<?= url('certificates') ?>"><span class="shortcut-icon">✧</span><div><b>Мои сертификаты</b><small>Достижения и подтверждения</small></div><span class="shortcut-arrow">↗</span></a><a class="student-shortcut" href="<?= url('college-events') ?>"><span class="shortcut-icon">◈</span><div><b>События колледжа</b><small>Что скоро будет в Avelia</small></div><span class="shortcut-arrow">↗</span></a><a class="student-shortcut" href="<?= url('library') ?>"><span class="shortcut-icon">▤</span><div><b>Библиотека</b><small>Полезные учебные материалы</small></div><span class="shortcut-arrow">↗</span></a></section>
                            <div class="dashboard-columns">
                                <section class="panel learning-panel">
                                    <div class="section-heading">
                                        <div>
                                            <h2>Продолжить обучение</h2>
                                            <p>Вернись к тому, на чём остановилась</p>
                                        </div><a href="<?= url('my-courses') ?>">Все курсы →</a>
                                    </div>
                                    <?php if ($enrolled):
                                        foreach (array_slice($enrolled, 0, 4) as $ec):
                                            $pr = $courseProgress[$ec['id']] ?? ['percent' => 0, 'done' => 0, 'total' => 0]; ?>
                                            <article class="learning-row"><img src="<?= e(course_photo($ec)) ?>" alt="Обложка <?= e($ec['title']) ?>" loading="<?= array_search($ec, array_slice($enrolled, 0, 4), true) === 0 ? 'eager' : 'lazy' ?>"
                                                    decoding="async" onerror="this.onerror=null;this.src='<?= e(app_asset('assets/img/course-placeholder.svg')) ?>'">
                                                <div class="learning-main"><small><?= e($ec['category']) ?> · <?= e($ec['lessons_count']) ?>
                                                        уроков</small><b><?= e($ec['title']) ?></b>
                                                    <div class="progress-line"><span style="width:<?= $pr['percent'] ?>%"></span></div>
                                                    <small>Завершено <?= $pr['done'] ?> из <?= $pr['total'] ?> уроков</small>
                                                </div><strong><?= $pr['percent'] ?>%</strong><a class="row-continue"
                                                    href="<?= url('course', ['id' => $ec['id']]) ?>">Продолжить →</a>
                                            </article><?php endforeach; else: ?>
                                        <div class="empty-inline">
                                            <h3>Твоё обучение начинается здесь</h3>
                                            <p>Твои дисциплины появятся здесь после назначения учебной группы.</p>
                                        </div><?php endif; ?>
                                </section>
                                <div class="right-stack">
                                    <section class="panel tasks-panel">
                                        <div class="section-heading">
                                            <div>
                                                <h2>Ближайшие задания</h2>
                                                <p>Не забудь про дедлайны</p>
                                            </div><a href="<?= url('tasks') ?>">→</a>
                                        </div>
                                        <?php $taskQ = $pdo->prepare('SELECT a.title,a.due_date,c.title course_title FROM assignments a JOIN courses c ON c.id=a.course_id JOIN enrollments en ON en.course_id=c.id AND en.user_id=? ORDER BY a.due_date LIMIT 3');
                                        $taskQ->execute([$user['id']]);
                                        $tasks = $taskQ->fetchAll();
                                        if ($tasks):
                                            foreach ($tasks as $t): ?>
                                                <div class="task-item"><span class="task-icon">▤</span>
                                                    <div>
                                                        <b><?= e($t['title']) ?></b><small><?= e($t['course_title']) ?></small><em><?= e($t['due_date']) ?></em>
                                                    </div>
                                                </div><?php endforeach; else: ?>
                                            <div class="empty-small">Пока нет заданий. Они появятся после записи на курсы.</div>
                                        <?php endif; ?>
                                    </section>
                                    <section class="activity-panel">
                                        <div class="section-heading">
                                            <div><span class="eyebrow">ТВОЯ АКТИВНОСТЬ</span>
                                                <h2>Ты молодец!</h2>
                                            </div><span class="sparkle">✧</span>
                                        </div>
                                        <p>Продолжай заниматься регулярно — маленькие шаги приводят к большим результатам.</p>
                                        <div class="week-days">
                                            <?php $dayNames = ['ВС', 'ПН', 'ВТ', 'СР', 'ЧТ', 'ПТ', 'СБ'];
                                            for ($i = 6; $i >= 0; $i--):
                                                $date = date('Y-m-d', strtotime('-' . $i . ' days'));
                                                $active = in_array($date, $activityDays, true); ?><span><?= $dayNames[(int) date('w', strtotime($date))] ?><i
                                                        class="<?= $active ? 'done' : '' ?>"><?= $active ? '✓' : '' ?></i></span><?php endfor; ?>
                                        </div>
                                    </section>
                                </div>
                            </div>
                        <?php else: ?>
                            <section class="stats-grid">
                                <article class="stat-card">
                                    <strong><?= $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() ?></strong><b>Пользователей</b>
                                </article>
                                <article class="stat-card">
                                    <strong><?= $pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() ?></strong><b>Курсов</b>
                                </article>
                                <article class="stat-card">
                                    <strong><?= $pdo->query('SELECT COUNT(*) FROM enrollments')->fetchColumn() ?></strong><b>Записей
                                        на курсы</b></article>
                                <article class="stat-card">
                                    <strong><?= $pdo->query('SELECT COUNT(*) FROM lesson_progress')->fetchColumn() ?></strong><b>Завершённых
                                        уроков</b></article>
                            </section>
                            <section class="panel">
                                <h2>Рабочее пространство</h2>
                                <p>Используй меню, чтобы управлять курсами, профилем и учебными материалами.</p><a
                                    class="primary-button" href="<?= url('catalog') ?>">Открыть каталог →</a>
                            </section><?php endif; ?>
                    <?php elseif ($page === 'catalog' || $page === 'my-courses'): ?>
                        <section class="catalog-intro"><span class="eyebrow">AVELIA · ОБУЧЕНИЕ</span>
                            <h1><?= $page === 'catalog' ? 'Найди свой следующий курс' : 'Мои курсы' ?></h1>
                            <p><?= $page === 'catalog' ? 'Выбирай направление, знакомься с преподавателями и открывай новые возможности.' : 'Все курсы, на которые ты записалась. Твой прогресс сохраняется в личном кабинете.' ?>
                            </p>
                        </section><?php if ($page === 'catalog'): ?>
                            <form class="catalog-filters" method="get"><input type="hidden" name="page" value="catalog"><input
                                    name="q" value="<?= e($search) ?>" placeholder="⌕  Поиск по названию или преподавателю"><select
                                    name="category">
                                    <option value="">Все категории</option><?php foreach ($categories as $cat): ?>
                                        <option <?= $category === $cat ? 'selected' : '' ?>><?= e($cat) ?></option><?php endforeach; ?>
                                </select><select name="level">
                                    <option value="">Любой уровень</option>
                                    <?php foreach (['Начальный', 'Средний', 'Продвинутый'] as $lv): ?>
                                        <option <?= $level === $lv ? 'selected' : '' ?>><?= $lv ?></option><?php endforeach; ?>
                                </select><button class="filter-button">Показать курсы</button></form><?php endif; ?>
                        <div class="results-heading">
                            <b><?= $page === 'catalog' ? 'Популярные направления' : 'Твоё обучение' ?></b><span><?= count($page === 'catalog' ? $catalog : $enrolled) ?>
                                курсов</span></div>
                        <div class="course-grid">
                            <?php $items = $page === 'catalog' ? $catalog : $enrolled;
                            foreach ($items as $courseIndex => $c)
                                render_course_card($c, $enrolledIds, $courseIndex); ?>
                        </div><?php if (!$items): ?>
                            <section class="panel empty-inline">
                                <h2><?= $page === 'catalog' ? 'По этому запросу курсов нет' : 'Учебный план пока не назначен' ?></h2>
                                <p><?= $page === 'catalog' ? 'Попробуй изменить фильтры поиска.' : 'После назначения группы администратором здесь появятся четыре профильные дисциплины.' ?>
                                </p><?php if ($page === 'catalog'): ?><a class="primary-button" href="<?= url('catalog') ?>">Сбросить
                                        фильтры →</a><?php endif; ?>
                            </section><?php endif; ?>
                    <?php elseif ($page === 'course' && $course): ?>        <?php if (isset($_GET['submitted'])): ?>
                            <div class="success-alert">✓ Работа отправлена преподавателю</div><?php endif; ?><?php if ($notice): ?>
                            <div class="alert"><?= e($notice) ?></div><?php endif; ?><a class="back-link"
                            href="<?= url($role === 'student' ? 'my-courses' : 'catalog') ?>">←
                            <?= ($role === 'student' ? 'Мои дисциплины' : 'Вернуться в каталог') ?></a>
                        <section class="course-detail-hero">
                            <div><span class="eyebrow"><?= e($course['category']) ?> · <?= e($course['level']) ?></span>
                                <h1><?= e($course['title']) ?></h1>
                                <p><?= e($course['description']) ?></p>
                                <div class="detail-facts"><span>▤ <?= e($course['lessons_count']) ?> уроков</span><span>◷
                                        <?= e($course['hours']) ?> часов</span><span>★ <?= e($course['rating']) ?></span></div>
                                <?php if ($role === 'student'): ?><span class="joined-label">✓ Дисциплина входит в твой учебный
                                        план</span><?php else: ?><span class="joined-label">Учебная дисциплина колледжа
                                        Avelia</span><?php endif; ?>
                            </div><img src="<?= e(course_photo($course)) ?>" alt="Обложка курса" loading="eager" fetchpriority="high"
                                decoding="async" onerror="this.onerror=null;this.src='<?= e(app_asset('assets/img/course-placeholder.svg')) ?>'">
                        </section>
                        <div class="detail-layout">
                            <section class="panel">
                                <h2>Программа курса</h2>
                                <p>Последовательно изучай темы и отмечай завершённые уроки.</p>
                                <?php $mods = $pdo->prepare('SELECT * FROM modules WHERE course_id=? ORDER BY sort_order');
                                $mods->execute([$course['id']]);
                                foreach ($mods->fetchAll() as $mod): ?>
                                    <div class="module-block">
                                        <b><?= e($mod['title']) ?></b><?php $ls = $pdo->prepare('SELECT l.*,lp.id AS completed FROM lessons l LEFT JOIN lesson_progress lp ON lp.lesson_id=l.id AND lp.user_id=? WHERE l.module_id=? ORDER BY l.sort_order');
                                        $ls->execute([$user['id'], $mod['id']]);
                                        foreach ($ls->fetchAll() as $lesson): ?><?php if ($role === 'student' && in_array((int) $course['id'], $enrolledIds, true)):
                                              $subQ = $pdo->prepare('SELECT id,original_name,status,submitted_at,comment FROM lesson_submissions WHERE lesson_id=? AND user_id=? ORDER BY submitted_at DESC LIMIT 1');
                                              $subQ->execute([$lesson['id'], $user['id']]);
                                              $mySubmission = $subQ->fetch(); ?>
                                                <details class="lesson-open-card">
                                                    <summary class="lesson-row"><span><?= $lesson['completed'] ? '✓' : '○' ?>
                                                            <?= e($lesson['title']) ?></span><small><?= e($lesson['duration_minutes']) ?>
                                                            мин</small><b>Открыть ↗</b></summary>
                                                    <div class="lesson-open-content"><?php if (!$lesson['completed']): ?>
                                                            <form method="post" class="lesson-complete-form"><?= csrf_field() ?><input
                                                                    type="hidden" name="action" value="complete_lesson"><input type="hidden"
                                                                    name="lesson_id" value="<?= $lesson['id'] ?>"><button
                                                                    class="tiny-button">Отметить урок пройденным</button></form><?php endif; ?>
                                                        <?php if ($mySubmission): ?>
                                                            <div class="submission-status">
                                                                <b><?= $mySubmission['status'] === 'reviewed' ? 'Проверено' : ($mySubmission['status'] === 'reviewing' ? 'На проверке' : 'Отправлено преподавателю') ?></b><small><?= e($mySubmission['original_name']) ?>
                                                                    · <?= date('d.m.Y H:i', strtotime($mySubmission['submitted_at'])) ?></small><a
                                                                    href="index.php?download_submission=<?= $mySubmission['id'] ?>">Скачать
                                                                    отправленный файл ↓</a><?php if ($mySubmission['comment']): ?>
                                                                    <p><?= nl2br(e($mySubmission['comment'])) ?></p><?php endif; ?>
                                                            </div><?php endif; ?>
                                                        <form method="post" enctype="multipart/form-data" class="lesson-submit-form">
                                                            <?= csrf_field() ?><input type="hidden" name="action" value="submit_lesson"><input
                                                                type="hidden" name="lesson_id" value="<?= $lesson['id'] ?>"><label>Файл
                                                                работы<input type="file" name="work_file" required
                                                                    accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.rtf,.zip,.rar,.7z,.png,.jpg,.jpeg,.webp"><small>PDF,
                                                                    документы, таблицы, презентации, архивы или изображения · до 15
                                                                    МБ</small></label><label>Комментарий (необязательно)<textarea
                                                                    name="comment" rows="3"
                                                                    placeholder="Напиши преподавателю пояснение к работе..."></textarea></label><button
                                                                class="primary-button">Отправить преподавателю →</button></form>
                                                    </div>
                                                </details>
                                            <?php else: ?>
                                                <div class="lesson-row"><span><?= $lesson['completed'] ? '✓' : '○' ?>
                                                        <?= e($lesson['title']) ?></span><small><?= e($lesson['duration_minutes']) ?>
                                                        мин</small></div><?php endif; ?><?php endforeach; ?>
                                    </div><?php endforeach; ?>
                            </section>
                            <aside class="panel instructor-panel"><?php if (!empty($course['teacher_avatar'])): ?><img
                                        class="instructor-avatar instructor-photo" src="<?= e($course['teacher_avatar']) ?>"
                                        alt="Фото преподавателя"><?php else: ?><img class="instructor-avatar instructor-photo"
                                        src="https://images.unsplash.com/photo-1560250097-0b93528c311a?auto=format&fit=crop&w=240&q=75"
                                        alt="Фото преподавателя" loading="lazy" decoding="async"><?php endif; ?><span
                                    class="eyebrow">ПРЕПОДАВАТЕЛЬ</span>
                                <h3><?= e($course['teacher_name'] ?? 'Команда Avelia') ?></h3>
                                <p>Поможет разобраться в теме и применить знания на практике.</p>
                            </aside>
                        </div>
                    <?php elseif ($page === 'profile'): if ($role === 'student') {
                        $profileCourses = $pdo->prepare('SELECT c.id,c.title,c.image_url,c.category,en.enrolled_at FROM enrollments en JOIN courses c ON c.id=en.course_id WHERE en.user_id=? ORDER BY en.enrolled_at DESC');
                        $profileCourses->execute([$user['id']]);
                    } elseif ($role === 'teacher') {
                        $profileCourses = $pdo->prepare('SELECT DISTINCT c.id,c.title,c.image_url,c.category,c.created_at enrolled_at FROM courses c LEFT JOIN course_specialties cs ON cs.course_id=c.id LEFT JOIN teacher_specialties ts ON ts.specialty_id=cs.specialty_id WHERE c.teacher_id=? OR ts.teacher_id=? ORDER BY c.id');
                        $profileCourses->execute([$user['id'], $user['id']]);
                    } else {
                        $profileCourses = $pdo->query('SELECT id,title,image_url,category,created_at enrolled_at FROM courses WHERE is_published=1 ORDER BY id');
                    }
                    $profileCourses = $profileCourses->fetchAll();
                    $stats['courses'] = count($profileCourses); ?>
                        <section class="profile-cover"
                            style="background-image:linear-gradient(90deg,rgba(20,39,70,.70),rgba(20,39,70,.18)),url('<?= e(app_asset($user['cover_path'] ?: 'assets/img/hero-classroom.png')) ?>')">
                            <div class="profile-cover-copy"><span class="eyebrow">AVELIA · ЛИЧНОЕ ПРОСТРАНСТВО</span>
                                <h1>Твоя история обучения</h1>
                                <p>Настраивай профиль и делись своими достижениями.</p>
                            </div>
                        </section>
                        <?php if (isset($_GET['saved'])): ?>
                            <div class="success-alert">✓ Профиль успешно обновлён</div><?php endif; ?><?php if ($notice): ?>
                            <div class="alert"><?= e($notice) ?></div><?php endif; ?>
                        <section class="profile-overview panel">
                            <div class="profile-identity"><?php if (!empty($user['avatar_path'])): ?><img
                                        class="profile-avatar-large profile-photo" src="<?= e(app_asset($user['avatar_path'])) ?>"
                                        alt="Фото профиля"><?php else: ?><img class="profile-avatar-large profile-photo"
                                        src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=240&q=75"
                                        alt="Фото профиля" loading="lazy" decoding="async"><?php endif; ?>
                                <div>
                                    <h2><?= e($user['name']) ?></h2>
                                    <p><?= e($user['email']) ?></p><span
                                        class="role-chip"><?= ['student' => 'Ученик', 'teacher' => 'Преподаватель', 'admin' => 'Администратор'][$role] ?></span>
                                </div>
                            </div>
                            <div class="profile-quick-stats">
                                <div><b><?= count($profileCourses) ?></b><span>Курсов</span></div>
                                <div><b><?= (int) $stats['lessons'] ?></b><span>Уроков пройдено</span></div>
                                <div><b><?= e($stats['grade']) ?></b><span>Средний балл</span></div>
                            </div>
                        </section>
                        <div class="profile-layout">
                            <section class="panel profile-edit-panel">
                                <div class="section-heading">
                                    <div>
                                        <h2>Оформление и данные</h2>
                                        <p>Фотографии и информация сохраняются в твоём аккаунте</p>
                                    </div>
                                </div><button type="button" class="secondary-button profile-edit-toggle" id="profileEditToggle"
                                    aria-expanded="<?= ($notice ? 'true' : 'false') ?>"
                                    aria-controls="profileEditForm"><?= ($notice ? 'Скрыть редактор' : 'Редактирование') ?> </button>
                                <form id="profileEditForm" method="post" enctype="multipart/form-data" class="profile-form"
                                    <?= ($notice ? '' : 'hidden') ?>><?= csrf_field() ?><input type="hidden" name="action"
                                        value="save_profile"><label>Имя и фамилия<input name="name"
                                            value="<?= e($user['name']) ?>" required minlength="2"></label><label>Email<input
                                            value="<?= e($user['email']) ?>" disabled></label><label>Дата рождения<input
                                            type="date" name="birth_date" max="<?= date('Y-m-d') ?>"
                                            value="<?= e($user['birth_date'] ?? '') ?>"></label><label>Город<input name="city"
                                            value="<?= e($user['city'] ?? '') ?>" placeholder="Например, Москва"></label><label
                                        class="wide-field">О себе<textarea name="bio" rows="4"
                                            placeholder="Расскажи о себе, интересах и целях..."><?= e($user['bio']) ?></textarea></label><label>Фотография
                                        профиля<input type="file" name="avatar_file"
                                            accept="image/jpeg,image/png,image/webp"><small>JPG, PNG или WEBP · до 5
                                            МБ</small></label><label>Обложка профиля<input type="file" name="cover_file"
                                            accept="image/jpeg,image/png,image/webp"><small>Широкое изображение · до 5
                                            МБ</small></label>
                                    <div class="profile-form-actions"><button class="primary-button">Сохранить изменения
                                            →</button></div>
                                </form>
                            </section>
                            <aside class="panel profile-about"><span class="eyebrow">ТВОЙ ПУТЬ</span>
                                <h2>Учись в своём ритме</h2>
                                <p>Каждый курс — ещё один шаг к новым возможностям. Возвращайся сюда, чтобы видеть своё обучение
                                    в одном месте.</p><?php if ($role !== 'student'): ?><a class="text-action"
                                        href="<?= url('catalog') ?>">Открыть каталог →</a><?php else: ?><a class="text-action"
                                        href="<?= url('my-courses') ?>">Перейти к дисциплинам →</a><?php endif; ?>
                                <form method="post" class="logout-form"><?= csrf_field() ?><input type="hidden" name="action"
                                        value="logout"><button class="secondary-button">Выйти из аккаунта</button></form>
                            </aside>
                        </div>
                        <section class="profile-courses-section">
                            <div class="section-heading">
                                <div>
                                    <h2><?= $role === 'student' ? 'Мои дисциплины' : ($role === 'teacher' ? 'Мои курсы' : 'Каталог колледжа') ?>
                                    </h2>
                                    <p><?= $role === 'student' ? 'Дисциплины твоей учебной группы' : ($role === 'teacher' ? 'Курсы твоей специальности' : 'Все опубликованные дисциплины Avelia') ?>
                                    </p>
                                </div><a href="<?= url('my-courses') ?>">Все курсы →</a>
                            </div><?php if ($profileCourses): ?>
                                <div class="profile-course-strip"><?php foreach ($profileCourses as $pc): ?><a
                                            class="profile-course-mini" href="<?= url('course', ['id' => $pc['id']]) ?>"><img
                                                src="<?= e(course_photo($pc)) ?>" alt="Обложка <?= e($pc['title']) ?>" loading="lazy" decoding="async"
                                                onerror="this.src='assets/img/hero-classroom.png'"><span><b><?= e($pc['title']) ?></b><small><?= e($pc['category']) ?></small></span><i>↗</i></a><?php endforeach; ?>
                                </div><?php else: ?>
                                <div class="panel empty-inline">
                                    <p>Учебный план появится после назначения группы администратором.</p>
                                </div><?php endif; ?>
                        </section>
                    <?php elseif ($page === 'progress'): ?>
                        <section class="catalog-intro"><span class="eyebrow">ТВОИ РЕЗУЛЬТАТЫ</span>
                            <h1>Мой прогресс</h1>
                            <p>Статистика прохождения каждого курса.</p>
                        </section>
                        <div class="course-grid">
                            <?php foreach ($enrolled as $ec):
                                $pr = $courseProgress[$ec['id']] ?? ['percent' => 0, 'done' => 0, 'total' => 0]; ?>
                                <section class="panel progress-card">
                                    <h3><?= e($ec['title']) ?></h3>
                                    <div class="progress-line"><span style="width:<?= $pr['percent'] ?>%"></span></div>
                                    <b><?= $pr['percent'] ?>%</b><small><?= $pr['done'] ?> из <?= $pr['total'] ?> уроков завершено</small>
                                </section><?php endforeach; ?>
                        </div>
                    <?php elseif ($page === 'tasks'): ?>
                        <?php
                        $taskQ=$pdo->prepare("SELECT a.*,c.title course_title,c.id course_id,sub.id submission_id,sub.answer,sub.submitted_at,gr.score,gr.feedback,gr.graded_at FROM assignments a JOIN courses c ON c.id=a.course_id JOIN enrollments en ON en.course_id=c.id AND en.user_id=? LEFT JOIN submissions sub ON sub.assignment_id=a.id AND sub.user_id=? LEFT JOIN grades gr ON gr.submission_id=sub.id WHERE en.user_id=? ORDER BY c.title,a.due_date,a.id");
                        $taskQ->execute([$user['id'],$user['id'],$user['id']]);$studentTasks=$taskQ->fetchAll();
                        ?>
                        <section class="catalog-intro"><span class="eyebrow">ПРАКТИКА И ПРОФЕССИОНАЛЬНЫЙ РОСТ</span><h1>Задания</h1><p>Практические работы, проекты и контрольные по твоим дисциплинам.</p></section>
                        <?php if(isset($_GET['sent'])): ?><div class="success-alert">✓ Ответ отправлен преподавателю. Его можно дополнить до выставления оценки.</div><?php endif; ?>
                        <div class="assignment-grid">
                        <?php foreach($studentTasks as $task): ?>
                            <article class="assignment-card">
                                <div class="assignment-card-top"><span class="assignment-course-tag"><?= e($task['course_title']) ?></span><span class="assignment-points">100 баллов</span></div>
                                <h2><?= e($task['title']) ?></h2>
                                <p><?= e($task['description'] ?: 'Выполни задание, опираясь на материалы дисциплины, и отправь ответ преподавателю.') ?></p>
                                <div class="assignment-meta"><span>◷ Срок: <?= $task['due_date']?e(date('d.m.Y',strtotime($task['due_date']))):'без срока' ?></span><a href="<?= url('course',['id'=>$task['course_id']]) ?>">Перейти к курсу ↗</a></div>
                                <?php if($task['score']!==null): ?><div class="assignment-grade"><strong><?= e($task['score']) ?>/100</strong><span>Оценка преподавателя</span><?php if($task['feedback']): ?><p><?= nl2br(e($task['feedback'])) ?></p><?php endif; ?></div>
                                <?php else: ?><form method="post" class="assignment-submit-form"><?= csrf_field() ?><input type="hidden" name="action" value="submit_assignment"><input type="hidden" name="assignment_id" value="<?= (int)$task['id'] ?>"><label>Твой ответ</label><textarea name="answer" rows="4" maxlength="12000" required placeholder="Опиши решение, добавь ссылку на проект или вставь текст ответа..."><?= e($task['answer']??'') ?></textarea><button class="primary-button"><?= $task['submission_id']?'Обновить ответ':'Отправить на проверку' ?> ↗</button></form><?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                        </div>
                        <?php if(!$studentTasks): ?><section class="panel empty-inline"><h2>Задания появятся здесь</h2><p>После подключения дисциплин учебного плана ты увидишь практические работы по каждому курсу.</p></section><?php endif; ?>
                    <?php elseif ($page === 'schedule'): ?>
                        <?php
                        $groupId=(int)($user['group_id']??0);
                        if($role!=='student'){if($role==='teacher'){$groupsQ=$pdo->prepare('SELECT sg.id,sg.code,s.title specialty_title FROM student_groups sg JOIN specialties s ON s.id=sg.specialty_id JOIN teacher_specialties ts ON ts.specialty_id=sg.specialty_id WHERE ts.teacher_id=? ORDER BY sg.code');$groupsQ->execute([$user['id']]);$groupsForSchedule=$groupsQ->fetchAll();}else{$groupsForSchedule=$pdo->query('SELECT sg.id,sg.code,s.title specialty_title FROM student_groups sg JOIN specialties s ON s.id=sg.specialty_id ORDER BY sg.code')->fetchAll();}$requestedGroup=(int)($_GET['group_id']??0);$allowedIds=array_map(static fn($g)=>(int)$g['id'],$groupsForSchedule);if($requestedGroup&&in_array($requestedGroup,$allowedIds,true))$groupId=$requestedGroup;elseif(!$groupId||($role==='teacher'&&!in_array($groupId,$allowedIds,true)))$groupId=$groupsForSchedule?(int)$groupsForSchedule[0]['id']:0;}
                        $gq=$pdo->prepare('SELECT sg.code,s.title specialty_title FROM student_groups sg JOIN specialties s ON s.id=sg.specialty_id WHERE sg.id=?');$gq->execute([$groupId]);$groupInfo=$gq->fetch();
                        $weekStart=new DateTimeImmutable('monday this week');$days=['Понедельник','Вторник','Среда','Четверг','Пятница'];$times=[1=>'08:30–10:00',2=>'10:10–11:40',3=>'12:10–13:40',4=>'14:00–15:30',5=>'15:40–17:10',6=>'17:20–18:50'];$entries=[];
                        if($groupId){$q=$pdo->prepare('SELECT * FROM timetable_entries WHERE group_id=? ORDER BY weekday,lesson_no');$q->execute([$groupId]);foreach($q->fetchAll() as $r)$entries[$r['weekday']][$r['lesson_no']]=$r;}
                        ?>
                        <section class="catalog-intro"><span class="eyebrow">УЧЕБНЫЙ ПРОЦЕСС · 2026/2027</span><h1>Расписание занятий</h1><p>Недельная сетка занятий для каждой учебной группы.</p></section>
                        <?php if($role!=='student'&&!empty($groupsForSchedule)): ?><form class="schedule-group-switch" method="get"><input type="hidden" name="page" value="schedule"><label>Учебная группа</label><select name="group_id" onchange="this.form.submit()"><?php foreach($groupsForSchedule as $g): ?><option value="<?= (int)$g['id'] ?>" <?= $groupId===(int)$g['id']?'selected':'' ?>><?= e($g['code']) ?> · <?= e($g['specialty_title']) ?></option><?php endforeach; ?></select></form><?php endif; ?>
                        <?php if($groupInfo): ?><section class="timetable-shell"><div class="timetable-heading"><div><span class="eyebrow">РАСПИСАНИЕ ГРУППЫ</span><h2><?= e($groupInfo['code']) ?></h2><p><?= e($groupInfo['specialty_title']) ?></p></div><div class="timetable-term">2026 / 2027<br><small>Учебный год</small></div></div>
                        <?php foreach($days as $di=>$day):$date=$weekStart->modify("+{$di} days"); ?><div class="timetable-day"><div class="timetable-date"><?= $date->format('d.m.Y') ?> · <?= e($day) ?></div><div class="timetable-scroll"><table class="timetable-table"><thead><tr><th>№ пары</th><th>Время</th><th>Дисциплина</th><th>Аудитория</th><th>Преподаватель</th></tr></thead><tbody><?php if(!empty($entries[$di+1])):foreach($entries[$di+1] as $no=>$lesson): ?><tr><td><?= (int)$no ?></td><td><?= e($times[(int)$no]??'—') ?></td><td class="timetable-subject"><?= e($lesson['subject']) ?></td><td><?= e($lesson['room']) ?></td><td><?= e($lesson['teacher_name']) ?></td></tr><?php endforeach;else: ?><tr><td colspan="5" class="timetable-empty">Занятий нет — время для самостоятельной работы</td></tr><?php endif; ?></tbody></table></div></div><?php endforeach; ?></section><?php else: ?><section class="panel empty-inline"><h2>Группа ещё не назначена</h2><p>После назначения группы здесь появится персональное расписание.</p></section><?php endif; ?>
                    <?php elseif ($page === 'announcements'): ?>
                        <section class="catalog-intro"><span class="eyebrow">ЖИЗНЬ AVELIA</span><h1>События и объявления</h1><p>Встречи, мастер-классы, проекты и яркие моменты студенческой жизни.</p></section>
                        <section class="announcement-feature"><div class="announcement-feature-copy"><span class="event-pill">КАЛЕНДАРЬ КОЛЛЕДЖА</span><h2>Здесь начинается твоя история</h2><p>Следи за событиями, участвуй в проектах и знакомься с людьми, которые меняют будущее.</p><a href="#college-events">Смотреть события ↓</a></div><div class="announcement-feature-art" aria-hidden="true"><span>AV</span><i>✦</i><b>IDEAS IN MOTION</b></div></section>
                        <div class="announcement-section-title" id="college-events"><div><span class="eyebrow">НЕ ПРОПУСТИ</span><h2>Ближайшие события</h2></div><span class="announcement-count">4 события</span></div>
                        <section class="announcement-grid">
                        <article class="announcement-card event-design"><div class="announcement-art"><img src="<?= e(app_asset('assets/img/obj1.jpg')) ?>" alt="Фотография мероприятия колледжа" loading="lazy"></div><div class="announcement-body"><span class="event-meta">25 НОЯБРЯ · ДИЗАЙН</span><h3>Неделя креативных индустрий</h3><p>Выставка студенческих работ, открытые разборы портфолио и мастер-класс по визуальным коммуникациям.</p><span class="event-location">⌖ Актовый зал · 12:00</span></div></article>
                        <article class="announcement-card event-code"><div class="announcement-art"><img src="<?= e(app_asset('assets/img/obj2.jpg')) ?>" alt="Фотография мероприятия колледжа" loading="lazy"></div><div class="announcement-body"><span class="event-meta">28 НОЯБРЯ · IT</span><h3>Хакатон Avelia Code Fest</h3><p>Командная разработка цифровых решений: от идеи и прототипа до презентации готового проекта.</p><span class="event-location">⌖ IT-лаборатория · 10:00</span></div></article>
                        <article class="announcement-card event-career"><div class="announcement-art"><img src="<?= e(app_asset('assets/img/obj3.jpg')) ?>" alt="Фотография мероприятия колледжа" loading="lazy"></div><div class="announcement-body"><span class="event-meta">3 ДЕКАБРЯ · КАРЬЕРА</span><h3>День карьеры и профессий</h3><p>Встречи с работодателями, карьерные консультации и советы по первому резюме.</p><span class="event-location">⌖ Главный холл · 11:30</span></div></article>
                        <article class="announcement-card event-tour"><div class="announcement-art"><img src="<?= e(app_asset('assets/img/obj4.jpg')) ?>" alt="Фотография мероприятия колледжа" loading="lazy"></div><div class="announcement-body"><span class="event-meta">10 ДЕКАБРЯ · КОЛЛЕДЖ</span><h3>День открытого кампуса</h3><p>Экскурсии по мастерским, интерактивные площадки специальностей и знакомство с преподавателями.</p><span class="event-location">⌖ Корпус A · 13:00</span></div></article></section>
                        <section class="announcement-notice"><span>✦</span><div><b>Хочешь провести своё мероприятие?</b><p>Предложи идею куратору группы или напиши в центр поддержки.</p></div><a href="<?= url('support') ?>">Связаться ↗</a></section>
                    <?php elseif ($page === 'attendance'): ?>
                        <?php $attQ=$pdo->prepare("SELECT ar.lesson_date,ar.status,ar.comment,sg.code group_code,u.name teacher_name FROM attendance_records ar JOIN student_groups sg ON sg.id=ar.group_id LEFT JOIN users u ON u.id=ar.teacher_id WHERE ar.student_id=? ORDER BY ar.lesson_date DESC,ar.updated_at DESC");$attQ->execute([$user['id']]);$attRows=$attQ->fetchAll();$attCounts=['present'=>0,'late'=>0,'absent'=>0];foreach($attRows as $ar){$attCounts[$ar['status']]++;}$attTotal=array_sum($attCounts);$attRate=$attTotal?round(($attCounts['present']+$attCounts['late']*.5)/$attTotal*100):0; ?>
                        <section class="catalog-intro"><span class="eyebrow">МОЯ УЧЕБНАЯ ИСТОРИЯ</span><h1>Посещаемость</h1><p>Все отметки преподавателей, опоздания и пропуски — в одном месте.</p></section>
                        <section class="attendance-summary"><article class="attendance-stat"><span>Посещено</span><strong><?= $attCounts['present'] ?></strong><small>занятий</small></article><article class="attendance-stat"><span>Опоздания</span><strong><?= $attCounts['late'] ?></strong><small>отметок</small></article><article class="attendance-stat"><span>Пропуски</span><strong><?= $attCounts['absent'] ?></strong><small>занятий</small></article><article class="attendance-stat attendance-rate"><span>Индекс посещения</span><strong><?= $attRate ?>%</strong><small>с учётом опозданий</small><div class="progress-line"><span style="width:<?= $attRate ?>%"></span></div></article></section>
                        <section class="panel attendance-history"><div class="section-heading"><div><h2>История отметок</h2><p><?= $attTotal ?> записей в журнале</p></div></div><?php if($attRows): ?><div class="responsive-table"><table class="college-table"><thead><tr><th>Дата</th><th>Группа</th><th>Статус</th><th>Комментарий</th><th>Преподаватель</th></tr></thead><tbody><?php foreach($attRows as $ar): ?><tr><td><?= date('d.m.Y',strtotime($ar['lesson_date'])) ?></td><td><?= e($ar['group_code']) ?></td><td><span class="attendance-badge <?= e($ar['status']) ?>"><?= ['present'=>'Присутствовала','late'=>'Опоздание','absent'=>'Отсутствовала'][$ar['status']] ?></span></td><td><?= e($ar['comment']?:'—') ?></td><td><?= e($ar['teacher_name']?:'—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-inline"><h3>Отметок пока нет</h3><p>Когда преподаватель заполнит журнал, история появится здесь.</p></div><?php endif; ?></section>
                    <?php elseif ($page === 'certificates'): ?>
                        <?php $certQ=$pdo->prepare('SELECT title,issued_at,code,note FROM certificates WHERE student_id=? ORDER BY issued_at DESC,id DESC');$certQ->execute([$user['id']]);$certRows=$certQ->fetchAll(); ?>
                        <section class="catalog-intro"><span class="eyebrow">ТВОИ ДОСТИЖЕНИЯ</span><h1>Сертификаты</h1><p>Собирай подтверждения своих знаний, завершённых курсов и достижений.</p></section><section class="certificate-grid"><?php foreach($certRows as $cert): ?><article class="certificate-card"><div class="certificate-glow"></div><span class="certificate-mark">✦</span><span class="eyebrow">AVELIA · CERTIFICATE</span><h2><?= e($cert['title']) ?></h2><p><?= e($cert['note']?:'Подтверждение достижения и успешно завершённой работы.') ?></p><div class="certificate-footer"><span>Выдан <?= date('d.m.Y',strtotime($cert['issued_at'])) ?></span><code><?= e($cert['code']) ?></code></div></article><?php endforeach; ?><?php if(!$certRows): ?><section class="panel empty-inline certificate-empty"><span class="empty-achievement">✧</span><h2>Первое достижение ещё впереди</h2><p>Когда администратор выдаст тебе сертификат, он появится в этом разделе. Продолжай учиться — твои успехи будут собраны здесь.</p><a class="primary-button" href="<?= url('my-courses') ?>">Продолжить обучение →</a></section><?php endif; ?></section>
                    <?php elseif ($page === 'college-events'): ?>
                        <?php $eventQ=$pdo->query('SELECT title,event_date,location,description FROM college_events WHERE event_date>=DATE_SUB(NOW(),INTERVAL 30 DAY) ORDER BY event_date ASC');$eventRows=$eventQ->fetchAll();$monthLabels=['Jan'=>'ЯНВ','Feb'=>'ФЕВ','Mar'=>'МАР','Apr'=>'АПР','May'=>'МАЙ','Jun'=>'ИЮН','Jul'=>'ИЮЛ','Aug'=>'АВГ','Sep'=>'СЕН','Oct'=>'ОКТ','Nov'=>'НОЯ','Dec'=>'ДЕК']; ?>
                        <section class="catalog-intro"><span class="eyebrow">ЖИЗНЬ КОЛЛЕДЖА</span><h1>События Avelia</h1><p>Встречи, мастер-классы, конкурсы и важные даты. Планируй участие заранее.</p></section><section class="college-events-list"><?php foreach($eventRows as $ev): ?><article class="college-event-card"><div class="event-date-block"><b><?= date('d',strtotime($ev['event_date'])) ?></b><span><?= $monthLabels[date('M',strtotime($ev['event_date']))] ?? date('M',strtotime($ev['event_date'])) ?></span><small><?= date('Y',strtotime($ev['event_date'])) ?></small></div><div class="college-event-content"><span class="eyebrow">СОБЫТИЕ КОЛЛЕДЖА</span><h2><?= e($ev['title']) ?></h2><p><?= e($ev['description']?:'Подробности уточняются организаторами.') ?></p><div class="college-event-meta"><span>◷ <?= date('H:i',strtotime($ev['event_date']))==='00:00'?'Время уточняется':date('H:i',strtotime($ev['event_date'])) ?></span><?php if($ev['location']): ?><span>⌖ <?= e($ev['location']) ?></span><?php endif; ?></div></div></article><?php endforeach; ?><?php if(!$eventRows): ?><section class="panel empty-inline"><h2>Пока нет опубликованных мероприятий</h2><p>Заглядывай позже — администратор колледжа добавит сюда новые события.</p><a href="<?= url('announcements') ?>" class="text-action">Общие объявления →</a></section><?php endif; ?></section>
                    <?php elseif ($page === 'library'): ?>
                        <?php $resRows=$pdo->query('SELECT title,category,resource_url,description,created_at FROM library_resources ORDER BY category,title')->fetchAll(); ?>
                        <section class="catalog-intro"><span class="eyebrow">РЕСУРСЫ ДЛЯ ОБУЧЕНИЯ</span><h1>Библиотека</h1><p>Подборка учебных материалов, документов и полезных ссылок от колледжа.</p></section><section class="library-grid"><?php foreach($resRows as $res): ?><article class="library-card"><span class="library-icon">▤</span><span class="resource-category"><?= e($res['category']) ?></span><h2><?= e($res['title']) ?></h2><p><?= e($res['description']?:'Учебный ресурс колледжа Avelia.') ?></p><a href="<?= e($res['resource_url']) ?>" target="_blank" rel="noopener noreferrer" class="primary-button">Открыть материал ↗</a></article><?php endforeach; ?><?php if(!$resRows): ?><section class="panel empty-inline"><h2>Библиотека пополняется</h2><p>Администратор скоро добавит материалы, документы и ссылки для самостоятельной работы.</p></section><?php endif; ?></section>
                    <?php elseif ($page === 'support'): ?>
                        <?php
                        $adminMode=$role==='admin';$activeContact=(int)($_GET['with']??0);$contacts=[];
                        if($adminMode){$cq=$pdo->prepare("SELECT u.id,u.name,u.email,r.name role,MAX(sm.created_at) last_message FROM support_messages sm JOIN users u ON u.id=IF(sm.sender_id=?,sm.recipient_id,sm.sender_id) JOIN roles r ON r.id=u.role_id WHERE (sm.sender_id=? OR sm.recipient_id=?) AND u.id<>? AND r.name IN ('student','teacher') GROUP BY u.id,u.name,u.email,r.name ORDER BY last_message DESC");$cq->execute([$user['id'],$user['id'],$user['id'],$user['id']]);$contacts=$cq->fetchAll();if(!$activeContact&&$contacts)$activeContact=(int)$contacts[0]['id'];}
                        $peerId=$adminMode?$activeContact:(int)$pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='admin' ORDER BY u.id LIMIT 1")->fetchColumn();$pq=$pdo->prepare('SELECT id,name FROM users WHERE id=?');$pq->execute([$peerId]);$peer=$pq->fetch();$chatRows=[];
                        if($peerId){$mq=$pdo->prepare('SELECT sm.*,u.name sender_name FROM support_messages sm JOIN users u ON u.id=sm.sender_id WHERE (sm.sender_id=? AND sm.recipient_id=?) OR (sm.sender_id=? AND sm.recipient_id=?) ORDER BY sm.created_at');$mq->execute([$user['id'],$peerId,$peerId,$user['id']]);$chatRows=$mq->fetchAll();}
                        ?>
                        <section class="catalog-intro"><span class="eyebrow">МЫ НА СВЯЗИ</span><h1><?= $adminMode?'Сообщения пользователей':'Центр поддержки' ?></h1><p><?= $adminMode?'Личные обращения студентов и преподавателей':'Напиши администратору — история переписки сохранится в твоём аккаунте.' ?></p></section>
                        <section class="messenger-layout <?= $adminMode?'messenger-admin':'' ?>">
                        <?php if($adminMode): ?><aside class="messenger-contacts"><div class="messenger-contacts-head"><b>Обращения</b><span><?= count($contacts) ?></span></div><?php foreach($contacts as $c): ?><a class="messenger-contact <?= $activeContact===(int)$c['id']?'active':'' ?>" href="<?= url('support',['with'=>$c['id']]) ?>"><span class="messenger-avatar"><?= e(mb_substr($c['name'],0,1)) ?></span><span><b><?= e($c['name']) ?></b><small><?= $c['role']==='student'?'Студент':'Преподаватель' ?></small></span></a><?php endforeach; ?><?php if(!$contacts): ?><p class="messenger-empty">Новых обращений пока нет.</p><?php endif; ?></aside><?php endif; ?>
                        <div class="messenger-window"><header class="messenger-top"><span class="messenger-avatar"><?= e($peer?mb_substr($peer['name'],0,1):'A') ?></span><div><b><?= $adminMode?e($peer['name']??'Выберите обращение'):'Администратор Avelia' ?></b><small><?= $adminMode?'Личный диалог':'Центр поддержки колледжа' ?></small></div><span class="messenger-online">● На связи</span></header>
                        <div class="messenger-messages"><?php foreach($chatRows as $line): ?><article class="messenger-bubble <?= (int)$line['sender_id']===(int)$user['id']?'mine':'theirs' ?>"><p><?= nl2br(e($line['message'])) ?></p><time><?= date('d.m.Y H:i',strtotime($line['created_at'])) ?></time></article><?php endforeach; ?><?php if(!$chatRows): ?><div class="messenger-welcome"><span>✦</span><b>Начните диалог</b><p>Напишите сообщение, и администратор ответит вам здесь.</p></div><?php endif; ?></div>
                        <?php if(!$adminMode||$peer): ?><form method="post" class="messenger-compose"><?= csrf_field() ?><input type="hidden" name="action" value="support_message"><?php if($adminMode): ?><input type="hidden" name="recipient_id" value="<?= $peerId ?>"><?php endif; ?><textarea name="message" required maxlength="3000" rows="2" placeholder="Напишите сообщение..."></textarea><button class="primary-button">Отправить ➤</button></form><?php endif; ?></div></section>
                    <?php elseif ($page === 'admin'): ?>
                        <section class="catalog-intro"><span class="eyebrow">КОЛЛЕДЖ AVELIA · УПРАВЛЕНИЕ</span>
                            <h1>Администрирование</h1>
                            <p>Здесь появляются новые регистрации. Назначай студентам специальность и учебную группу — четыре
                                профильных курса подключатся автоматически.</p>
                        </section>
                        <?php if (isset($_GET['assigned'])): ?>
                            <div class="success-alert">✓ Учебная группа назначена, профильные курсы подключены</div><?php endif; ?>
                        <section class="stats-grid">
                            <article class="stat-card">
                                <strong><?= $pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='student'")->fetchColumn() ?></strong><b>Студентов</b>
                            </article>
                            <article class="stat-card">
                                <strong><?= $pdo->query("SELECT COUNT(*) FROM student_profiles WHERE approval_status='pending'")->fetchColumn() ?></strong><b>Ожидают
                                    группу</b></article>
                            <article class="stat-card">
                                <strong><?= $pdo->query('SELECT COUNT(*) FROM specialties')->fetchColumn() ?></strong><b>Специальностей</b>
                            </article>
                            <article class="stat-card">
                                <strong><?= $pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() ?></strong><b>Учебных
                                    курсов</b></article>
                        </section>
                        <section class="panel admin-students-panel">
                            <div class="section-heading">
                                <div>
                                    <h2>Список учеников</h2>
                                    <p>Новые аккаунты появляются здесь сразу после регистрации.</p>
                                </div>
                            </div>
                            <div class="admin-student-list">
                                <?php $students = $pdo->query("SELECT u.id,u.name,u.email,u.created_at,sp.avatar_path,sp.approval_status,sg.code group_code,s.code specialty_code FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN student_groups sg ON sg.id=sp.group_id LEFT JOIN specialties s ON s.id=sg.specialty_id WHERE r.name='student' ORDER BY (sp.approval_status='pending') DESC,u.created_at DESC")->fetchAll();
                                $groups = $pdo->query('SELECT sg.id,sg.code,s.title specialty_title FROM student_groups sg JOIN specialties s ON s.id=sg.specialty_id ORDER BY s.code')->fetchAll();
                                foreach ($students as $student): ?>
                                    <article class="admin-student-row"><?php if ($student['avatar_path']): ?><img
                                                class="admin-student-avatar admin-student-photo"
                                                src="<?= e(app_asset($student['avatar_path'])) ?>" alt="Фото ученика" loading="lazy"
                                                decoding="async"><?php else: ?><img class="admin-student-avatar admin-student-photo"
                                                src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=160&q=70"
                                                alt="Фото ученика" loading="lazy" decoding="async"><?php endif; ?>
                                        <div class="admin-student-main">
                                            <b><?= e($student['name']) ?></b><small><?= e($student['email']) ?> ·
                                                <?= date('d.m.Y', strtotime($student['created_at'])) ?></small><span
                                                class="<?= ($student['approval_status'] === 'assigned' ? 'status-assigned' : 'status-pending') ?>"><?= $student['approval_status'] === 'assigned' ? 'Группа ' . $student['group_code'] : 'Ожидает назначения' ?></span>
                                        </div>
                                        <form method="post" class="assign-group-form"><?= csrf_field() ?><input type="hidden"
                                                name="action" value="assign_group"><input type="hidden" name="student_id"
                                                value="<?= $student['id'] ?>"><select name="group_id" required>
                                                <option value="">Выбрать группу</option><?php foreach ($groups as $g): ?>
                                                    <option value="<?= $g['id'] ?>"
                                                        <?= ($student['group_code'] === $g['code'] ? 'selected' : '') ?>><?= e($g['code']) ?> ·
                                                        <?= e($g['specialty_title']) ?></option><?php endforeach; ?>
                                            </select><button class="primary-button">Назначить</button></form>
                                    </article><?php endforeach; ?>
                            </div>
                        </section>
                        <section class="panel admin-specialties-panel">
                            <div class="section-heading">
                                <div>
                                    <h2>Специальности колледжа</h2>
                                    <p>По четыре профильных курса на каждое направление.</p>
                                </div>
                            </div>
                            <div class="specialty-admin-grid">
                                <?php foreach ($pdo->query('SELECT s.code,s.title,s.cover_url,sg.code group_code,COUNT(cs.course_id) course_count FROM specialties s JOIN student_groups sg ON sg.specialty_id=s.id LEFT JOIN course_specialties cs ON cs.specialty_id=s.id GROUP BY s.id,sg.id ORDER BY s.code') as $sp): ?>
                                    <article><img src="<?= e($sp['cover_url']) ?>" alt=""
                                            loading="lazy"><span><?= e($sp['code']) ?></span><b><?= e($sp['title']) ?></b><small><?= e($sp['group_code']) ?>
                                            · <?= (int) $sp['course_count'] ?> курса</small></article><?php endforeach; ?>
                            </div>
                        </section>
                        <section class="panel admin-specialties-panel">
                            <div class="section-heading">
                                <div>
                                    <h2>Преподавательский состав</h2>
                                    <p>Преподаватели профильных дисциплин колледжа.</p>
                                </div>
                            </div>
                            <div class="admin-teacher-grid">
                                <?php foreach ($pdo->query("SELECT DISTINCT u.id,u.name,u.email,tp.avatar_path,s.code specialty_code,s.title specialty_title FROM users u LEFT JOIN teacher_profiles tp ON tp.user_id=u.id JOIN teacher_specialties ts ON ts.teacher_id=u.id JOIN specialties s ON s.id=ts.specialty_id ORDER BY s.code") as $teacher): ?>
                                    <article><?php if (!empty($teacher['avatar_path'])): ?><img class="teacher-photo-mark teacher-photo-image" src="<?= e(app_asset($teacher['avatar_path'])) ?>" alt="Фото преподавателя" loading="lazy" decoding="async"><?php else: ?><span class="teacher-photo-mark teacher-initial"><?= e(mb_strtoupper(mb_substr($teacher['name'],0,1))) ?></span><?php endif; ?>
                                        <div><b><?= e($teacher['name']) ?></b><small><?= e($teacher['specialty_code']) ?> ·
                                                <?= e($teacher['specialty_title']) ?></small><small><?= e($teacher['email']) ?></small>
                                        </div>
                                    </article><?php endforeach; ?>
                            </div>
                        </section>

                        <section class="v10-admin-grid">
                            <article class="v10-module panel"><div class="v10-module-icon">◷</div><div><h2>Аналитика колледжа</h2><p>Сводные показатели по учебному процессу.</p></div><div class="v10-metrics"><span><b><?= (int)$pdo->query("SELECT COUNT(*) FROM attendance_records WHERE status='present'")->fetchColumn() ?></b><small>отметок «присутствует»</small></span><span><b><?= (int)$pdo->query("SELECT COUNT(*) FROM submissions")->fetchColumn() ?></b><small>отправлено работ</small></span><span><b><?= (int)$pdo->query("SELECT COUNT(*) FROM grades")->fetchColumn() ?></b><small>оценок выставлено</small></span><span><b><?= (int)$pdo->query("SELECT COUNT(*) FROM certificates")->fetchColumn() ?></b><small>сертификатов выдано</small></span></div></article>
                            <article class="v10-module panel"><div class="v10-module-icon">✦</div><div><h2>Календарь колледжа</h2><p>Создавай события — они появятся в календарном разделе.</p></div><form method="post" class="v10-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_event"><label>Название события</label><input name="title" required maxlength="190" placeholder="Например, День открытых дверей"><div class="v10-form-row"><div><label>Дата и время</label><input type="datetime-local" name="event_date" required></div><div><label>Место</label><input name="location" placeholder="Актовый зал"></div></div><label>Описание</label><textarea name="description" rows="2" maxlength="3000" placeholder="Краткая информация"></textarea><button class="primary-button">Опубликовать событие</button></form></article>
                            <article class="v10-module panel"><div class="v10-module-icon">▤</div><div><h2>Библиотека</h2><p>Добавляй методички, документы и ссылки на учебные ресурсы.</p></div><form method="post" class="v10-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_resource"><label>Название ресурса</label><input name="title" required maxlength="190" placeholder="Методические рекомендации"><div class="v10-form-row"><div><label>Категория</label><input name="category" maxlength="90" placeholder="Документы / IT"></div><div><label>Ссылка</label><input name="resource_url" type="url" required placeholder="https://..."></div></div><label>Описание</label><textarea name="description" rows="2" maxlength="3000"></textarea><button class="primary-button">Добавить в библиотеку</button></form></article>
                            <article class="v10-module panel"><div class="v10-module-icon">♧</div><div><h2>Сертификаты</h2><p>Отмечай достижения и выдавай сертификаты студентам.</p></div><form method="post" class="v10-form"><?= csrf_field() ?><input type="hidden" name="action" value="issue_certificate"><label>Студент</label><select name="student_id" required><option value="">Выбрать студента</option><?php foreach($pdo->query("SELECT u.id,u.name,sg.code FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN student_groups sg ON sg.id=sp.group_id WHERE r.name='student' ORDER BY u.name") as $certStudent): ?><option value="<?= (int)$certStudent['id'] ?>"><?= e($certStudent['name']) ?><?= $certStudent['code']?' · '.e($certStudent['code']):'' ?></option><?php endforeach; ?></select><label>Название сертификата</label><input name="certificate_title" required maxlength="190" placeholder="Успешное завершение курса"><div class="v10-form-row"><div><label>Дата выдачи</label><input type="date" name="issued_at" value="<?= date('Y-m-d') ?>" required></div><div><label>Комментарий</label><input name="note" maxlength="500" placeholder="Дополнительная информация"></div></div><button class="primary-button">Выдать сертификат</button></form></article>
                        </section>
                        <?php if(isset($_GET['event_added'])): ?><div class="success-alert">✓ Событие опубликовано</div><?php endif; ?><?php if(isset($_GET['resource_added'])): ?><div class="success-alert">✓ Ресурс добавлен в библиотеку</div><?php endif; ?><?php if(isset($_GET['certificate_added'])): ?><div class="success-alert">✓ Сертификат выдан</div><?php endif; ?>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Ближайшие события</h2><p>Опубликованные мероприятия колледжа.</p></div></div><?php $v10Events=$pdo->query('SELECT * FROM college_events WHERE event_date>=NOW() ORDER BY event_date LIMIT 8')->fetchAll(); ?><?php if($v10Events): ?><div class="v10-list"><?php foreach($v10Events as $ev): ?><article><div class="v10-date-chip"><b><?= date('d',strtotime($ev['event_date'])) ?></b><small><?= $monthLabels[date('M',strtotime($ev['event_date']))] ?? date('M',strtotime($ev['event_date'])) ?></small></div><div><b><?= e($ev['title']) ?></b><small><?= date('d.m.Y · H:i',strtotime($ev['event_date'])) ?><?= $ev['location']?' · '.e($ev['location']):'' ?></small><?php if($ev['description']): ?><p><?= e($ev['description']) ?></p><?php endif; ?></div></article><?php endforeach; ?></div><?php else: ?><div class="empty-inline"><p>События пока не опубликованы. Создай первое событие выше.</p></div><?php endif; ?></section>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Учебная библиотека</h2><p>Материалы, доступные преподавателям и студентам.</p></div></div><?php $v10Resources=$pdo->query('SELECT * FROM library_resources ORDER BY created_at DESC LIMIT 12')->fetchAll(); ?><?php if($v10Resources): ?><div class="v10-resource-grid"><?php foreach($v10Resources as $res): ?><a class="v10-resource" href="<?= e($res['resource_url']) ?>" target="_blank" rel="noopener"><span><?= e($res['category']) ?></span><b><?= e($res['title']) ?></b><?php if($res['description']): ?><p><?= e($res['description']) ?></p><?php endif; ?><small>Открыть ресурс ↗</small></a><?php endforeach; ?></div><?php else: ?><div class="empty-inline"><p>Добавленные материалы появятся здесь.</p></div><?php endif; ?></section>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Электронный журнал</h2><p>Последние оценки по отправленным заданиям.</p></div></div><?php $journalRows=$pdo->query("SELECT u.name student_name,sg.code group_code,c.title course_title,a.title assignment_title,gr.score,gr.feedback,gr.graded_at FROM grades gr JOIN submissions sub ON sub.id=gr.submission_id JOIN assignments a ON a.id=sub.assignment_id JOIN courses c ON c.id=a.course_id JOIN users u ON u.id=sub.user_id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN student_groups sg ON sg.id=sp.group_id ORDER BY gr.graded_at DESC LIMIT 20")->fetchAll(); ?><?php if($journalRows): ?><div class="v10-table-scroll"><table class="v10-table"><thead><tr><th>Студент</th><th>Группа</th><th>Дисциплина / задание</th><th>Оценка</th><th>Дата</th></tr></thead><tbody><?php foreach($journalRows as $jr): ?><tr><td><?= e($jr['student_name']) ?></td><td><?= e($jr['group_code']??'—') ?></td><td><?= e($jr['course_title']) ?><small><?= e($jr['assignment_title']) ?></small></td><td><span class="v10-score"><?= e($jr['score']) ?></span></td><td><?= date('d.m.Y',strtotime($jr['graded_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-inline"><p>Оценки появятся, когда преподаватели начнут проверять задания.</p></div><?php endif; ?></section>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Посещаемость</h2><p>Администратор может просматривать отметки всех групп.</p></div></div><?php $attendanceGroup=(int)($_GET['group_id']??0);$attendanceGroups=$pdo->query('SELECT sg.id,sg.code FROM student_groups sg ORDER BY sg.code')->fetchAll();if(!$attendanceGroup&&$attendanceGroups)$attendanceGroup=(int)$attendanceGroups[0]['id'];$attDate=$_GET['date']??date('Y-m-d');$attView=$pdo->prepare("SELECT u.name,sg.code,ar.status,ar.comment,ar.lesson_date FROM attendance_records ar JOIN users u ON u.id=ar.student_id JOIN student_groups sg ON sg.id=ar.group_id WHERE ar.group_id=? AND ar.lesson_date=? ORDER BY u.name");$attView->execute([$attendanceGroup,$attDate]); ?><?php if($attendanceGroups): ?><form method="get" class="v10-filter"><input type="hidden" name="page" value="admin"><select name="group_id"><?php foreach($attendanceGroups as $ag): ?><option value="<?= (int)$ag['id'] ?>" <?= $attendanceGroup===(int)$ag['id']?'selected':'' ?>><?= e($ag['code']) ?></option><?php endforeach; ?></select><input type="date" name="date" value="<?= e($attDate) ?>"><button class="secondary-button">Показать</button></form><?php endif; ?><div class="v10-attendance-summary"><?php foreach(['present'=>'Присутствует','late'=>'Опоздание','absent'=>'Отсутствует'] as $key=>$label): $countQ=$pdo->prepare('SELECT COUNT(*) FROM attendance_records WHERE group_id=? AND lesson_date=? AND status=?');$countQ->execute([$attendanceGroup,$attDate,$key]); ?><span><b><?= (int)$countQ->fetchColumn() ?></b><?= e($label) ?></span><?php endforeach; ?></div><?php if($attView->rowCount()): ?><div class="v10-list"><?php foreach($attView as $av): ?><article><b><?= e($av['name']) ?></b><span class="attendance-pill <?= e($av['status']) ?>"><?= ['present'=>'Присутствует','late'=>'Опоздание','absent'=>'Отсутствует'][$av['status']] ?></span><?php if($av['comment']): ?><small><?= e($av['comment']) ?></small><?php endif; ?></article><?php endforeach; ?></div><?php else: ?><div class="empty-inline"><p>Для этой группы и даты ещё нет отметок посещаемости.</p></div><?php endif; ?></section>
                    <?php elseif ($page === 'teacher'): ?>
                        <section class="catalog-intro"><span class="eyebrow">КОЛЛЕДЖ AVELIA</span>
                            <h1>Кабинет преподавателя</h1>
                            <p>Твои учебные курсы и список студентов закреплённых за тобой групп.</p>
                        </section>
                        <section class="panel">
                            <div class="section-heading">
                                <div>
                                    <h2>Мои курсы</h2>
                                    <p>Дисциплины, которые ты ведёшь</p>
                                </div><a href="<?= url('catalog') ?>">Весь каталог →</a>
                            </div>
                            <div class="course-grid">
                                <?php $myCourses = $pdo->prepare('SELECT DISTINCT c.*,u.name teacher_name FROM courses c JOIN course_specialties cs ON cs.course_id=c.id JOIN teacher_specialties ts ON ts.specialty_id=cs.specialty_id LEFT JOIN users u ON u.id=c.teacher_id WHERE ts.teacher_id=? ORDER BY c.id');
                                $myCourses->execute([$user['id']]);
                                foreach ($myCourses->fetchAll() as $tc)
                                    render_course_card($tc, []); ?>
                            </div>
                        </section>
                        <section class="panel teacher-students-panel">
                            <?php
                            // У каждого преподавателя закреплена ровно одна специальность и соответствующая ей группа.
                            // Состав группы берётся из student_profiles, поэтому перевод студента администратором отражается автоматически.
                            $teacherGroupSql = "SELECT DISTINCT sg.id,sg.code,s.title specialty_title FROM student_groups sg JOIN specialties s ON s.id=sg.specialty_id JOIN teacher_specialties ts ON ts.specialty_id=sg.specialty_id WHERE ts.teacher_id=? ORDER BY sg.code";
                            $teacherGroupsQ=$pdo->prepare($teacherGroupSql);$teacherGroupsQ->execute([$user['id']]);$teacherGroups=$teacherGroupsQ->fetchAll();
                            $selectedTeacherGroup=(int)($_GET['teacher_group_id']??0);
                            $allowedTeacherGroupIds=array_map(static fn($g)=>(int)$g['id'],$teacherGroups);
                            if($selectedTeacherGroup&&!in_array($selectedTeacherGroup,$allowedTeacherGroupIds,true))$selectedTeacherGroup=0;
                            $studentSql="SELECT DISTINCT u.id,u.name,u.email,sp.avatar_path,sg.code group_code,s.title specialty_title FROM student_profiles sp JOIN student_groups sg ON sg.id=sp.group_id JOIN specialties s ON s.id=sg.specialty_id JOIN users u ON u.id=sp.user_id JOIN roles r ON r.id=u.role_id WHERE r.name='student' AND sp.approval_status='assigned' AND EXISTS (SELECT 1 FROM teacher_specialties ts WHERE ts.teacher_id=? AND ts.specialty_id=sg.specialty_id)";
                            if($selectedTeacherGroup)$studentSql.=' AND sg.id=?';
                            $studentSql.=' ORDER BY sg.code,u.name';
                            $studentsQ=$pdo->prepare($studentSql);$studentParams=[$user['id']];if($selectedTeacherGroup)$studentParams[]=$selectedTeacherGroup;$studentsQ->execute($studentParams);$teacherStudents=$studentsQ->fetchAll();
                            ?>
                            <div class="section-heading"><div><h2>Мои ученики</h2><p>Ученики твоей закреплённой группы · <?= count($teacherStudents) ?> в списке</p></div>
                                <?php if($teacherGroups): ?><form method="get" class="v10-filter"><input type="hidden" name="page" value="teacher"><select name="teacher_group_id" onchange="this.form.submit()"><option value="0">Все мои группы</option><?php foreach($teacherGroups as $tg): ?><option value="<?= (int)$tg['id'] ?>" <?= $selectedTeacherGroup===(int)$tg['id']?'selected':'' ?>><?= e($tg['code']) ?> · <?= e($tg['specialty_title']) ?></option><?php endforeach; ?></select></form><?php endif; ?>
                            </div>
                            <?php if ($teacherStudents): ?>
                                <div class="teacher-student-grid"><?php foreach ($teacherStudents as $ts): ?>
                                        <article class="teacher-student-card"><?php if ($ts['avatar_path']): ?><img src="<?= e(app_asset($ts['avatar_path'])) ?>" alt="Фото ученика" loading="lazy" decoding="async"><?php else: ?><img class="teacher-student-avatar" src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=180&q=75" alt="Фото ученика" loading="lazy" decoding="async"><?php endif; ?>
                                            <div><b><?= e($ts['name']) ?></b><small><?= e($ts['group_code']) ?> · <?= e($ts['specialty_title']) ?></small><small><?= e($ts['email']) ?></small></div>
                                        </article><?php endforeach; ?></div>
                            <?php else: ?><div class="empty-inline"><p><?= $teacherGroups?'В выбранной группе пока нет студентов. Если администратор изменит студенту группу, он появится здесь автоматически.':'За тобой пока не закреплены группы или профильные дисциплины.' ?></p></div><?php endif; ?>
                        </section>
                        <section class="panel teacher-assignment-panel">
                            <div class="section-heading"><div><h2>Задания на проверку</h2><p>Ответы студентов по твоим дисциплинам — выставляй баллы и оставляй комментарии.</p></div></div>
                            <?php
                            $assignmentReviewQ=$pdo->prepare("SELECT sub.id submission_id,sub.answer,sub.submitted_at,a.title assignment_title,a.max_score,c.title course_title,u.name student_name,sg.code group_code,gr.score,gr.feedback FROM submissions sub JOIN assignments a ON a.id=sub.assignment_id JOIN courses c ON c.id=a.course_id JOIN users u ON u.id=sub.user_id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN student_groups sg ON sg.id=sp.group_id LEFT JOIN grades gr ON gr.submission_id=sub.id WHERE EXISTS(SELECT 1 FROM course_specialties cs JOIN teacher_specialties ts ON ts.specialty_id=cs.specialty_id WHERE cs.course_id=c.id AND ts.teacher_id=?) ORDER BY sub.submitted_at DESC");
                            $assignmentReviewQ->execute([$user['id']]);$assignmentReviews=$assignmentReviewQ->fetchAll();
                            ?>
                            <?php if($assignmentReviews): ?><div class="assignment-review-list"><?php foreach($assignmentReviews as $review): ?>
                                <article class="assignment-review-card"><div class="assignment-review-head"><div><b><?= e($review['student_name']) ?></b><small><?= e($review['group_code']??'Без группы') ?> · <?= e($review['course_title']) ?></small></div><span><?= date('d.m.Y H:i',strtotime($review['submitted_at'])) ?></span></div><h3><?= e($review['assignment_title']) ?></h3><div class="assignment-student-answer"><?= nl2br(e($review['answer'])) ?></div>
                                <form method="post" class="assignment-grade-form"><?= csrf_field() ?><input type="hidden" name="action" value="grade_assignment"><input type="hidden" name="submission_id" value="<?= (int)$review['submission_id'] ?>"><label>Оценка (до <?= e($review['max_score']) ?>)</label><input type="number" name="score" min="0" max="100" step="0.5" required value="<?= e($review['score']??'') ?>"><label>Комментарий студенту</label><textarea name="feedback" rows="2" maxlength="3000" placeholder="Что получилось хорошо и что можно улучшить..."><?= e($review['feedback']??'') ?></textarea><button class="primary-button"><?= $review['score']!==null?'Обновить оценку':'Выставить оценку' ?> ✓</button></form></article>
                            <?php endforeach; ?></div><?php else: ?><div class="empty-inline"><p>Отправленные студентами задания появятся здесь. Ты сможешь проверить ответ и выставить оценку.</p></div><?php endif; ?>
                        </section>
                        <section class="panel teacher-submissions-panel">
                            <div class="section-heading">
                                <div>
                                    <h2>Работы студентов</h2>
                                    <p>Отправленные файлы по твоим дисциплинам</p>
                                </div>
                            </div>
                            <?php $submissionsQ = $pdo->prepare("SELECT ls.id,ls.original_name,ls.file_size,ls.comment,ls.status,ls.submitted_at,u.name student_name,c.title course_title,l.title lesson_title,sg.code group_code FROM lesson_submissions ls JOIN lessons l ON l.id=ls.lesson_id JOIN modules m ON m.id=l.module_id JOIN courses c ON c.id=m.course_id JOIN users u ON u.id=ls.user_id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN student_groups sg ON sg.id=sp.group_id WHERE EXISTS(SELECT 1 FROM course_specialties cs JOIN teacher_specialties ts ON ts.specialty_id=cs.specialty_id WHERE cs.course_id=c.id AND ts.teacher_id=?) ORDER BY ls.submitted_at DESC");
                            $submissionsQ->execute([$user['id']]);
                            $teacherSubmissions = $submissionsQ->fetchAll();
                            if ($teacherSubmissions): ?>
                                <div class="teacher-submission-list"><?php foreach ($teacherSubmissions as $work): ?>
                                        <article class="teacher-submission-row">
                                            <div class="submission-file-icon">↥</div>
                                            <div class="teacher-submission-info"><b><?= e($work['student_name']) ?>
                                                    <small><?= e($work['group_code'] ?? 'Без группы') ?></small></b><span><?= e($work['course_title']) ?>
                                                    · <?= e($work['lesson_title']) ?></span><small><?= e($work['original_name']) ?> ·
                                                    <?= round((int) $work['file_size'] / 1024) ?> КБ ·
                                                    <?= date('d.m.Y H:i', strtotime($work['submitted_at'])) ?></small><?php if ($work['comment']): ?>
                                                    <p><?= nl2br(e($work['comment'])) ?></p><?php endif; ?>
                                            </div>
                                            <div class="teacher-submission-actions"><span
                                                    class="submission-state"><?= $work['status'] === 'reviewed' ? 'Проверено' : ($work['status'] === 'reviewing' ? 'На проверке' : 'Новое') ?></span><a
                                                    class="primary-button" href="index.php?download_submission=<?= $work['id'] ?>">Скачать
                                                    файл ↓</a></div>
                                        </article><?php endforeach; ?>
                                </div><?php else: ?>
                                <div class="empty-inline">
                                    <p>Пока никто не отправлял работы. Когда студент прикрепит файл к уроку, он появится здесь.</p>
                                </div><?php endif; ?>
                        </section>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Посещаемость и электронный журнал</h2><p>Отмечай присутствие, опоздания и отсутствие только в своих группах.</p></div></div>
                        <?php $teacherGroupsQ=$pdo->prepare("SELECT sg.id,sg.code FROM student_groups sg JOIN teacher_specialties ts ON ts.specialty_id=sg.specialty_id WHERE ts.teacher_id=? ORDER BY sg.code");$teacherGroupsQ->execute([$user['id']]);$teacherGroups=$teacherGroupsQ->fetchAll();$attendanceGroup=(int)($_GET['group_id']??0);if(!$attendanceGroup&&$teacherGroups)$attendanceGroup=(int)$teacherGroups[0]['id'];$attDate=$_GET['date']??date('Y-m-d');$attStudentsQ=$pdo->prepare("SELECT u.id,u.name,ar.status,ar.comment FROM student_profiles sp JOIN users u ON u.id=sp.user_id LEFT JOIN attendance_records ar ON ar.student_id=u.id AND ar.lesson_date=? WHERE sp.group_id=? ORDER BY u.name");$attStudentsQ->execute([$attDate,$attendanceGroup]);$attStudents=$attStudentsQ->fetchAll(); ?>
                        <?php if(isset($_GET['attendance_saved'])): ?><div class="success-alert">✓ Посещаемость сохранена</div><?php endif; ?><?php if(isset($_GET['attendance_error'])): ?><div class="error-alert">Не удалось сохранить: проверь группу и дату.</div><?php endif; ?>
                        <?php if($teacherGroups): ?><form method="get" class="v10-filter"><input type="hidden" name="page" value="teacher"><select name="group_id"><?php foreach($teacherGroups as $tg): ?><option value="<?= (int)$tg['id'] ?>" <?= $attendanceGroup===(int)$tg['id']?'selected':'' ?>><?= e($tg['code']) ?></option><?php endforeach; ?></select><input type="date" name="date" value="<?= e($attDate) ?>"><button class="secondary-button">Открыть журнал</button></form><form method="post" class="v10-attendance-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_attendance"><input type="hidden" name="group_id" value="<?= $attendanceGroup ?>"><input type="hidden" name="lesson_date" value="<?= e($attDate) ?>"><?php if($attStudents): ?><div class="v10-attendance-list"><?php foreach($attStudents as $ats): ?><article><div><b><?= e($ats['name']) ?></b><?php if($ats['comment']): ?><small><?= e($ats['comment']) ?></small><?php endif; ?></div><select name="status[<?= (int)$ats['id'] ?>]" class="attendance-select"><option value="present" <?= ($ats['status']??'present')==='present'?'selected':'' ?>>Присутствует</option><option value="late" <?= ($ats['status']??'')==='late'?'selected':'' ?>>Опоздание</option><option value="absent" <?= ($ats['status']??'')==='absent'?'selected':'' ?>>Отсутствует</option></select><input name="comment[<?= (int)$ats['id'] ?>]" maxlength="500" placeholder="Комментарий (необязательно)" value="<?= e($ats['comment']??'') ?>"></article><?php endforeach; ?></div><button class="primary-button">Сохранить отметки</button><?php else: ?><div class="empty-inline"><p>В выбранной группе пока нет студентов.</p></div><?php endif; ?></form><?php else: ?><div class="empty-inline"><p>Группы появятся после закрепления специальности за преподавателем.</p></div><?php endif; ?>
                        </section>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Календарь колледжа</h2><p>Ближайшие мероприятия и важные даты.</p></div></div><?php $teacherEvents=$pdo->query('SELECT * FROM college_events WHERE event_date>=NOW() ORDER BY event_date LIMIT 8')->fetchAll(); ?><?php if($teacherEvents): ?><div class="v10-list"><?php foreach($teacherEvents as $tev): ?><article><div class="v10-date-chip"><b><?= date('d',strtotime($tev['event_date'])) ?></b><small><?= mb_strtoupper(date('M',strtotime($tev['event_date']))) ?></small></div><div><b><?= e($tev['title']) ?></b><small><?= date('d.m.Y · H:i',strtotime($tev['event_date'])) ?><?= $tev['location']?' · '.e($tev['location']):'' ?></small><?php if($tev['description']): ?><p><?= e($tev['description']) ?></p><?php endif; ?></div></article><?php endforeach; ?></div><?php else: ?><div class="empty-inline"><p>Администратор пока не публиковал мероприятия.</p></div><?php endif; ?></section>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Мои оценки — журнал</h2><p>Последние оценки по дисциплинам, которые ты ведёшь.</p></div></div><?php $teacherJournalQ=$pdo->prepare("SELECT u.name student_name,sg.code group_code,c.title course_title,a.title assignment_title,gr.score,gr.graded_at FROM grades gr JOIN submissions sub ON sub.id=gr.submission_id JOIN assignments a ON a.id=sub.assignment_id JOIN courses c ON c.id=a.course_id JOIN users u ON u.id=sub.user_id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN student_groups sg ON sg.id=sp.group_id WHERE EXISTS(SELECT 1 FROM course_specialties cs JOIN teacher_specialties ts ON ts.specialty_id=cs.specialty_id WHERE cs.course_id=c.id AND ts.teacher_id=?) ORDER BY gr.graded_at DESC LIMIT 25");$teacherJournalQ->execute([$user['id']]);$teacherJournal=$teacherJournalQ->fetchAll(); ?><?php if($teacherJournal): ?><div class="v10-table-scroll"><table class="v10-table"><thead><tr><th>Студент</th><th>Группа</th><th>Дисциплина</th><th>Задание</th><th>Баллы</th></tr></thead><tbody><?php foreach($teacherJournal as $tj): ?><tr><td><?= e($tj['student_name']) ?></td><td><?= e($tj['group_code']??'—') ?></td><td><?= e($tj['course_title']) ?></td><td><?= e($tj['assignment_title']) ?></td><td><span class="v10-score"><?= e($tj['score']) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-inline"><p>Оценки будут отображаться после проверки заданий.</p></div><?php endif; ?></section>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Библиотека колледжа</h2><p>Методические материалы, ссылки и документы от администратора.</p></div></div><?php $teacherResources=$pdo->query('SELECT * FROM library_resources ORDER BY created_at DESC')->fetchAll(); ?><?php if($teacherResources): ?><div class="v10-resource-grid"><?php foreach($teacherResources as $res): ?><a class="v10-resource" href="<?= e($res['resource_url']) ?>" target="_blank" rel="noopener"><span><?= e($res['category']) ?></span><b><?= e($res['title']) ?></b><?php if($res['description']): ?><p><?= e($res['description']) ?></p><?php endif; ?><small>Открыть ↗</small></a><?php endforeach; ?></div><?php else: ?><div class="empty-inline"><p>Материалы будут опубликованы администратором.</p></div><?php endif; ?></section>
                        <section class="panel v10-list-panel"><div class="section-heading"><div><h2>Сертификаты студентов</h2><p>Сертификаты, выданные администрацией колледжа.</p></div></div><?php $teacherCerts=$pdo->query("SELECT cert.title,cert.issued_at,cert.code,u.name student_name,sg.code group_code FROM certificates cert JOIN users u ON u.id=cert.student_id LEFT JOIN student_profiles sp ON sp.user_id=u.id LEFT JOIN student_groups sg ON sg.id=sp.group_id ORDER BY cert.issued_at DESC LIMIT 20")->fetchAll(); ?><?php if($teacherCerts): ?><div class="v10-list"><?php foreach($teacherCerts as $tc): ?><article><div><b><?= e($tc['title']) ?></b><small><?= e($tc['student_name']) ?> · <?= e($tc['group_code']??'без группы') ?></small></div><span class="v10-score"><?= e($tc['code']) ?></span><small><?= date('d.m.Y',strtotime($tc['issued_at'])) ?></small></article><?php endforeach; ?></div><?php else: ?><div class="empty-inline"><p>Выданные сертификаты появятся здесь.</p></div><?php endif; ?></section>
<?php endif; ?>
                    <footer class="page-footer"><span>© 2026 Avelia · Образовательная платформа</span><span>Создано для
                            твоего развития</span></footer>
                </div>
            </main>
        </div><?php endif; ?>
    <script src="assets/js/main.js"></script>
</body>

</html>