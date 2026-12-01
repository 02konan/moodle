<?php
declare(strict_types=1);
// Notes Moodle pour les PDF : GET plan, cohorts[] → JSON (une entrée par cohorte).
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/MoodleApi.php';
require __DIR__ . '/../../src/moodle_courses.php';
require __DIR__ . '/../../src/course_plans.php';
require __DIR__ . '/../../src/agenda.php';
require __DIR__ . '/../../src/moodle_agenda.php';
require __DIR__ . '/../../src/moodle_grades.php';

if (empty($_SESSION['admin_id'])) json_out(['error' => 'Session expirée, reconnectez-vous.'], 401);
header('Cache-Control: no-store');
$api = MoodleApi::fromEnv();
if (!$api) json_out(['error' => 'Service web Moodle non configuré (MOODLE_URL / MOODLE_TOKEN).'], 503);

$pdo = db();
$plan = plan_get($pdo, (int)($_GET['plan'] ?? 0));
if (!$plan) json_out(['error' => 'Cours introuvable.'], 404);
$cohorts = array_values(array_unique(array_filter(array_map(fn($c) => trim((string)$c), (array)($_GET['cohorts'] ?? [])), fn($c) => $c !== '')));
if (!$cohorts) json_out(['error' => 'Aucune cohorte demandée.'], 400);
if (count($cohorts) > 60) json_out(['error' => 'Trop de cohortes (60 maximum par export).'], 400);

@set_time_limit(300);
try {
    $ctx = moodle_grades_context($pdo, $api, $plan);
    $out = [];
    foreach ($cohorts as $c) $out[] = moodle_cohort_grades($pdo, $api, $plan, $c, $ctx);
    json_out(['generated' => date('d/m/Y à H:i'), 'cohorts' => $out]);
} catch (RuntimeException $ex) {
    error_log('[notes-data] ' . $ex->getMessage());
    json_out(['error' => $ex->getMessage()], 502);
}
