<?php
declare(strict_types=1);
// Real HTTP regression suite. No production database, configuration or uploads are copied.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
foreach (['pdo_sqlite', 'sqlite3', 'mbstring', 'session'] as $ext) {
    if (!extension_loaded($ext)) { fwrite(STDERR, "Missing extension: $ext\n"); exit(77); }
}
if (!function_exists('proc_open') || !ini_get('allow_url_fopen')) {
    fwrite(STDERR, "Requires proc_open and allow_url_fopen.\n"); exit(77);
}
function copyTree(string $from, string $to): void {
    if (is_link($from)) { throw new RuntimeException('Unexpected symbolic link in test sources'); }
    if (is_dir($from)) {
        if (!is_dir($to) && !mkdir($to, 0700, true)) { throw new RuntimeException('Cannot create test directory'); }
        foreach (new FilesystemIterator($from) as $file) { copyTree($file->getPathname(), $to . '/' . $file->getFilename()); }
    } elseif (!copy($from, $to)) { throw new RuntimeException('Cannot copy test source'); }
}
function removeTree(string $path): void {
    if (is_link($path) || !is_dir($path)) { if (file_exists($path) || is_link($path)) unlink($path); return; }
    foreach (new FilesystemIterator($path) as $file) removeTree($file->getPathname());
    rmdir($path);
}
function check(bool $result, string $label): void {
    if (!$result) throw new RuntimeException($label);
    $GLOBALS['passed']++;
    echo "[PASS] $label\n";
}
function scalar(PDO $db, string $sql, array $params = []): mixed {
    $stmt = $db->prepare($sql); $stmt->execute($params); return $stmt->fetchColumn();
}
function command(array $args, array $env, string $input = ''): array {
    $log = $GLOBALS['tmp'] . '/command.log';
    $p = proc_open([PHP_BINARY, ...$args], [0=>['pipe','r'],1=>['file',$log,'w'],2=>['file',$log,'a']], $pipes, $GLOBALS['tmp'], $env);
    if (!is_resource($p)) throw new RuntimeException('Cannot start CLI command');
    if ($input !== '') fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $code = proc_close($p);
    return [$code, (string) file_get_contents($log)];
}
final class Browser {
    private array $cookies = [];
    public function __construct(private string $base) {}
    public function request(string $path, ?array $post = null, bool $json = false): array {
        $headers = ['Connection: close', 'Accept: ' . ($json ? 'application/json' : 'text/html')];
        if ($this->cookies) {
            $pairs = []; foreach ($this->cookies as $key=>$value) $pairs[] = "$key=$value";
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        $options = ['method'=>$post === null ? 'GET' : 'POST', 'ignore_errors'=>true, 'follow_location'=>0, 'timeout'=>10];
        if ($post !== null) { $headers[] = 'Content-Type: application/x-www-form-urlencoded'; $options['content'] = http_build_query($post); }
        $options['header'] = implode("\r\n", $headers);
        $body = @file_get_contents($this->base . $path, false, stream_context_create(['http'=>$options]));
        if ($body === false || empty($http_response_header)) throw new RuntimeException("HTTP connection failed: $path");
        preg_match('/^HTTP\/\S+\s+(\d+)/', $http_response_header[0], $matches);
        $location = '';
        foreach ($http_response_header as $header) {
            if (stripos($header, 'Location:') === 0) $location = trim(substr($header, 9));
            if (preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i', $header, $m)) {
                if ($m[2] === '' || $m[2] === 'deleted') unset($this->cookies[$m[1]]); else $this->cookies[$m[1]] = $m[2];
            }
        }
        return ['status'=>(int)($matches[1]??0), 'body'=>$body, 'location'=>$location];
    }
    public function csrf(string $path): string {
        $r = $this->request($path);
        if ($r['status'] !== 200 || !preg_match('/name="_csrf"\s+value="([a-f0-9]{64})"/', $r['body'], $m)) throw new RuntimeException("CSRF form not available: $path ({$r['status']})");
        return $m[1];
    }
    public function login(string $email, string $password): void {
        $r = $this->request('/login', ['_csrf'=>$this->csrf('/login'), 'email'=>$email, 'password'=>$password]);
        check($r['status'] === 302 && $r['location'] === '/dashboard', "Login $email");
        $this->expect('/dashboard', 200);
    }
    public function expect(string $path, int $status, ?array $post = null, bool $json = false): array {
        $r = $this->request($path, $post, $json);
        check($r['status'] === $status, "$path expected $status, got {$r['status']}"); return $r;
    }
}
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/gym-http-' . bin2hex(random_bytes(10));
$passed = 0; $server = null; $db = null; $exit = 0;
try {
    if (!mkdir($tmp, 0700)) throw new RuntimeException('Cannot create isolated project');
    foreach (['app','bootstrap','config','resources','routes','scripts','database/migrations','database/migrate.php','database/seed_admin.php','database/seed_demo.php','public/index.php','public/assets'] as $path) {
        if (!is_dir(dirname($tmp . '/' . $path))) mkdir(dirname($tmp . '/' . $path), 0700, true);
        copyTree($root . '/' . $path, $tmp . '/' . $path);
    }
    foreach (['storage/logs','storage/cache','public/uploads','sessions'] as $path) mkdir($tmp . '/' . $path, 0700, true);
    // A known loopback-only port selected by the OS. Never bind on a public interface.
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$sock) throw new RuntimeException('Cannot allocate test port');
    $address = stream_socket_get_name($sock, false); fclose($sock);
    $base = 'http://' . $address;
    $env = array_merge(getenv(), ['APP_ENV'=>'local','APP_DEBUG'=>'false','APP_URL'=>$base,'APP_LOCALE'=>'en','APP_TIMEZONE'=>'Europe/Istanbul','DB_DATABASE'=>'database/demo.sqlite','SESSION_NAME'=>'gym_http_test','SESSION_LIFETIME'=>'120','SESSION_SECURE'=>'false','PHP_CLI_SERVER_WORKERS'=>'1']);
    unset($env['PHP_CLI_SERVER_WORKERS']);
    $r = command(['database/migrate.php'], $env);
    check($r[0] === 0 && str_contains($r[1], '[OK] 012_auth_security.sql'), 'Fresh migration through installer');
    $db = new PDO('sqlite:' . $tmp . '/database/demo.sqlite', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA foreign_keys=ON');
    $migrations = count(glob($tmp . '/database/migrations/*.sql'));
    check((int)scalar($db,'SELECT COUNT(*) FROM migrations') === $migrations, 'All migrations recorded');
    $r = command(['database/migrate.php'], $env);
    check($r[0] === 0 && substr_count($r[1], '[SKIP]') === $migrations, 'Migration is repeatable');
    $password = bin2hex(random_bytes(16));
    $r = command(['database/seed_admin.php','admin@example.invalid','--password-stdin'], $env, $password . "\n");
    check($r[0] === 0 && password_verify($password, (string)scalar($db,"SELECT password_hash FROM users WHERE role='admin'")), 'Admin installer hashes supplied stdin password');
    check(command(['database/seed_admin.php','admin@example.invalid','--password-stdin'], $env, $password . "\n")[0] !== 0, 'Duplicate admin seed rejected');
    check(command(['database/seed_demo.php','--demo'], array_merge($env,['DB_DATABASE'=>'database/database.sqlite']))[0] !== 0 && !file_exists($tmp.'/database/database.sqlite'), 'Demo cannot seed regular database');
    $r = command(['database/seed_demo.php','--demo'], $env);
    check($r[0] === 0 && (int)scalar($db,"SELECT COUNT(*) FROM users WHERE role='member'") >= 2, 'Synthetic demo installer');
    check(command(['database/seed_demo.php','--demo'], $env)[0] !== 0, 'Duplicate demo seed rejected');
    // Independent test fixtures, so tests do not depend on specific demo assignments or dates.
    $server = proc_open([PHP_BINARY,'-d','session.save_path='.$tmp.'/sessions','-S',$address,'-t','public','scripts/router.php'], [0=>['pipe','r'],1=>['file',$tmp.'/server.log','w'],2=>['file',$tmp.'/server.log','a']], $pipes, $tmp, $env);
    if (!is_resource($server)) throw new RuntimeException('Cannot start HTTP server');
    fclose($pipes[0]);
    $ready = false;
    for ($i=0; $i<50; $i++) {
        $s = @stream_socket_client('tcp://'.$address, $errno, $errstr, 0.1);
        if ($s) { fclose($s); $ready = true; break; }
        if (!proc_get_status($server)['running']) break;
        usleep(100000);
    }
    check($ready && proc_get_status($server)['running'], 'Isolated loopback HTTP server started');
    $guest = new Browser($base);
    $guest->expect('/api/health',200); $guest->expect('/login',200);
    $guest->expect('/.env',404); $guest->expect('/database/demo.sqlite',404);
    $guest->expect('/assets/css/app.css',200);
    check($guest->expect('/dashboard',302)['location']==='/login','Guest redirected to login');
    $guest->expect('/calendar/feed',401,null,true);
    $admin = new Browser($base); $admin->login('admin@example.invalid',$password);
    foreach (['/admin/users','/admin/assignments','/members','/lessons','/reports','/schedule','/calendar','/notes','/profile'] as $path) $admin->expect($path,200);
    $csrf = $admin->csrf('/admin/users/create');
    $ids=[];
    foreach (['trainer'=>'trainer','othertrainer'=>'trainer','member'=>'member','othermember'=>'member'] as $key=>$role) {
        $email=$key.'@example.invalid';
        $admin->expect('/admin/users',302,['_csrf'=>$csrf,'first_name'=>'Fixture-'.$key,'last_name'=>'Test','email'=>$email,'role'=>$role,'status'=>'active','password'=>$password,'password_confirmation'=>$password]);
        $ids[$key]=(int)scalar($db,'SELECT id FROM users WHERE email=? AND role=?',[$email,$role]);
        check($ids[$key]>0,"Admin creates $key via HTTP");
    }
    ['trainer'=>$t,'othertrainer'=>$t2,'member'=>$m,'othermember'=>$m2]=$ids;
    $admin->expect('/admin/assignments',302,['_csrf'=>$admin->csrf('/admin/assignments'),'trainer_id'=>$t,'member_id'=>$m,'status'=>'active']);
    check((int)scalar($db,"SELECT COUNT(*) FROM trainer_members WHERE trainer_id=? AND member_id=? AND status='active'",[$t,$m])===1,'Admin assignment persisted');
    $trainer=new Browser($base); $trainer->login('trainer@example.invalid',$password);
    $otherTrainer=new Browser($base); $otherTrainer->login('othertrainer@example.invalid',$password);
    $member=new Browser($base); $member->login('member@example.invalid',$password);
    $other=new Browser($base); $other->login('othermember@example.invalid',$password);
    foreach (['/members','/lessons','/schedule','/appointments/create','/reports','/calendar','/notes','/profile',"/members/$m","/members/$m/nutrition","/members/$m/measurements","/members/$m/packages","/members/$m/trainer-notes"] as $path) $trainer->expect($path,200);
    foreach (['/admin/users','/admin/assignments',"/members/$m2","/members/$m2/nutrition","/members/$m2/measurements","/members/$m2/packages"] as $path) $trainer->expect($path,403);
    foreach (['/nutrition','/nutrition/edit','/nutrition/history','/measurements','/measurements/create','/packages','/credit-history','/lesson-history','/lessons','/calendar','/notes','/profile','/reports'] as $path) $member->expect($path,200);
    foreach (['/admin/users','/members','/lessons/create','/schedule',"/members/$m/packages"] as $path) $member->expect($path,403);
    $mc=$member->csrf('/notes/create'); $tc=$trainer->csrf('/notes/create'); $oc=$other->csrf('/notes/create');
    $member->expect('/notes',419,['title'=>'blocked','content'=>'blocked'],true);
    $member->expect('/notes',302,['_csrf'=>$mc,'title'=>'HTTP fixture note','content'=>'<script>PRIVATE-FIXTURE</script>','user_id'=>$m2]);
    $note=(int)scalar($db,"SELECT id FROM notes WHERE title='HTTP fixture note' AND user_id=?",[$m]);
    check($note>0,'Note owner from session, not submitted user ID');
    $body=$member->expect("/notes/$note",200)['body'];
    check(str_contains($body,'PRIVATE-FIXTURE')&&!str_contains($body,'<script>PRIVATE-FIXTURE</script>'),'Personal note is HTML escaped');
    foreach ([$admin,$trainer,$other] as $client) $client->expect("/notes/$note",403);
    $other->expect("/notes/$note",403,['_csrf'=>$oc,'title'=>'tamper','content'=>'tamper']);
    check((string)scalar($db,'SELECT title FROM notes WHERE id=?',[$note])==='HTTP fixture note','Forbidden note update left data intact');
    $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Istanbul')))->format('Y-m-d');
    $future=(new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    $nutrition=['_csrf'=>$mc,'date'=>$today,'calorie_target'=>'2000','calorie_consumed'=>'1500','protein'=>'90.5','user_id'=>$m2];
    $member->expect('/nutrition',302,$nutrition);
    $nutrition['calorie_consumed']='1600'; $member->expect('/nutrition',302,$nutrition);
    check((int)scalar($db,'SELECT COUNT(*) FROM daily_nutrition WHERE user_id=? AND date=?',[$m,$today])===1 && (int)scalar($db,'SELECT calorie_consumed FROM daily_nutrition WHERE user_id=? AND date=?',[$m,$today])===1600,'Nutrition upsert and ownership');
    $nutrition['date']=$future; $member->expect('/nutrition',302,$nutrition);
    check((int)scalar($db,'SELECT COUNT(*) FROM daily_nutrition WHERE user_id=? AND date=?',[$m,$future])===0,'Future nutrition rejected');
    $trainer->expect('/nutrition',403,['_csrf'=>$tc,'date'=>$today]);
    $member->expect('/measurements',302,['_csrf'=>$mc,'measurement_date'=>$today,'weight'=>'80.5','user_id'=>$m2]);
    $measurement=(int)scalar($db,'SELECT id FROM body_measurements WHERE user_id=? AND measurement_date=?',[$m,$today]);
    check($measurement>0,'Measurement saved for session owner');
    $other->expect("/measurements/$measurement",403);
    $member->expect('/calendar/events',302,['_csrf'=>$mc,'title'=>'HTTP private event','event_type'=>'personal','start_at'=>$future.'T10:00','user_id'=>$m2]);
    $event=(int)scalar($db,"SELECT id FROM calendar_events WHERE title='HTTP private event' AND user_id=?",[$m]);
    check($event>0,'Calendar event saved for session owner');
    $other->expect("/calendar/events/$event",403);
    $feed='/calendar/feed?start='.$future.'&end='.$future;
    check(str_contains($member->expect($feed,200,null,true)['body'],'HTTP private event')&&!str_contains($other->expect($feed,200,null,true)['body'],'HTTP private event'),'Calendar feed isolates private events');
    $member->expect('/calendar/feed?start=bad&end=bad',422,null,true);
    $trainer->expect("/members/$m/packages",302,['_csrf'=>$tc,'package_size'=>'8']);
    check((int)scalar($db,'SELECT COUNT(*) FROM member_packages WHERE member_id=?',[$m])===1,'Assigned trainer creates package');
    $member->expect("/members/$m/credits/adjust",403,['_csrf'=>$mc,'delta'=>'1']);
    $trainer->expect("/members/$m2/packages",403,['_csrf'=>$tc,'package_size'=>'8']);
    $trainer->expect("/members/$m/trainer-notes",302,['_csrf'=>$tc,'note'=>'HTTP trainer note']);
    check((int)scalar($db,"SELECT COUNT(*) FROM trainer_member_notes WHERE trainer_id=? AND member_id=? AND note='HTTP trainer note'",[$t,$m])===1,'Trainer note persisted');
    $admin->expect("/members/$m/trainer-notes",403,['_csrf'=>$csrf,'note'=>'forbidden']);
    $lessonInput=['_csrf'=>$tc,'title'=>'HTTP private lesson','lesson_type'=>'private','trainer_id'=>$t2,'start_at'=>$today.'T09:00','end_at'=>$today.'T10:00','capacity'=>'1','member_id'=>$m,'status'=>'active'];
    $trainer->expect('/lessons',302,$lessonInput);
    $lesson=(int)scalar($db,"SELECT id FROM lessons WHERE title='HTTP private lesson' AND trainer_id=?",[$t]);
    check($lesson>0 && (int)scalar($db,'SELECT COUNT(*) FROM lesson_members WHERE lesson_id=? AND member_id=?',[$lesson,$m])===1,'Private lesson with participant and session trainer persisted');
    $member->expect("/lessons/$lesson",200); $other->expect("/lessons/$lesson",403); $otherTrainer->expect("/lessons/$lesson/edit",403);
    $member->expect("/lessons/$lesson/status",403,['_csrf'=>$mc,'status'=>'cancelled']);
    $trainer->expect("/lessons/$lesson/members/$m/status",302,['_csrf'=>$tc,'status'=>'attended']);
    check((int)scalar($db,'SELECT remaining_credits FROM member_packages WHERE member_id=?',[$m])===7,'Attendance deducts one credit through HTTP');
    $trainer->expect("/lessons/$lesson/status",302,['_csrf'=>$tc,'status'=>'cancelled']);
    check((int)scalar($db,'SELECT remaining_credits FROM member_packages WHERE member_id=?',[$m])===8 && scalar($db,'SELECT status FROM lessons WHERE id=?',[$lesson])==='cancelled','Cancellation refunds credit through HTTP');
    $member->expect('/profile',302,['_csrf'=>$mc,'first_name'=>'Updated Fixture','last_name'=>'Test','email'=>'member@example.invalid','role'=>'admin','status'=>'passive','user_id'=>$m2]);
    check(scalar($db,'SELECT first_name FROM users WHERE id=?',[$m])==='Updated Fixture' && scalar($db,'SELECT role FROM users WHERE id=?',[$m])==='member' && scalar($db,'SELECT status FROM users WHERE id=?',[$m])==='active','Profile mass assignment cannot change role or status');
    $member->expect('/locale',302,['_csrf'=>$mc,'locale'=>'tr','return_to'=>'/dashboard']);
    check(str_contains($member->expect('/dashboard',200)['body'],'lang="tr"'),'Authenticated Turkish page');
    $member->expect('/locale',302,['_csrf'=>$mc,'locale'=>'en','return_to'=>'/dashboard']);
    check(str_contains($member->expect('/dashboard',200)['body'],'lang="en"'),'Authenticated English page');
    $member->expect('/logout',302,['_csrf'=>$mc]);
    $member->expect('/dashboard',302);
    check(scalar($db,'PRAGMA integrity_check')==='ok' && $db->query('PRAGMA foreign_key_check')->fetch()===false,'Final database integrity');
    echo "$passed HTTP and installation regression checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR,"[FAIL] {$e->getMessage()} (after $passed checks)\n"); $exit=1;
    // Only synthetic diagnostics; no generated passwords or cookies are emitted.
    if (is_file($tmp.'/storage/logs/app.log')) fwrite(STDERR, substr((string)file_get_contents($tmp.'/storage/logs/app.log'),-5000)."\n");
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $db=null;
    if (is_dir($tmp)) removeTree($tmp);
}
exit($exit);
