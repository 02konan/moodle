<?php
declare(strict_types=1);

/**
 * Notes des QCM d'un cours pour une cohorte, lues dans le carnet de notes Moodle (groupe GP/<cohorte>).
 * Les colonnes suivent l'ordre des QCM du cours dans l'application ; chaque QCM est associé au test
 * Moodle du même nom. Les notes sont aussi ramenées sur 20 pour la moyenne.
 * Nécessite MoodleApi, moodle_courses, course_plans, agenda et moodle_agenda (moodle_name_key).
 */
function moodle_cohort_grades(PDO $pdo, MoodleApi $api, array $plan, string $cohort, ?array $ctx = null): array
{
    $ctx ??= moodle_grades_context($pdo, $api, $plan);
    $out = [
        'cohort' => $cohort, 'plan' => $plan['title'], 'course' => $ctx['shortname'],
        'columns' => $ctx['columns'], 'students' => [], 'averages' => [], 'errors' => $ctx['errors'],
    ];
    $group = moodle_group_name($cohort);
    $gid = $ctx['groups'][$group] ?? null;
    if (!$gid) { $out['errors'][] = "Groupe $group absent du cours Moodle (lancez « Créer dans Moodle »)."; return $out; }

    $sums = array_fill(0, count($ctx['columns']), [0.0, 0]);
    foreach ($api->groupQuizGrades($ctx['courseId'], $gid) as $u) {
        $cells = []; $on20 = [];
        foreach ($ctx['columns'] as $i => $col) {
            $g = $col['quizId'] ? ($u['grades'][$col['quizId']] ?? null) : null;
            $raw = $g['raw'] ?? null;
            $max = ($g['max'] ?? 0) ?: (float)($col['max'] ?? 0);
            if ($g && $g['max'] > 0) $out['columns'][$i]['max'] = $g['max'];
            $cells[] = $raw;
            if ($raw !== null && $max > 0) {
                $on20[] = $raw / $max * 20;
                $sums[$i][0] += $raw; $sums[$i][1]++;
            }
        }
        $out['students'][] = [
            'name' => $u['name'], 'grades' => $cells,
            'average' => $on20 ? round(array_sum($on20) / count($on20), 2) : null,
            'taken' => count($on20),
        ];
    }
    usort($out['students'], fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    foreach ($sums as $i => [$sum, $n]) $out['averages'][$i] = $n ? round($sum / $n, 2) : null;
    $all = array_filter(array_column($out['students'], 'average'), fn($v) => $v !== null);
    $out['overall'] = $all ? round(array_sum($all) / count($all), 2) : null;
    return $out;
}

/** Cours Moodle, groupes et correspondance QCM → test (calculés une fois pour plusieurs cohortes). */
function moodle_grades_context(PDO $pdo, MoodleApi $api, array $plan): array
{
    $shortname = course_overrides($pdo)[$plan['title']] ?? $plan['title'];
    $course = $api->courseByShortname($shortname);
    if (!$course) throw new RuntimeException("Cours « $shortname » introuvable dans Moodle (vérifiez le titre du cours ou « Noms des cours »).");
    $byName = [];
    foreach ($api->quizzesByCourse($course['id']) as $q) $byName[moodle_name_key($q['name'])] ??= $q['id'];
    $columns = []; $errors = [];
    foreach (plan_quizzes(plan_tree($pdo, (int)$plan['id'])) as $q) {
        $quizId = $byName[moodle_name_key($q['title'])] ?? null;
        if (!$quizId) $errors[] = "« {$q['title']} » : pas de test du même nom dans Moodle (colonne vide).";
        $columns[] = ['title' => $q['title'], 'section' => $q['section'], 'subsection' => $q['subsection'], 'quizId' => $quizId, 'max' => null];
    }
    return ['shortname' => $shortname, 'courseId' => $course['id'], 'groups' => $api->courseGroups($course['id']), 'columns' => $columns, 'errors' => $errors];
}

/** Cohortes proposées pour un cours : programmées dans l'agenda du cours, puis celles de la filière. */
function grades_cohorts_for_plan(PDO $pdo, array $plan): array
{
    $st = $pdo->prepare('SELECT DISTINCT s.cohort FROM quiz_schedules s JOIN course_plan_items i ON i.id = s.item_id WHERE i.plan_id = ?');
    $st->execute([$plan['id']]);
    $list = array_unique(array_merge($st->fetchAll(PDO::FETCH_COLUMN), plan_filiere_cohorts($pdo, $plan['title'])));
    sort($list, SORT_NATURAL);
    return array_values($list);
}

/** Note affichée : « 12,5 » (deux décimales au plus). */
function grade_fmt(?float $v): string
{
    return $v === null ? '—' : rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
}
