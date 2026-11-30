<?php
// mpi_check.php — open in the browser (http://localhost/Slotsmart-1/mpi_check.php).
// Runs the same checks as the timetable launcher, AS THE WEB SERVER, and shows the real output.
if (PHP_SAPI !== 'cli') { session_start(); if (empty($_SESSION['loggedin']) || ($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); exit('Admin login required.'); } }
header('Content-Type: text/plain; charset=utf-8');
$cfg = ['python' => 'python', 'mpiexec' => 'mpiexec'];
$f = __DIR__ . DIRECTORY_SEPARATOR . 'mpi_config.json';
if (is_file($f)) { $j = json_decode((string) file_get_contents($f), true); if (is_array($j)) $cfg = array_merge($cfg, $j); }
function run(string $cmd): void { $o = []; $c = 1; @exec($cmd . ' 2>&1', $o, $c); echo "> $cmd\nexit code: $c\n" . implode("\n", $o) . "\n\n"; }
echo "PHP " . PHP_VERSION . " on " . PHP_OS_FAMILY . "\nexec() available: " . (function_exists('exec') ? 'yes' : 'NO') . "\n";
echo "Web server runs as: " . trim((string) @shell_exec('whoami')) . "\n\n";
run('"' . $cfg['python'] . '" --version');
run('"' . $cfg['python'] . '" -c "import sys; print(sys.executable); print(sys.path)"');
run('"' . $cfg['python'] . '" -c "import mpi4py; print(\'mpi4py\', mpi4py.__version__, mpi4py.__file__)"');
run('"' . $cfg['python'] . '" -c "import pymysql; print(\'pymysql\', pymysql.__version__, pymysql.__file__)"');
run('"' . $cfg['mpiexec'] . '" -n 1 "' . $cfg['python'] . '" -c "print(1)"');
