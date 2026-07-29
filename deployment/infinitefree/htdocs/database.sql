-- InfiniteFree/phpMyAdmin import: select your assigned database before importing.
SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('super_admin','admin','teacher','manager','team_lead','mentor') NOT NULL DEFAULT 'mentor',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS classes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_name VARCHAR(80) NOT NULL COMMENT 'Department name',
  section VARCHAR(80) NOT NULL COMMENT 'Team name',
  teacher_id INT UNSIGNED NULL COMMENT 'Assigned mentor',
  subjects TEXT NULL COMMENT 'Work areas',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_department_team(class_name,section),
  CONSTRAINT fk_department_mentor FOREIGN KEY(teacher_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id VARCHAR(50) NOT NULL UNIQUE COMMENT 'Intern ID',
  roll_no VARCHAR(30) NOT NULL COMMENT 'Employee number',
  name VARCHAR(120) NOT NULL,
  photo VARCHAR(255) NULL,
  gender ENUM('male','female','other') NULL,
  class_id INT UNSIGNED NULL COMMENT 'Department ID',
  batch VARCHAR(80) NULL COMMENT 'Internship cohort or shift',
  mobile VARCHAR(20) NULL,
  parent_name VARCHAR(120) NULL COMMENT 'Mentor name',
  parent_mobile VARCHAR(20) NULL COMMENT 'Emergency contact',
  email VARCHAR(190) NULL,
  address TEXT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_intern_name(name), INDEX idx_intern_department(class_id),
  CONSTRAINT fk_intern_department FOREIGN KEY(class_id) REFERENCES classes(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL COMMENT 'Intern database ID',
  class_id INT UNSIGNED NOT NULL COMMENT 'Department ID',
  teacher_id INT UNSIGNED NOT NULL COMMENT 'Recorded by user ID',
  date DATE NOT NULL,
  status ENUM('P','A','L','LV') NOT NULL,
  remarks VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_intern_attendance_date(student_id,date),
  INDEX idx_attendance_department_date(class_id,date),
  CONSTRAINT fk_attendance_intern FOREIGN KEY(student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_department FOREIGN KEY(class_id) REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_user FOREIGN KEY(teacher_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  succeeded TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_limit(email,ip_address,attempted_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  event VARCHAR(80) NOT NULL,
  details VARCHAR(500) NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_user_date(user_id,created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_departments (
  user_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  PRIMARY KEY(user_id,class_id),
  CONSTRAINT fk_scope_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_scope_department FOREIGN KEY(class_id) REFERENCES classes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS intern_sequences (
  sequence_name VARCHAR(40) PRIMARY KEY,
  last_number INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  `key` VARCHAR(80) PRIMARY KEY,
  `value` VARCHAR(255) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO settings(`key`,`value`) VALUES
('company_name','Acme Corporation'),
('shift_start','10:00'),
('shift_end','14:00')
ON DUPLICATE KEY UPDATE `value`=VALUES(`value`);

INSERT INTO classes(class_name,section,teacher_id,subjects)
VALUES ('Front End','Development',NULL,'HTML, CSS, JavaScript, Responsive Design')
ON DUPLICATE KEY UPDATE teacher_id=VALUES(teacher_id),subjects=VALUES(subjects);

INSERT INTO classes(class_name,section,teacher_id,subjects)
VALUES ('Backend','Development',NULL,'PHP, MySQL, APIs, Application Security')
ON DUPLICATE KEY UPDATE teacher_id=VALUES(teacher_id),subjects=VALUES(subjects);

INSERT INTO classes(class_name,section,teacher_id,subjects)
VALUES ('UI/UX','Design',NULL,'User Research, Wireframes, Prototyping, Visual Design')
ON DUPLICATE KEY UPDATE teacher_id=VALUES(teacher_id),subjects=VALUES(subjects);

INSERT INTO students(student_id,roll_no,name,gender,class_id,batch,mobile,parent_name,parent_mobile,email,status)
SELECT 'INT-0001','001','Aarav Sharma','male',c.id,'Summer 2026 Internship','9876543210','Intern Mentor','9876500001','aarav@company.test','active' FROM classes c WHERE c.class_name='Front End' AND c.section='Development'
ON DUPLICATE KEY UPDATE name=VALUES(name),class_id=VALUES(class_id),status='active';
INSERT INTO students(student_id,roll_no,name,gender,class_id,batch,mobile,parent_name,parent_mobile,email,status)
SELECT 'INT-0002','002','Diya Patel','female',c.id,'Summer 2026 Internship','9876543211','Intern Mentor','9876500001','diya@company.test','active' FROM classes c WHERE c.class_name='Front End' AND c.section='Development'
ON DUPLICATE KEY UPDATE name=VALUES(name),class_id=VALUES(class_id),status='active';

INSERT INTO intern_sequences(sequence_name,last_number) VALUES('intern',2)
ON DUPLICATE KEY UPDATE last_number=GREATEST(last_number,VALUES(last_number));
