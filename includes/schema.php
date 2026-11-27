<?php
function avelia_install(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS roles (id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(30) NOT NULL UNIQUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, role_id TINYINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_users_role FOREIGN KEY(role_id) REFERENCES roles(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS support_messages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, sender_id BIGINT UNSIGNED NOT NULL, recipient_id BIGINT UNSIGNED NOT NULL, message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_support_recipient(recipient_id,created_at), INDEX idx_support_sender(sender_id,created_at), CONSTRAINT fk_support_sender FOREIGN KEY(sender_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_support_recipient FOREIGN KEY(recipient_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS student_profiles (user_id BIGINT UNSIGNED PRIMARY KEY, bio TEXT NULL, avatar_color VARCHAR(20) DEFAULT '#DCE8FF', CONSTRAINT fk_sp_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS teacher_profiles (user_id BIGINT UNSIGNED PRIMARY KEY, bio TEXT NULL, specialization VARCHAR(190) NULL, experience_years TINYINT UNSIGNED DEFAULT 1, avatar_color VARCHAR(20) DEFAULT '#E9E2FF', CONSTRAINT fk_tp_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS courses (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, slug VARCHAR(210) NOT NULL UNIQUE, category VARCHAR(90) NOT NULL, level VARCHAR(40) NOT NULL, description TEXT NOT NULL, teacher_id BIGINT UNSIGNED NULL, lessons_count SMALLINT UNSIGNED NOT NULL DEFAULT 0, hours DECIMAL(5,1) NOT NULL DEFAULT 0, rating DECIMAL(2,1) NOT NULL DEFAULT 4.8, image_url VARCHAR(500) NULL, accent VARCHAR(20) DEFAULT '#6D9EFF', is_published TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_courses_teacher FOREIGN KEY(teacher_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS enrollments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, course_id BIGINT UNSIGNED NOT NULL, enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, status ENUM('active','completed','paused') DEFAULT 'active', UNIQUE KEY uq_enrollment(user_id,course_id), CONSTRAINT fk_en_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_en_course FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS modules (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, sort_order SMALLINT UNSIGNED DEFAULT 0, CONSTRAINT fk_modules_course FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lessons (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, module_id BIGINT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, duration_minutes SMALLINT UNSIGNED DEFAULT 15, sort_order SMALLINT UNSIGNED DEFAULT 0, CONSTRAINT fk_lessons_module FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lesson_submissions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, lesson_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, original_name VARCHAR(255) NOT NULL, stored_path VARCHAR(500) NOT NULL, mime_type VARCHAR(120) NOT NULL, file_size BIGINT UNSIGNED NOT NULL, comment TEXT NULL, status ENUM('submitted','reviewing','reviewed') NOT NULL DEFAULT 'submitted', submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, reviewed_at TIMESTAMP NULL DEFAULT NULL, INDEX idx_lesson_submissions_lesson(lesson_id,submitted_at), INDEX idx_lesson_submissions_user(user_id,lesson_id), CONSTRAINT fk_lsub_lesson FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE, CONSTRAINT fk_lsub_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lesson_progress (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, lesson_id BIGINT UNSIGNED NOT NULL, completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_lesson_progress(user_id,lesson_id), CONSTRAINT fk_lp_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_lp_lesson FOREIGN KEY(lesson_id) REFERENCES lessons(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS assignments (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, due_date DATE NULL, max_score DECIMAL(5,2) DEFAULT 100, CONSTRAINT fk_assign_course FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS submissions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, assignment_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, answer TEXT NULL, submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_submission(assignment_id,user_id), CONSTRAINT fk_sub_assignment FOREIGN KEY(assignment_id) REFERENCES assignments(id) ON DELETE CASCADE, CONSTRAINT fk_sub_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS grades (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, submission_id BIGINT UNSIGNED NOT NULL UNIQUE, teacher_id BIGINT UNSIGNED NULL, score DECIMAL(5,2) NOT NULL, feedback TEXT NULL, graded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_grade_submission FOREIGN KEY(submission_id) REFERENCES submissions(id) ON DELETE CASCADE, CONSTRAINT fk_grade_teacher FOREIGN KEY(teacher_id) REFERENCES users(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_log (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, action VARCHAR(120) NOT NULL, details VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_activity_user(user_id,created_at), CONSTRAINT fk_activity_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Безопасные миграции для уже существующей базы данных.
    $profileColumns = $pdo->query("SHOW COLUMNS FROM student_profiles")->fetchAll(PDO::FETCH_COLUMN);
    foreach ([
        'avatar_path' => "ALTER TABLE student_profiles ADD avatar_path VARCHAR(255) NULL",
        'cover_path' => "ALTER TABLE student_profiles ADD cover_path VARCHAR(255) NULL",
        'birth_date' => "ALTER TABLE student_profiles ADD birth_date DATE NULL",
        'city' => "ALTER TABLE student_profiles ADD city VARCHAR(120) NULL",
    ] as $column => $alter) {
        if (!in_array($column, $profileColumns, true))
            $pdo->exec($alter);
    }
    $teacherColumns = $pdo->query("SHOW COLUMNS FROM teacher_profiles")->fetchAll(PDO::FETCH_COLUMN);
    foreach ([
        'avatar_path' => "ALTER TABLE teacher_profiles ADD avatar_path VARCHAR(255) NULL",
        'cover_path' => "ALTER TABLE teacher_profiles ADD cover_path VARCHAR(255) NULL",
        'birth_date' => "ALTER TABLE teacher_profiles ADD birth_date DATE NULL",
        'city' => "ALTER TABLE teacher_profiles ADD city VARCHAR(120) NULL",
    ] as $column => $alter) {
        if (!in_array($column, $teacherColumns, true))
            $pdo->exec($alter);
    }

    foreach (['student', 'teacher', 'admin'] as $role) {
        $s = $pdo->prepare('INSERT IGNORE INTO roles(name) VALUES(?)');
        $s->execute([$role]);
    }
    $roleIds = $pdo->query('SELECT name,id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
    $users = [
        ['Анастасия', 'anastasia@avelia.local', 'student', 'Demo123!', '#DCE8FF', 'Учусь веб-разработке и дизайну.'],
        ['Мария', 'maria@avelia.local', 'student', 'Demo123!', '#F1E7FF', 'Интересуюсь дизайном и цифровыми продуктами.'],
        ['Алексей', 'alexey@avelia.local', 'student', 'Demo123!', '#DDF6EE', 'Изучаю программирование и аналитику.'],
        ['Мария Волкова', 'teacher@avelia.local', 'teacher', 'Demo123!', '#F1E7FF', 'Преподаватель UI/UX и графического дизайна.'],
        ['Александр Морозов', 'teacher2@avelia.local', 'teacher', 'Demo123!', '#DCEEFF', 'Преподаватель программирования и веб-разработки.'],
        ['Администратор', 'admin@avelia.local', 'admin', 'Demo123!', '#E8ECF5', 'Управление образовательной платформой.'],
    ];
    $insert = $pdo->prepare('INSERT IGNORE INTO users(role_id,name,email,password_hash) VALUES(?,?,?,?)');
    foreach ($users as $u)
        $insert->execute([$roleIds[$u[2]], $u[0], $u[1], password_hash($u[3], PASSWORD_DEFAULT)]);
    $allUsers = $pdo->query('SELECT email,id FROM users')->fetchAll(PDO::FETCH_KEY_PAIR);
    $studentProfile = $pdo->prepare('INSERT IGNORE INTO student_profiles(user_id,bio,avatar_color) VALUES(?,?,?)');
    $teacherProfile = $pdo->prepare('INSERT IGNORE INTO teacher_profiles(user_id,bio,specialization,experience_years,avatar_color) VALUES(?,?,?,?,?)');
    foreach ($users as $u) {
        $id = $allUsers[$u[1]];
        if ($u[2] === 'student')
            $studentProfile->execute([$id, $u[5], $u[4]]);
        if ($u[2] === 'teacher')
            $teacherProfile->execute([$id, $u[5], 'Образование и цифровые технологии', 5, $u[4]]);
    }
    $count = (int) $pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn();
    if ($count === 0) {
        $catalog = [
            ['Основы PHP', 'Веб-разработка', 'Начальный', 'Научись создавать динамические сайты, обрабатывать формы и работать с серверной логикой.', 'Александр Морозов', 18, 24, 'photo-1516321318423-f06f85e504b3', '#6D9EFF'],
            ['UI/UX — основы интерфейсов', 'Дизайн', 'Начальный', 'Исследуй потребности пользователей и проектируй понятные цифровые продукты.', 'Мария Волкова', 12, 16, 'photo-1558655146-d09347e92766', '#A58BFF'],
            ['MySQL: от основ к практике', 'Базы данных', 'Начальный', 'Проектируй реляционные базы, пиши SQL-запросы и связывай таблицы.', 'Александр Морозов', 16, 20, 'photo-1544383835-bda2bc66a55d', '#55BFA5'],
            ['JavaScript для начинающих', 'Веб-разработка', 'Начальный', 'Добавь интерактивность сайтам: DOM, события и асинхронные запросы.', 'Александр Морозов', 20, 26, 'photo-1555066931-4365d14bab8c', '#F0B35D'],
            ['Графический дизайн', 'Дизайн', 'Средний', 'Освой цвет, композицию, типографику и визуальные системы.', 'Мария Волкова', 14, 18, 'photo-1561070791-2526d30994b5', '#E98BAF'],
            ['Основы Python', 'Программирование', 'Начальный', 'Сделай первые шаги в программировании на Python.', 'Александр Морозов', 22, 28, 'photo-1526379879527-8559ecfcaec0', '#6D9EFF'],
            ['Figma: от макета до прототипа', 'Дизайн', 'Начальный', 'Создавай дизайн-макеты, компоненты и интерактивные прототипы.', 'Мария Волкова', 10, 14, 'photo-1586717791821-3f44a563fa4c', '#A58BFF'],
            ['HTML и CSS: адаптивная вёрстка', 'Веб-разработка', 'Начальный', 'Создавай современные адаптивные интерфейсы с нуля.', 'Александр Морозов', 16, 22, 'photo-1498050108023-c5249f4df085', '#55BFA5'],
            ['React: первые приложения', 'Веб-разработка', 'Средний', 'Изучи компоненты, состояние и маршрутизацию на React.', 'Александр Морозов', 24, 32, 'photo-1633356122544-f134324a6cee', '#6D9EFF'],
            ['Аналитика данных с Excel', 'Аналитика', 'Начальный', 'Обрабатывай данные, строй сводные таблицы и визуализации.', 'Мария Волкова', 12, 15, 'photo-1551288049-bebda4e38f71', '#55BFA5'],
            ['Python для анализа данных', 'Аналитика', 'Средний', 'Работай с таблицами, массивами и визуализацией данных.', 'Александр Морозов', 20, 27, 'photo-1515879218367-8466d910aaa4', '#6D9EFF'],
            ['Основы интернет-маркетинга', 'Маркетинг', 'Начальный', 'Разберись в аудитории, каналах продвижения и метриках.', 'Мария Волкова', 11, 14, 'photo-1460925895917-afdab827c52f', '#F0B35D'],
            ['SMM и контент-стратегия', 'Маркетинг', 'Средний', 'Планируй контент, развивай сообщества и оценивай результат.', 'Мария Волкова', 13, 17, 'photo-1460925895917-afdab827c52f', '#E98BAF'],
            ['Основы продуктового менеджмента', 'Бизнес', 'Начальный', 'Пойми жизненный цикл продукта и научись работать с гипотезами.', 'Мария Волкова', 15, 19, 'photo-1454165804606-c3d57bc86b40', '#A58BFF'],
            ['Английский для IT', 'Языки', 'Начальный', 'Освой лексику и коммуникацию для работы в IT-команде.', 'Мария Волкова', 18, 21, 'photo-1456513080510-7bf3a84b82f8', '#55BFA5'],
            ['Основы кибербезопасности', 'Программирование', 'Средний', 'Изучи базовые принципы защиты данных и безопасной разработки.', 'Александр Морозов', 14, 18, 'photo-1550751827-4bd374c3f58b', '#6D9EFF'],
            ['Python: автоматизация задач', 'Программирование', 'Средний', 'Автоматизируй рутинные процессы и работу с файлами.', 'Александр Морозов', 17, 23, 'photo-1518770660439-4636190af475', '#F0B35D'],
            ['Типографика и визуальная иерархия', 'Дизайн', 'Средний', 'Работай со шрифтами, ритмом и читаемостью интерфейсов.', 'Мария Волкова', 9, 12, 'photo-1501504905252-473c47e087f8', '#A58BFF'],
        ];
        $teacherMap = ['Александр Морозов' => $allUsers['teacher2@avelia.local'], 'Мария Волкова' => $allUsers['teacher@avelia.local']];
        $ins = $pdo->prepare('INSERT INTO courses(title,slug,category,level,description,teacher_id,lessons_count,hours,rating,image_url,accent) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($catalog as $i => $c) {
            $photo = $c[8];
            $slug = 'course-' . ($i + 1);
            $ins->execute([$c[0], $slug, $c[1], $c[2], $c[3], $teacherMap[$c[4]], $c[5], $c[6], number_format(4.6 + ($i % 4) * 0.1, 1), 'https://images.unsplash.com/' . $photo . '?auto=format&fit=crop&w=1000&q=82', $c[9]]);
        }
    }
    // Демонстрационные записи: индивидуальные наборы курсов и разные показатели у каждого ученика.
    $courseRows = $pdo->query('SELECT id,slug FROM courses ORDER BY id')->fetchAll();
    $courseIds = [];
    foreach ($courseRows as $row) {
        $courseIds[$row['slug']] = (int) $row['id'];
    }
    $demo = ['anastasia@avelia.local' => [1, 2, 3, 7, 8, 10], 'maria@avelia.local' => [2, 5, 7, 12], 'alexey@avelia.local' => [1, 3, 4, 6, 9, 11, 16]];
    $enroll = $pdo->prepare('INSERT IGNORE INTO enrollments(user_id,course_id) VALUES(?,?)');
    foreach ($demo as $email => $ids)
        foreach ($ids as $id)
            if (isset($courseIds['course-' . $id]))
                $enroll->execute([$allUsers[$email], $courseIds['course-' . $id]]);
    $pdo->exec("INSERT INTO modules(course_id,title,sort_order) SELECT c.id, x.title, x.n FROM courses c JOIN (SELECT 1 n,'Знакомство с темой' title UNION ALL SELECT 2,'Основные инструменты' UNION ALL SELECT 3,'Практика и проект') x WHERE NOT EXISTS(SELECT 1 FROM modules m WHERE m.course_id=c.id)");
    $lessonSeed = $pdo->prepare('INSERT INTO lessons(module_id,title,duration_minutes,sort_order) VALUES(?,?,?,?)');
    $courseModules = $pdo->query('SELECT c.id,c.lessons_count FROM courses c ORDER BY c.id')->fetchAll();
    foreach ($courseModules as $courseRow) {
        $check = $pdo->prepare('SELECT COUNT(*) FROM lessons l JOIN modules m ON m.id=l.module_id WHERE m.course_id=?');
        $check->execute([$courseRow['id']]);
        if ((int) $check->fetchColumn() === 0) {
            $moduleQuery = $pdo->prepare('SELECT id,title FROM modules WHERE course_id=? ORDER BY sort_order');
            $moduleQuery->execute([$courseRow['id']]);
            $courseModuleRows = $moduleQuery->fetchAll();
            $total = max(1, (int) $courseRow['lessons_count']);
            $perModule = (int) ceil($total / max(1, count($courseModuleRows)));
            for ($lessonNo = 1; $lessonNo <= $total; $lessonNo++) {
                $moduleIndex = min(count($courseModuleRows) - 1, (int) floor(($lessonNo - 1) / $perModule));
                $lessonSeed->execute([$courseModuleRows[$moduleIndex]['id'], 'Урок ' . $lessonNo . ': ' . $courseModuleRows[$moduleIndex]['title'], 20 + (($lessonNo % 3) * 5), $lessonNo]);
            }
        }
    }
    $pdo->exec("INSERT INTO assignments(course_id,title,due_date,max_score) SELECT c.id, CONCAT('Практическая работа №',c.id), DATE_ADD(CURDATE(), INTERVAL (c.id%8)+1 DAY),100 FROM courses c WHERE NOT EXISTS(SELECT 1 FROM assignments a WHERE a.course_id=c.id)");
    // Заполняем прогресс демонстрационных пользователей случайным, но стабильным числом завершённых первых уроков.
    $lessonRows = $pdo->query('SELECT l.id,m.course_id FROM lessons l JOIN modules m ON m.id=l.module_id ORDER BY l.id')->fetchAll();
    $progress = $pdo->prepare('INSERT IGNORE INTO lesson_progress(user_id,lesson_id) VALUES(?,?)');
    foreach ($demo as $email => $ids) {
        $uid = $allUsers[$email];
        foreach ($lessonRows as $lesson) {
            if (in_array((int) $lesson['course_id'], $ids, true) && (($lesson['id'] + $uid) % 3 === 0))
                $progress->execute([$uid, $lesson['id']]);
        }
    }
    // Несколько демонстрационных проверенных работ, чтобы статистика среднего балла не была пустой.
    $submissionSeed = $pdo->prepare('INSERT IGNORE INTO submissions(assignment_id,user_id,answer) SELECT a.id,?,? FROM assignments a JOIN enrollments en ON en.course_id=a.course_id AND en.user_id=? ORDER BY a.id LIMIT 2');
    foreach ($demo as $email => $ids) {
        $uid = $allUsers[$email];
        $submissionSeed->execute([$uid, 'Демонстрационная работа: выполнено и отправлено на проверку.', $uid]);
    }
    $pdo->exec("INSERT IGNORE INTO grades(submission_id,teacher_id,score,feedback) SELECT s.id,(SELECT id FROM users WHERE email='teacher2@avelia.local' LIMIT 1),CASE MOD(s.id,3) WHEN 0 THEN 96 WHEN 1 THEN 92 ELSE 88 END,'Хорошая работа! Продолжай в том же темпе.' FROM submissions s");
    if ((int) $pdo->query("SELECT COUNT(*) FROM activity_log WHERE action='Начало обучения'")->fetchColumn() === 0) {
        $activitySeed = $pdo->prepare('INSERT INTO activity_log(user_id,action,details) VALUES(?,?,?)');
        foreach ($demo as $email => $ids) {
            $activitySeed->execute([$allUsers[$email], 'Начало обучения', 'Демонстрационный профиль']);
        }
    }

    // Структура колледжа Avelia: специальности, группы, учебные планы и связь преподавателей.
    $pdo->exec("CREATE TABLE IF NOT EXISTS specialties (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(12) NOT NULL UNIQUE, title VARCHAR(190) NOT NULL, description TEXT NULL, cover_url VARCHAR(500) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS student_groups (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, specialty_id INT UNSIGNED NOT NULL, code VARCHAR(32) NOT NULL UNIQUE, title VARCHAR(120) NOT NULL, year_label VARCHAR(30) DEFAULT '2026/2027', CONSTRAINT fk_group_specialty FOREIGN KEY(specialty_id) REFERENCES specialties(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Дополнительные модули Avelia v10: журнал, посещаемость, события, библиотека и сертификаты.
    $pdo->exec("CREATE TABLE IF NOT EXISTS attendance_records (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, student_id BIGINT UNSIGNED NOT NULL, group_id INT UNSIGNED NOT NULL, lesson_date DATE NOT NULL, status ENUM('present','late','absent') NOT NULL DEFAULT 'present', comment VARCHAR(500) NULL, teacher_id BIGINT UNSIGNED NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_attendance(student_id,lesson_date), INDEX idx_att_group_date(group_id,lesson_date), CONSTRAINT fk_att_student FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_att_group FOREIGN KEY(group_id) REFERENCES student_groups(id) ON DELETE CASCADE, CONSTRAINT fk_att_teacher FOREIGN KEY(teacher_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS college_events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, event_date DATETIME NOT NULL, location VARCHAR(190) NULL, description TEXT NULL, created_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_event_admin FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS library_resources (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, category VARCHAR(90) NOT NULL DEFAULT 'Материалы', resource_url VARCHAR(500) NOT NULL, description TEXT NULL, created_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_resource_admin FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS certificates (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, student_id BIGINT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, issued_at DATE NOT NULL, code VARCHAR(40) NOT NULL UNIQUE, note VARCHAR(500) NULL, created_by BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cert_student(student_id), CONSTRAINT fk_cert_student FOREIGN KEY(student_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_cert_admin FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS timetable_entries (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      group_id INT UNSIGNED NOT NULL,
      weekday TINYINT UNSIGNED NOT NULL,
      lesson_no TINYINT UNSIGNED NOT NULL,
      subject VARCHAR(190) NOT NULL,
      room VARCHAR(40) NOT NULL,
      teacher_name VARCHAR(120) NOT NULL,
      UNIQUE KEY uq_group_timetable(group_id,weekday,lesson_no),
      CONSTRAINT fk_timetable_group FOREIGN KEY(group_id) REFERENCES student_groups(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS course_specialties (specialty_id INT UNSIGNED NOT NULL, course_id BIGINT UNSIGNED NOT NULL, sort_order TINYINT UNSIGNED DEFAULT 0, PRIMARY KEY(specialty_id,course_id), CONSTRAINT fk_cs_specialty FOREIGN KEY(specialty_id) REFERENCES specialties(id) ON DELETE CASCADE, CONSTRAINT fk_cs_course FOREIGN KEY(course_id) REFERENCES courses(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS teacher_specialties (teacher_id BIGINT UNSIGNED NOT NULL, specialty_id INT UNSIGNED NOT NULL, PRIMARY KEY(teacher_id,specialty_id), CONSTRAINT fk_ts_teacher FOREIGN KEY(teacher_id) REFERENCES users(id) ON DELETE CASCADE, CONSTRAINT fk_ts_specialty FOREIGN KEY(specialty_id) REFERENCES specialties(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $spCols = $pdo->query('SHOW COLUMNS FROM student_profiles')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('group_id', $spCols, true))
        $pdo->exec('ALTER TABLE student_profiles ADD group_id INT UNSIGNED NULL');
    if (!in_array('approval_status', $spCols, true))
        $pdo->exec("ALTER TABLE student_profiles ADD approval_status ENUM('pending','assigned') NOT NULL DEFAULT 'pending'");
    $pdo->exec("INSERT IGNORE INTO specialties(code,title,description,cover_url) VALUES
      ('ИСП','Информационные системы и программирование','Разработка программного обеспечения, веб-технологии и базы данных','https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=900&q=85'),
      ('ТУР','Туризм и гостеприимство','Туристические маршруты, гостиничный сервис и организация путешествий','https://images.unsplash.com/photo-1488646953014-85cb44e25828?auto=format&fit=crop&w=900&q=85'),
      ('ССА','Сетевое и системное администрирование','Компьютерные сети, серверы и инфраструктура','https://images.unsplash.com/photo-1558494949-ef010cbdcc31?auto=format&fit=crop&w=900&q=85'),
      ('ГРД','Графический дизайн','Визуальные коммуникации, композиция и цифровой дизайн','https://images.unsplash.com/photo-1561070791-2526d30994b5?auto=format&fit=crop&w=900&q=85'),
      ('ПК','Прикладная информатика','Информационные системы и автоматизация процессов','https://images.unsplash.com/photo-1555066931-4365d14bab8c?auto=format&fit=crop&w=900&q=85'),
      ('ТГ','Технология гостеприимства','Сервис, управление гостиницами и ресторанное дело','https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=900&q=85'),
      ('ДН','Документационное обеспечение и архивоведение','Документооборот, делопроизводство и цифровые архивы','https://images.unsplash.com/photo-1455390582262-044cdead277a?auto=format&fit=crop&w=900&q=85'),
      ('ВБР','Веб-разработка','Создание сайтов, интерфейсов и веб-приложений','https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=900&q=85')");
    $specialtyRows = $pdo->query('SELECT code,id FROM specialties')->fetchAll(PDO::FETCH_KEY_PAIR);
    $groupSeed = $pdo->prepare('INSERT IGNORE INTO student_groups(specialty_id,code,title) VALUES(?,?,?)');
    $groupCodes = ['ИСП' => 'ИСП-4109', 'ТУР' => 'ТУР-4101', 'ССА' => 'ССА-4102', 'ГРД' => 'ГРД-4103', 'ПК' => 'ПК-4104', 'ТГ' => 'ТГ-4105', 'ДН' => 'ДН-4106', 'ВБР' => 'ВБР-4107'];
    foreach ($groupCodes as $code => $groupCode)
        $groupSeed->execute([$specialtyRows[$code], $groupCode, $groupCode]);
    $teacherNames = [['ИСП', 'Мария Волкова', 'teacher@avelia.local', 'Преподаватель информационных систем и программирования.'], ['ТУР', 'Александр Морозов', 'teacher2@avelia.local', 'Преподаватель туризма и организации путешествий.'], ['ССА', 'Дмитрий Орлов', 'ssa.teacher@avelia.local', 'Преподаватель сетевого и системного администрирования.'], ['ГРД', 'Анна Белова', 'grd.teacher@avelia.local', 'Преподаватель графического дизайна.'], ['ПК', 'Сергей Волков', 'pk.teacher@avelia.local', 'Преподаватель прикладной информатики.'], ['ТГ', 'Мария Кузнецова', 'tg.teacher@avelia.local', 'Преподаватель технологии гостеприимства.'], ['ДН', 'Ольга Миронова', 'dn.teacher@avelia.local', 'Преподаватель документационного обеспечения.'], ['ВБР', 'Артём Соколов', 'vbr.teacher@avelia.local', 'Преподаватель веб-разработки.']];
    $teacherInsert = $pdo->prepare('INSERT IGNORE INTO users(role_id,name,email,password_hash) VALUES(?,?,?,?)');
    $teacherProfileInsert = $pdo->prepare('INSERT IGNORE INTO teacher_profiles(user_id,bio,specialization,experience_years,avatar_color) VALUES(?,?,?,?,?)');
    $teacherSpecialtyInsert = $pdo->prepare('INSERT IGNORE INTO teacher_specialties(teacher_id,specialty_id) VALUES(?,?)');
    $teacherRole = (int) $pdo->query("SELECT id FROM roles WHERE name='teacher'")->fetchColumn();
    $teacherMap = [];
    foreach ($teacherNames as $t) {
        $teacherInsert->execute([$teacherRole, $t[1], $t[2], password_hash('Demo123!', PASSWORD_DEFAULT)]);
        $q = $pdo->prepare('SELECT id FROM users WHERE email=?');
        $q->execute([$t[2]]);
        $tid = (int) $q->fetchColumn();
        $teacherMap[$t[0]] = $tid;
        $teacherProfileInsert->execute([$tid, $t[3], $t[0], 4, '#DCE8FF']);
        $pdo->prepare('DELETE FROM teacher_specialties WHERE teacher_id=?')->execute([$tid]);
        $teacherSpecialtyInsert->execute([$tid, $specialtyRows[$t[0]]]);
    }
    $courseSeed = [
        'ИСП' => [['PHP: серверная разработка', 'Веб-разработка', 'Создание динамических сайтов и серверная логика.', 'photo-1516321318423-f06f85e504b3'], ['MySQL и проектирование БД', 'Базы данных', 'Связи таблиц, SQL-запросы и нормализация данных.', 'photo-1544383835-bda2bc66a55d'], ['JavaScript и интерактивный веб', 'Веб-разработка', 'DOM, события и интерактивные интерфейсы.', 'photo-1555066931-4365d14bab8c'], ['Алгоритмы и основы программирования', 'Программирование', 'Алгоритмическое мышление и решение практических задач.', 'photo-1515879218367-8466d910aaa4']],
        'ТУР' => [['Организация туристической деятельности', 'Туризм', 'Планирование и сопровождение туристических продуктов.', 'photo-1488646953014-85cb44e25828'], ['География туризма', 'Туризм', 'Популярные направления, регионы и туристические ресурсы.', 'photo-1469474968028-56623f02e42e'], ['Технология продаж турпродукта', 'Сервис', 'Работа с запросом клиента и оформление путешествия.', 'photo-1436491865332-7a61a109cc05'], ['Экскурсоведение', 'Туризм', 'Разработка маршрутов и проведение экскурсий.', 'photo-1500530855697-b586d89ba3ee']],
        'ССА' => [['Компьютерные сети', 'Системное администрирование', 'Основы сетевой инфраструктуры и протоколов.', 'photo-1558494949-ef010cbdcc31'], ['Администрирование Windows и Linux', 'Системное администрирование', 'Управление ОС, пользователями и службами.', 'photo-1518770660439-4636190af475'], ['Серверные технологии', 'Системное администрирование', 'Настройка серверов, служб и виртуализации.', 'photo-1550751827-4bd374c3f58b'], ['Кибербезопасность', 'Информационная безопасность', 'Защита устройств, сетей и учетных записей.', 'photo-1550751827-4bd374c3f58b']],
        'ГРД' => [['Основы графического дизайна', 'Дизайн', 'Композиция, цвет и визуальная иерархия.', 'photo-1561070791-2526d30994b5'], ['Типографика и айдентика', 'Дизайн', 'Работа со шрифтами и фирменным стилем.', 'photo-1501504905252-473c47e087f8'], ['Дизайн интерфейсов', 'UX/UI', 'Проектирование удобных цифровых интерфейсов.', 'photo-1558655146-d09347e92766'], ['Растровая и векторная графика', 'Дизайн', 'Создание и обработка графических материалов.', 'photo-1545235617-9465d2a55698']],
        'ПК' => [['Информационные системы', 'Информационные технологии', 'Жизненный цикл и архитектура информационных систем.', 'photo-1451187580459-43490279c0fa'], ['Анализ и моделирование бизнес-процессов', 'Аналитика', 'Описание процессов и поиск решений для автоматизации.', 'photo-1553877522-43269d4ea984'], ['Основы Python', 'Программирование', 'Основы языка Python и прикладные задачи.', 'photo-1526379095098-d400fd0bf935'], ['Проектирование баз данных', 'Базы данных', 'Модели данных и проектирование структур БД.', 'photo-1544383835-bda2bc66a55d']],
        'ТГ' => [['Организация гостиничного сервиса', 'Гостеприимство', 'Стандарты обслуживания и работа гостиницы.', 'photo-1566073771259-6a8506099945'], ['Ресторанный сервис', 'Гостеприимство', 'Организация обслуживания гостей и основы сервиса.', 'photo-1414235077428-338989a2e8c0'], ['Управление качеством услуг', 'Менеджмент', 'Контроль качества и клиентский опыт.', 'photo-1556761175-b413da4baf72'], ['Этика делового общения', 'Коммуникации', 'Профессиональная коммуникация и решение конфликтов.', 'photo-1521737711867-e3b97375f902']],
        'ДН' => [['Делопроизводство и документооборот', 'Документоведение', 'Создание, регистрация и движение документов.', 'photo-1455390582262-044cdead277a'], ['Архивоведение', 'Документоведение', 'Организация хранения и учета архивных документов.', 'photo-1507842217343-583bb7270b66'], ['Электронный документооборот', 'Цифровые технологии', 'Цифровые документы и системы согласования.', 'photo-1454165804606-c3d57bc86b40'], ['Правовые основы работы с документами', 'Право', 'Нормативные требования к документам и архивам.', 'photo-1450101499163-c8848c66ca85']],
        'ВБР' => [['HTML и CSS: адаптивная верстка', 'Веб-разработка', 'Создание адаптивных страниц и компонентов интерфейса.', 'photo-1498050108023-c5249f4df085'], ['JavaScript: интерактивность', 'Веб-разработка', 'Динамика интерфейсов и работа с браузером.', 'photo-1555066931-4365d14bab8c'], ['PHP и серверные приложения', 'Веб-разработка', 'Формы, авторизация и серверная архитектура.', 'photo-1516321318423-f06f85e504b3'], ['Основы UX/UI для веба', 'UX/UI', 'Пользовательские сценарии и прототипирование.', 'photo-1558655146-d09347e92766']]
    ];
    $courseSpecialtyInsert = $pdo->prepare('INSERT IGNORE INTO course_specialties(specialty_id,course_id,sort_order) VALUES(?,?,?)');
    foreach ($courseSeed as $code => $items) {
        $order = 1;
        foreach ($items as $item) {
            $slug = 'college-' . strtolower($code) . '-' . $order;
            $title = $item[0];
            $find = $pdo->prepare('SELECT id FROM courses WHERE slug=?');
            $find->execute([$slug]);
            $cid = $find->fetchColumn();
            if (!$cid) {
                $image = 'https://images.unsplash.com/' . $item[3] . '?auto=format&fit=crop&w=1000&q=85';
                $ins = $pdo->prepare('INSERT INTO courses(title,slug,category,level,description,teacher_id,lessons_count,hours,rating,image_url,accent,is_published) VALUES(?,?,?,?,?,?,12,18,4.8,?,?,1)');
                $ins->execute([$title, $slug, $item[1], 'Начальный', $item[2], $teacherMap[$code], $image, '#6D9EFF']);
                $cid = (int) $pdo->lastInsertId();
            } else {
                $cid = (int) $cid;
            }
            $courseSpecialtyInsert->execute([$specialtyRows[$code], $cid, $order]);
            $order++;
        }
    }
    // У каждого нового профильного курса сразу есть учебная программа, уроки и практическое задание.
    $specialtyCourses = $pdo->query('SELECT c.id,c.title FROM courses c JOIN course_specialties cs ON cs.course_id=c.id')->fetchAll();
    foreach ($specialtyCourses as $sc) {
        $mid = $pdo->prepare('SELECT id FROM modules WHERE course_id=? ORDER BY sort_order');
        $mid->execute([$sc['id']]);
        $moduleIds = $mid->fetchAll(PDO::FETCH_COLUMN);
        if (!$moduleIds) {
            $moduleNames = ['Введение и базовые понятия', 'Основные инструменты и методы', 'Практика и итоговый проект'];
            $addModule = $pdo->prepare('INSERT INTO modules(course_id,title,sort_order) VALUES(?,?,?)');
            foreach ($moduleNames as $i => $mn)
                $addModule->execute([$sc['id'], $mn, $i + 1]);
            $mid->execute([$sc['id']]);
            $moduleIds = $mid->fetchAll(PDO::FETCH_COLUMN);
        }
        $lessonCount = $pdo->prepare('SELECT COUNT(*) FROM lessons l JOIN modules m ON m.id=l.module_id WHERE m.course_id=?');
        $lessonCount->execute([$sc['id']]);
        if ((int) $lessonCount->fetchColumn() === 0) {
            $addLesson = $pdo->prepare('INSERT INTO lessons(module_id,title,duration_minutes,sort_order) VALUES(?,?,?,?)');
            $n = 1;
            foreach ($moduleIds as $mi) {
                for ($j = 1; $j <= 4; $j++) {
                    $addLesson->execute([$mi, 'Урок ' . $n . ': ' . $sc['title'], 20 + (($n % 3) * 5), $j]);
                    $n++;
                }
            }
        }
        $addAssignment = $pdo->prepare('INSERT INTO assignments(course_id,title,due_date,max_score) SELECT ?,?,DATE_ADD(CURDATE(),INTERVAL 7 DAY),100 WHERE NOT EXISTS(SELECT 1 FROM assignments WHERE course_id=?)');
        $addAssignment->execute([$sc['id'], 'Практическая работа: ' . $sc['title'], $sc['id']]);
    }
    // Привязка существующих демонстрационных учеников к учебным группам; новые регистрации остаются без группы до решения администратора.
    $demoAssignments = ['anastasia@avelia.local' => 'ИСП', 'maria@avelia.local' => 'ГРД', 'alexey@avelia.local' => 'ССА'];
    foreach ($demoAssignments as $email => $code) {
        $q = $pdo->prepare('SELECT id FROM users WHERE email=?');
        $q->execute([$email]);
        $uid = $q->fetchColumn();
        if ($uid) {
            $q = $pdo->prepare('SELECT id FROM student_groups WHERE code=?');
            $q->execute([$groupCodes[$code]]);
            $gid = (int) $q->fetchColumn();
            $pdo->prepare("UPDATE student_profiles SET group_id=?,approval_status='assigned' WHERE user_id=? AND group_id IS NULL")->execute([$gid, $uid]);
        }
    }
    // Однократная очистка старых произвольных демо-записей: после миграции у демо-учеников остаются только предметы своей группы.
    $pdo->exec("CREATE TABLE IF NOT EXISTS avelia_migrations (migration_key VARCHAR(120) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $migrationDone = $pdo->query("SELECT migration_key FROM avelia_migrations WHERE migration_key='college_group_enrollments_v1'")->fetchColumn();
    if (!$migrationDone) {
        $pdo->exec("DELETE en FROM enrollments en JOIN users u ON u.id=en.user_id WHERE u.email IN ('anastasia@avelia.local','maria@avelia.local','alexey@avelia.local')");
        $pdo->exec("INSERT INTO avelia_migrations(migration_key) VALUES('college_group_enrollments_v1')");
    }
    // Автоматическая выдача четырёх профильных дисциплин каждому уже назначенному студенту.
    $assigned = $pdo->query("SELECT sp.user_id,sg.specialty_id FROM student_profiles sp JOIN student_groups sg ON sg.id=sp.group_id WHERE sp.approval_status='assigned'")->fetchAll();
    // У назначенного студента остаются только дисциплины учебного плана его группы.
    $pdo->exec("DELETE en FROM enrollments en JOIN student_profiles sp ON sp.user_id=en.user_id JOIN student_groups sg ON sg.id=sp.group_id LEFT JOIN course_specialties cs ON cs.course_id=en.course_id AND cs.specialty_id=sg.specialty_id WHERE sp.approval_status='assigned' AND cs.course_id IS NULL");
    $autoEnroll = $pdo->prepare('INSERT IGNORE INTO enrollments(user_id,course_id) SELECT ?,cs.course_id FROM course_specialties cs WHERE cs.specialty_id=?');
    foreach ($assigned as $a)
        $autoEnroll->execute([$a['user_id'], $a['specialty_id']]);

    foreach ($pdo->query('SELECT id,specialty_id,code FROM student_groups')->fetchAll() as $group) {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM timetable_entries WHERE group_id=?');
        $exists->execute([$group['id']]);
        if ((int) $exists->fetchColumn() > 0)
            continue;
        $coursesQ = $pdo->prepare('SELECT c.title FROM course_specialties cs JOIN courses c ON c.id=cs.course_id WHERE cs.specialty_id=? ORDER BY cs.sort_order,c.id LIMIT 4');
        $coursesQ->execute([$group['specialty_id']]);
        $subjects = $coursesQ->fetchAll(PDO::FETCH_COLUMN);
        if (!$subjects)
            $subjects = ['Основы профессиональной деятельности', 'Информационные технологии', 'Практикум по специальности', 'Проектная работа'];
        $teacherQ = $pdo->prepare("SELECT u.name FROM teacher_specialties ts JOIN users u ON u.id=ts.teacher_id WHERE ts.specialty_id=? ORDER BY u.id LIMIT 1");
        $teacherQ->execute([$group['specialty_id']]);
        $teacher = $teacherQ->fetchColumn() ?: 'Преподаватель колледжа';
        $rooms = ['4-201', '4-217', '4-409', '4-216', '4-408', '4-218'];
        $insert = $pdo->prepare('INSERT IGNORE INTO timetable_entries(group_id,weekday,lesson_no,subject,room,teacher_name) VALUES(?,?,?,?,?,?)');
        for ($day = 1; $day <= 5; $day++) {
            $count = ($day === 3 ? 2 : 3);
            for ($lesson = 1; $lesson <= $count; $lesson++) {
                $subject = $subjects[($day + $lesson - 2) % count($subjects)];
                if ($lesson === 3 && $day % 2 === 0)
                    $subject = 'Практическое занятие: ' . $subject;
                $insert->execute([$group['id'], $day, $lesson, $subject, $rooms[($day + $lesson) % count($rooms)], $teacher]);
            }
        }
    }


    // Описание задания и расширенный комплект практических работ для каждого курса.
    $assignmentColumns = $pdo->query("SHOW COLUMNS FROM assignments")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('description', $assignmentColumns, true)) {
        $pdo->exec("ALTER TABLE assignments ADD description TEXT NULL AFTER title");
    }
    $assignmentTemplates = [
        ['Анализ предметной области', 'Изучи исходные данные, выдели ключевые требования и оформи краткий аналитический отчёт.'],
        ['Практическая работа', 'Выполни практическую часть по теме курса, приложи результат и поясни ход работы.'],
        ['Кейс из профессиональной практики', 'Реши ситуационную задачу, обоснуй выбранный подход и представь итоговое решение.'],
        ['Мини-проект', 'Подготовь небольшой проект по теме дисциплины и оформи его в соответствии с требованиями.'],
        ['Самостоятельное исследование', 'Сравни несколько подходов к решению задачи и сделай аргументированный вывод.'],
        ['Контрольная работа', 'Ответь на вопросы по изученным темам и выполни практическую часть.'],
        ['Презентация результата', 'Подготовь презентацию своей работы, покажи этапы выполнения и основные выводы.'],
        ['Итоговое задание', 'Объедини полученные знания в комплексной работе и представь законченный результат.']
    ];
    $courseRows = $pdo->query("SELECT id,title FROM courses ORDER BY id")->fetchAll();
    $countAssignments = $pdo->prepare("SELECT COUNT(*) FROM assignments WHERE course_id=?");
    $addAssignment = $pdo->prepare("INSERT INTO assignments(course_id,title,description,due_date,max_score) VALUES(?,?,?,?,100)");
    foreach ($courseRows as $courseRow) {
        $countAssignments->execute([$courseRow['id']]);
        $existingCount = (int)$countAssignments->fetchColumn();
        for ($taskIndex = $existingCount; $taskIndex < count($assignmentTemplates); $taskIndex++) {
            [$taskTitle, $taskDescription] = $assignmentTemplates[$taskIndex];
            $addAssignment->execute([
                $courseRow['id'],
                $taskTitle . ': ' . $courseRow['title'],
                $taskDescription,
                date('Y-m-d', strtotime('+' . (7 + $taskIndex * 5) . ' days'))
            ]);
        }
    }

}
