<?php
/**
 * Looking up a member of staff linked to Staff Service, and retrying a refused database connection:  php tests/lookup_and_connection_test.php
 * Needs a MySQL server (credentials from .env or the environment). It makes and empties its own database, digitalid_lookup_test.
 */
$env = [];
foreach (is_file(dirname(__DIR__) . '/.env') ? file(dirname(__DIR__) . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $l) { $l = trim($l); if ($l === '' || $l[0] === '#' || !str_contains($l, '=')) continue; [$k, $v] = explode('=', $l, 2); $env[trim($k)] = trim($v, " \t\"'"); }
$g = fn(string $k, string $d = '') => (string) (getenv($k) !== false && getenv($k) !== '' ? getenv($k) : ($env[$k] ?? $d));
$host = $g('DB_HOST', '127.0.0.1') . (str_contains($g('DB_HOST'), ':') ? '' : ':' . $g('DB_PORT', '3306'));
[$h, $port] = explode(':', $host, 2); $h = $h === 'localhost' ? '127.0.0.1' : $h;
$root = new PDO("mysql:host=$h;port=$port", $g('DB_USER', 'root'), $g('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS digitalid_lookup_test'); $root->exec('CREATE DATABASE digitalid_lookup_test CHARACTER SET utf8mb4');

// a stand-in for the Staff Service client that finds nobody, so nothing leaves this machine
$stub = sys_get_temp_dir() . '/digitalid_lookup_' . bin2hex(random_bytes(6)); mkdir($stub . '/classes', 0700, true);
file_put_contents($stub . '/classes/StaffServiceClient.php', '<?php class StaffServiceClient { public static $asked = 0; public static function getStaffMember($id) { self::$asked++; return null; } }');
register_shutdown_function(function () use ($stub) { @unlink($stub . '/classes/StaffServiceClient.php'); @rmdir($stub . '/classes'); @rmdir($stub); });
define('SRC_PATH', $stub); define('USE_STAFF_SERVICE', true);
define('DB_HOST', "$h;port=$port"); define('DB_NAME', 'digitalid_lookup_test'); define('DB_USER', $g('DB_USER', 'root')); define('DB_PASS', $g('DB_PASS')); define('DB_CHARSET', 'utf8mb4');
require dirname(__DIR__) . '/shared-auth/src/Database.php';
require dirname(__DIR__) . '/src/models/Employee.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? '  ok    ' : '  FAIL  ') . $name . "\n"; if (!$ok) $fail++; }

$db = getDbConnection();
$db->exec('CREATE TABLE organisations (id INT PRIMARY KEY, name VARCHAR(100))');
$db->exec('CREATE TABLE users (id INT PRIMARY KEY, first_name VARCHAR(50), last_name VARCHAR(50), email VARCHAR(190))');
$db->exec('CREATE TABLE employees (id INT PRIMARY KEY, organisation_id INT, user_id INT, staff_service_person_id INT NULL)');
$db->exec("INSERT INTO organisations VALUES (1, 'One'), (2, 'Two')");
$db->exec("INSERT INTO users VALUES (1, 'Linked', 'Person', 'l@example.test'), (2, 'Local', 'Person', 'o@example.test')");
$db->exec('INSERT INTO employees VALUES (10, 1, 1, 500), (11, 1, 2, NULL)');

$try = function (...$args) { try { return Employee::findById(...$args); } catch (Throwable $e) { echo '        ' . $e->getMessage() . "\n"; return 'error'; } };
$r = $try(10, 1); check('a linked person is found when the organisation is given (a QR check, the edit page)', is_array($r) && $r['first_name'] === 'Linked');
check('and Staff Service was asked', StaffServiceClient::$asked === 1);
$r = $try(10); check('a linked person is found without an organisation', is_array($r) && $r['first_name'] === 'Linked');
check('another organisation still cannot find them', $try(10, 2) === false);
$r = $try(11, 1); check('someone not linked is found as before', is_array($r) && $r['first_name'] === 'Local');

$refused = fn(int $code) => (function () use ($code) { $e = new PDOException('SQLSTATE[HY000] [' . $code . '] test'); (new ReflectionProperty(Exception::class, 'code'))->setValue($e, $code); return $e; })();
$run = function (int $failures, int $code) use ($refused) { $calls = 0; try { $r = connectWithRetry(function () use (&$calls, $failures, $code, $refused) { if (++$calls <= $failures) throw $refused($code); return 'connected'; }, [1, 1, 1]); } catch (PDOException $e) { $r = 'gave up'; } return [$r, $calls]; };
check('a good connection is made once', $run(0, 2002) === ['connected', 1]);
check('a connection refused twice succeeds on the third try', $run(2, 2002) === ['connected', 3]);
check('it gives up after four tries', $run(99, 2002) === ['gave up', 4]);
check('a wrong password fails at once', $run(99, 1045) === ['gave up', 1]);
try { new PDO('mysql:host=127.0.0.1;port=1', 'x', 'x'); $code = 0; } catch (PDOException $e) { $code = (int) $e->getCode(); }
check('a server that cannot be reached really does report 2002', $code === 2002);

$root->exec('DROP DATABASE digitalid_lookup_test');
echo $fail ? "$fail check(s) failed.\n" : "All checks passed.\n"; exit($fail ? 1 : 0);
