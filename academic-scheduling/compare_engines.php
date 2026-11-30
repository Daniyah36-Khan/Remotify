<?php
// compare_engines.php — which engine is better? Open http://localhost/Slotsmart-1/compare_engines.php (admin login needed)
// or run `php compare_engines.php` in a terminal. One row per generation run, with:
//   time taken, classes placed, unplaced, hard clashes (must be 0) and soft-rule breaks (theory twice on a day, lab on a theory day).
// "Better" = no hard clashes, fewest unplaced, fewest soft breaks, and then the shortest time.
$cli = PHP_SAPI === 'cli';
if (!$cli) { session_start(); if (empty($_SESSION['loggedin']) || ($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); exit('Admin login required.'); } }
require __DIR__ . '/db.php';

$stu = [];
foreach ($pdo->query("SELECT course_id, student_id FROM enrollments") as $e) $stu[$e['course_id']][$e['student_id']] = 1;

function analyse(PDO $pdo, int $rid, array $stu): array {
    $q = $pdo->prepare("SELECT g.course_id,g.faculty_id,g.room_id,g.component_type,r.capacity,r.room_type,s.day,TIME_TO_SEC(s.start_time) st,TIME_TO_SEC(s.end_time) en
        FROM generated_timetable g JOIN rooms r USING(room_id) JOIN time_slots s USING(slot_id) WHERE g.run_id=?");
    $q->execute([$rid]); $rows = $q->fetchAll();
    $hard = 0; $soft = 0;
    foreach ($rows as $r) {
        if ($r['capacity'] < count($stu[$r['course_id']] ?? [])) $hard++;
        if ($r['component_type'] === 'Lab' && $r['room_type'] !== 'Lab') $hard++;
    }
    $byDay = []; foreach ($rows as $r) $byDay[$r['day']][] = $r;
    foreach ($byDay as $L) { $n = count($L);
        for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) { $a = $L[$i]; $b = $L[$j];
            if (!($a['st'] < $b['en'] && $b['st'] < $a['en'])) continue;
            if ($a['room_id'] == $b['room_id']) $hard++;
            if ($a['faculty_id'] == $b['faculty_id']) $hard++;
            $sa = $stu[$a['course_id']] ?? []; $sb = $stu[$b['course_id']] ?? [];
            if (count($sa) > count($sb)) [$sa, $sb] = [$sb, $sa];
            foreach ($sa as $sid => $_) if (isset($sb[$sid])) { $hard++; break; }
        } }
    $bc = []; foreach ($rows as $r) $bc[$r['course_id']][] = $r;
    foreach ($bc as $L) { $td = [];
        foreach ($L as $r) if ($r['component_type'] === 'Theory') { if (isset($td[$r['day']])) $soft++; $td[$r['day']] = 1; }
        foreach ($L as $r) if ($r['component_type'] === 'Lab' && isset($td[$r['day']])) $soft++; }
    return [count($rows), $hard, $soft];
}

$jobs = $pdo->query("SELECT j.job_id, j.run_id, j.progress, TIMESTAMPDIFF(SECOND, j.created_at, j.updated_at) secs, r.unplaced_json
    FROM ga_jobs j LEFT JOIN timetable_runs r ON r.run_id = j.run_id WHERE j.status='complete' AND j.run_id IS NOT NULL ORDER BY j.job_id")->fetchAll();
$out = []; $sum = [];
foreach ($jobs as $j) {
    $eng = stripos($j['progress'], 'MPI') !== false ? 'MPI' : 'PHP';
    [$n, $hard, $soft] = analyse($pdo, (int) $j['run_id'], $stu);
    $un = ($j['unplaced_json'] ?? '') === '' ? 0 : count(json_decode($j['unplaced_json'], true) ?: []);
    $out[] = ['job' => $j['job_id'], 'run' => $j['run_id'], 'engine' => $eng, 'secs' => (int) $j['secs'], 'classes' => $n, 'unplaced' => $un, 'hard' => $hard, 'soft' => $soft];
    $s = &$sum[$eng]; $s['runs'] = ($s['runs'] ?? 0) + 1; $s['secs'] = ($s['secs'] ?? 0) + (int) $j['secs'];
    $s['unplaced'] = ($s['unplaced'] ?? 0) + $un; $s['hard'] = ($s['hard'] ?? 0) + $hard; $s['soft'] = ($s['soft'] ?? 0) + $soft; unset($s);
}
if ($cli) {
    foreach ($out as $r) echo implode("\t", $r) . "\n";
    foreach ($sum as $e => $s) printf("%s: runs=%d avg_secs=%.1f unplaced=%d hard=%d soft=%d\n", $e, $s['runs'], $s['secs'] / $s['runs'], $s['unplaced'], $s['hard'], $s['soft']);
    exit;
}
?><!doctype html><meta charset="utf-8"><title>Engine comparison</title>
<style>body{font-family:system-ui;margin:24px}table{border-collapse:collapse;margin:12px 0}td,th{border:1px solid #ccc;padding:6px 12px;text-align:center}th{background:#1a1d2e;color:#fff}.bad{background:#fde2e2;font-weight:700}.ok{background:#e3f6e8}</style>
<h2>PHP vs MPI engine</h2>
<p>Hard clashes must be <b>0</b>. Then fewer unplaced, fewer soft breaks, and a shorter time is better. Time = from clicking Generate until the job finished.</p>
<h3>Summary</h3>
<table><tr><th>Engine</th><th>Runs</th><th>Avg time (s)</th><th>Unplaced (total)</th><th>Hard clashes (total)</th><th>Soft breaks (total)</th></tr>
<?php foreach ($sum as $e => $s): ?><tr><td><b><?= $e ?></b></td><td><?= $s['runs'] ?></td><td><?= round($s['secs'] / $s['runs'], 1) ?></td><td><?= $s['unplaced'] ?></td><td class="<?= $s['hard'] ? 'bad' : 'ok' ?>"><?= $s['hard'] ?></td><td><?= $s['soft'] ?></td></tr><?php endforeach; ?></table>
<h3>Every run</h3>
<table><tr><th>Job</th><th>Run</th><th>Engine</th><th>Time (s)</th><th>Classes</th><th>Unplaced</th><th>Hard clashes</th><th>Soft breaks</th></tr>
<?php foreach ($out as $r): ?><tr><td><?= $r['job'] ?></td><td><?= $r['run'] ?></td><td><b><?= $r['engine'] ?></b></td><td><?= $r['secs'] ?></td><td><?= $r['classes'] ?></td><td><?= $r['unplaced'] ?></td><td class="<?= $r['hard'] ? 'bad' : 'ok' ?>"><?= $r['hard'] ?></td><td><?= $r['soft'] ?></td></tr><?php endforeach; ?></table>
