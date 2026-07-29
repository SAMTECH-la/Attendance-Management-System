<?php
declare(strict_types=1);
require __DIR__.'/config.php';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($action === 'login' && $method === 'POST') {
        $body = input();
        $email = strtolower(trim((string)($body['email'] ?? ''))); $ip = substr($_SERVER['REMOTE_ADDR'] ?? '',0,45);
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen((string)($body['password']??'')) > 128) jsonResponse(['message'=>'Invalid email or password'],401);
        $limit=db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE email=? AND ip_address=? AND succeeded=0 AND attempted_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)");$limit->execute([$email,$ip]);
        if((int)$limit->fetchColumn()>=5){audit(null,'login_blocked',$email);jsonResponse(['message'=>'Too many login attempts. Try again in 15 minutes.'],429);}
        $stmt = db()->prepare('SELECT id,name,email,password,role,status FROM users WHERE email=? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        $valid=$user && $user['status']==='active' && password_verify((string)($body['password']??''),$user['password']);
        $attempt=db()->prepare('INSERT INTO login_attempts(email,ip_address,succeeded) VALUES(?,?,?)');$attempt->execute([$email,$ip,$valid?1:0]);
        if (!$valid) { audit($user['id']??null,'login_failed',$email); jsonResponse(['message' => 'Invalid email or password'], 401); }
        unset($user['password']); session_regenerate_id(true); $_SESSION['user'] = $user; $_SESSION['created_at']=time(); $_SESSION['last_activity']=time();
        audit((int)$user['id'],'login_success');
        jsonResponse(['user' => $user, 'csrf' => csrf()]);
    }
    if ($action === 'logout') { verifyCsrf(); $id=$_SESSION['user']['id']??null; audit($id,'logout'); destroySession(); jsonResponse(['message' => 'Signed out']); }
    $current = requireLogin();

    if ($action === 'session') jsonResponse(['user' => $current, 'csrf' => csrf()]);
    if ($action === 'dashboard') {
        $today = date('Y-m-d');
        if(isManager($current)){$total=(int)db()->query("SELECT COUNT(*) FROM students WHERE status='active'")->fetchColumn();$q=db()->prepare('SELECT status,COUNT(*) total FROM attendance WHERE date=? GROUP BY status');$q->execute([$today]);}
        else{$t=db()->prepare("SELECT COUNT(*) FROM students s WHERE s.status='active' AND EXISTS(SELECT 1 FROM user_departments ud WHERE ud.class_id=s.class_id AND ud.user_id=?)");$t->execute([$current['id']]);$total=(int)$t->fetchColumn();$q=db()->prepare('SELECT a.status,COUNT(*) total FROM attendance a WHERE a.date=? AND EXISTS(SELECT 1 FROM user_departments ud WHERE ud.class_id=a.class_id AND ud.user_id=?) GROUP BY a.status');$q->execute([$today,$current['id']]);}
        $counts = ['P'=>0,'A'=>0,'L'=>0,'LV'=>0]; foreach ($q as $x) $counts[$x['status']] = (int)$x['total'];
        $recentSql='SELECT a.id,a.date,a.status,s.name,s.roll_no,c.class_name,c.section FROM attendance a JOIN students s ON s.id=a.student_id JOIN classes c ON c.id=a.class_id';$recentParams=[];if(!isManager($current)){$recentSql.=' WHERE EXISTS(SELECT 1 FROM user_departments ud WHERE ud.class_id=a.class_id AND ud.user_id=?)';$recentParams[]=$current['id'];}$recentSql.=' ORDER BY a.created_at DESC LIMIT 8';$rq=db()->prepare($recentSql);$rq->execute($recentParams);$recent=$rq->fetchAll();
        $marked = array_sum($counts);
        $settings=db()->query("SELECT `key`,`value` FROM settings WHERE `key` IN ('company_name','shift_start','shift_end')")->fetchAll(PDO::FETCH_KEY_PAIR);
        $shiftLabel=date('g:i A',strtotime($settings['shift_start']??'10:00')).' - '.date('g:i A',strtotime($settings['shift_end']??'14:00'));
        jsonResponse(['date'=>$today,'totalStudents'=>$total,'present'=>$counts['P'],'absent'=>$counts['A'],'late'=>$counts['L'],'leave'=>$counts['LV'],'percentage'=>$marked ? round(100*$counts['P']/$marked) : 0,'recent'=>$recent,'settings'=>$settings,'shiftLabel'=>$shiftLabel]);
    }
    if ($action === 'classes') {
        if ($method === 'GET') { $sql='SELECT c.*,u.name teacher_name,(SELECT COUNT(*) FROM students s WHERE s.class_id=c.id) student_count FROM classes c LEFT JOIN users u ON u.id=c.teacher_id';$params=[];if(!isManager($current)){$sql.=' WHERE EXISTS(SELECT 1 FROM user_departments ud WHERE ud.class_id=c.id AND ud.user_id=?)';$params[]=$current['id'];}$sql.=' ORDER BY c.class_name,c.section';$q=db()->prepare($sql);$q->execute($params);jsonResponse(['data'=>$q->fetchAll()]); }
        requireAdmin(); verifyCsrf(); $b=input();$name=cleanString($b['class_name']??null,80,true);$section=cleanString($b['section']??null,80,true);$subjects=cleanString($b['subjects']??null,1000);$q=db()->prepare('INSERT INTO classes(class_name,section,teacher_id,subjects) VALUES(?,?,?,?)');$q->execute([$name,$section,!empty($b['teacher_id'])?(int)$b['teacher_id']:null,$subjects]);audit((int)$current['id'],'department_created',$name);jsonResponse(['id'=>db()->lastInsertId()],201);
    }
    if ($action === 'students') {
        if ($method === 'GET') {
            $search='%'.trim($_GET['search']??'').'%'; $class=$_GET['classId']??'';
            $sql="SELECT s.*,c.class_name,c.section FROM students s LEFT JOIN classes c ON c.id=s.class_id WHERE s.status='active' AND (s.name LIKE ? OR s.student_id LIKE ? OR s.roll_no LIKE ?)";$params=[$search,$search,$search];
            if($class!==''){$sql.=' AND s.class_id=?';$params[]=$class;}if(!isManager($current)){$sql.=' AND EXISTS(SELECT 1 FROM user_departments ud WHERE ud.class_id=s.class_id AND ud.user_id=?)';$params[]=$current['id'];}$sql.=' ORDER BY s.created_at DESC LIMIT 200';$q=db()->prepare($sql);$q->execute($params);jsonResponse(['data'=>$q->fetchAll()]);
        }
        verifyCsrf();$b=input();
        if($method==='POST'){if(!in_array($current['role'],['manager','team_lead','admin','super_admin'],true))jsonResponse(['message'=>'Only Managers and Team Leads can add interns'],403);$departmentId=filter_var($b['class_id']??null,FILTER_VALIDATE_INT);if(!$departmentId)jsonResponse(['message'=>'A valid department is required'],422);if(!canAccessDepartment($current,(int)$departmentId))jsonResponse(['message'=>'You cannot add an intern to another department'],403);$email=cleanString($b['email']??null,190);if($email&&!filter_var($email,FILTER_VALIDATE_EMAIL))jsonResponse(['message'=>'Invalid email address'],422);$gender=$b['gender']??null;if($gender&&!in_array($gender,['male','female','other'],true))jsonResponse(['message'=>'Invalid gender'],422);$pdo=db();$pdo->beginTransaction();$sequence=$pdo->prepare("INSERT INTO intern_sequences(sequence_name,last_number) VALUES('intern',LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_number=LAST_INSERT_ID(last_number+1)");$sequence->execute();$internNumber=(int)$pdo->lastInsertId();$internId='INT-'.str_pad((string)$internNumber,4,'0',STR_PAD_LEFT);$q=$pdo->prepare('INSERT INTO students(student_id,roll_no,name,gender,class_id,batch,mobile,parent_name,parent_mobile,email,address,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$internId,cleanString($b['roll_no']??null,30,true),cleanString($b['name']??null,120,true),$gender,$departmentId,cleanString($b['batch']??null,80),cleanString($b['mobile']??null,20),cleanString($b['parent_name']??null,120),cleanString($b['parent_mobile']??null,20),$email,cleanString($b['address']??null,1000),'active']);$id=(int)$pdo->lastInsertId();$pdo->commit();audit((int)$current['id'],'intern_created',$internId);jsonResponse(['id'=>$id,'student_id'=>$internId],201);}
        if($method==='DELETE'){$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);if(!$id)jsonResponse(['message'=>'Invalid intern ID'],422);if(!in_array($current['role'],['manager','team_lead','admin','super_admin'],true))jsonResponse(['message'=>'Only Managers and Team Leads can remove interns'],403);$find=db()->prepare('SELECT id,name,class_id,status FROM students WHERE id=?');$find->execute([$id]);$intern=$find->fetch();if(!$intern)jsonResponse(['message'=>'Intern not found'],404);if(!canAccessDepartment($current,(int)$intern['class_id']))jsonResponse(['message'=>'You cannot remove an intern from another department'],403);$q=db()->prepare("UPDATE students SET status='inactive' WHERE id=?");$q->execute([$id]);audit((int)$current['id'],'intern_removed',$id.' '.$intern['name']);jsonResponse(['message'=>'Intern removed while attendance history was preserved']);}
    }
    if ($action === 'attendance') {
        if ($method === 'GET') {
            $sql='SELECT a.*,s.student_id AS intern_code,s.name,s.roll_no,c.class_name,c.section FROM attendance a JOIN students s ON s.id=a.student_id JOIN classes c ON c.id=a.class_id WHERE 1=1';$p=[];
            foreach(['date'=>'date','classId'=>'class_id','status'=>'status'] as $key=>$col)if(!empty($_GET[$key])){$sql.=" AND a.$col=?";$p[]=$_GET[$key];}if(!isManager($current)){$sql.=' AND EXISTS(SELECT 1 FROM user_departments ud WHERE ud.class_id=a.class_id AND ud.user_id=?)';$p[]=$current['id'];}$sql.=' ORDER BY a.date DESC,s.roll_no LIMIT 500';$q=db()->prepare($sql);$q->execute($p);jsonResponse(['data'=>$q->fetchAll()]);
        }
        verifyCsrf();$b=input();$classId=filter_var($b['classId']??null,FILTER_VALIDATE_INT);$date=$b['date']??'';if(!$classId||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!is_array($b['records']??null)||!count($b['records']))jsonResponse(['message'=>'Department, valid date and records are required'],422);if(!canAccessDepartment($current,(int)$classId))jsonResponse(['message'=>'You are not assigned to this department'],403);
        $pdo=db();$pdo->beginTransaction();$q=$pdo->prepare('INSERT INTO attendance(student_id,class_id,teacher_id,date,status,remarks) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE teacher_id=VALUES(teacher_id),status=VALUES(status),remarks=VALUES(remarks)');
        foreach($b['records'] as $r){$studentId=filter_var($r['studentId']??null,FILTER_VALIDATE_INT);if(!$studentId||!in_array($r['status']??'', ['P','A','L','LV'],true))throw new RuntimeException('Invalid attendance record');$member=$pdo->prepare('SELECT 1 FROM students WHERE id=? AND class_id=? AND status=\'active\'');$member->execute([$studentId,$classId]);if(!$member->fetchColumn())throw new RuntimeException('Intern does not belong to selected department');$q->execute([$studentId,$classId,$current['id'],$date,$r['status'],cleanString($r['remarks']??null,255)]);}$pdo->commit();audit((int)$current['id'],'attendance_saved',$date.' department '.$classId);jsonResponse(['message'=>'Attendance saved']);
    }
    if ($action === 'reports') {
        $from=$_GET['from']??'2000-01-01';$to=$_GET['to']??date('Y-m-d');if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)||$from>$to)jsonResponse(['message'=>'Invalid report date range'],422);$sql="SELECT s.id,s.student_id,s.name,s.roll_no,c.class_name,c.section,COUNT(a.id) total,SUM(a.status='P') present,SUM(a.status='A') absent,SUM(a.status='L') late,SUM(a.status='LV') `leave`,ROUND(100*SUM(a.status='P')/NULLIF(COUNT(a.id),0),1) percentage FROM students s LEFT JOIN classes c ON c.id=s.class_id LEFT JOIN attendance a ON a.student_id=s.id AND a.date BETWEEN ? AND ?";$params=[$from,$to];if(!isManager($current)){$sql.=' WHERE EXISTS(SELECT 1 FROM user_departments ud WHERE ud.class_id=s.class_id AND ud.user_id=?)';$params[]=$current['id'];}$sql.=' GROUP BY s.id ORDER BY s.name';$q=db()->prepare($sql);$q->execute($params);jsonResponse(['data'=>$q->fetchAll()]);
    }
    if ($action === 'audit' && $method === 'POST') { verifyCsrf();$b=input();if(($b['type']??'')!=='csv_export')jsonResponse(['message'=>'Invalid audit event'],422);audit((int)$current['id'],'csv_export',cleanString($b['filename']??'',180)??'');jsonResponse(['message'=>'Recorded']); }
    if ($action === 'teachers') jsonResponse(['data'=>db()->query("SELECT id,name,email,role,status,created_at FROM users WHERE role IN ('manager','team_lead','mentor') ORDER BY FIELD(role,'manager','team_lead','mentor'),name")->fetchAll()]);
    jsonResponse(['message'=>'Endpoint not found'],404);
} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    jsonResponse(['message'=>$e->getCode()==='23000'?'That record already exists':'Database operation failed'], $e->getCode()==='23000'?409:500);
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack(); jsonResponse(['message'=>$e->getMessage()],500);
}
