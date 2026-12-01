<?php
declare(strict_types=1);
// Historique : actualise depuis Moodle la participation aux QCM des programmations filtrées. POST : csrf + filtres → rapport JSON.
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/MoodleApi.php';
require __DIR__ . '/../../src/moodle_courses.php';
require __DIR__ . '/../../src/course_plans.php';
require __DIR__ . '/../../src/agenda.php';
require __DIR__ . '/../../src/moodle_agenda.php';
require_admin();

header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Méthode non autorisée'], 405);
if (!csrf_valid($_POST['csrf'] ?? null)) json_out(['error' => 'Session expirée, rechargez la page.'], 419);

$api = MoodleApi::fromEnv();
if (!$api) json_out(['error' => 'Service web Moodle non configuré (MOODLE_URL / MOODLE_TOKEN).'], 503);

$date = fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST[$k] ?? '')) ? (string)$_POST[$k] : '';
$rows = history_schedules(db(), [
    'state'  => ($_POST['state'] ?? '') === 'all' ? 'all' : 'done',
    'q'      => trim((string)($_POST['q'] ?? '')),
    'cohort' => trim((string)($_POST['cohort'] ?? '')),
    'course' => trim((string)($_POST['course'] ?? '')),
    'from'   => $date('from'),
    'to'     => $date('to'),
]);
// Les QCM pas encore ouverts n'ont pas de participation
$rows = array_values(array_filter($rows, fn($r) => strtotime($r['opens_at']) <= time()));
if (count($rows) > 500) json_out(['error' => 'Trop de programmations (' . count($rows) . ') : restreignez avec les filtres (500 maximum).'], 400);

@set_time_limit(300);
try {
    json_out(['ok' => true, 'total' => count($rows), 'report' => moodle_refresh_quiz_stats(db(), $api, $rows)]);
} catch (RuntimeException $ex) {
    error_log('[moodle-stats] ' . $ex->getMessage());
    json_out(['error' => $ex->getMessage()], 502);
}
