<?php
declare(strict_types=1);
// Notes des QCM : carnet de notes Moodle d'une cohorte pour un cours, consultable et exportable en PDF.
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/MoodleApi.php';
require __DIR__ . '/../../src/moodle_courses.php';
require __DIR__ . '/../../src/course_plans.php';
require __DIR__ . '/../../src/agenda.php';
require __DIR__ . '/../../src/moodle_agenda.php';
require __DIR__ . '/../../src/moodle_grades.php';
require_admin();

$pdo = db();
$plans = $pdo->query('SELECT id, title FROM course_plans')->fetchAll(PDO::FETCH_KEY_PAIR);
uasort($plans, 'strnatcasecmp');
$plan = plan_get($pdo, (int)($_GET['plan'] ?? 0));
$cohorts = $plan ? grades_cohorts_for_plan($pdo, $plan) : [];
$cohort = trim((string)($_GET['cohort'] ?? ''));
if ($cohort !== '' && !in_array($cohort, $cohorts, true)) $cohort = '';

$data = null; $error = null;
if ($plan && $cohort !== '') {
    $api = MoodleApi::fromEnv();
    if (!$api) $error = 'Service web Moodle non configuré (MOODLE_URL / MOODLE_TOKEN).';
    else {
        try { $data = moodle_cohort_grades($pdo, $api, $plan, $cohort); }
        catch (RuntimeException $ex) { $error = $ex->getMessage(); }
    }
}

$pageTitle = 'Notes';
$active = 'grades';
require __DIR__ . '/../../includes/header.php';
?>
  <header class="reveal page-head">
    <div>
      <h1>Notes des QCM</h1>
      <p class="muted">Notes lues dans le carnet de notes Moodle (groupe GP/&lt;cohorte&gt;), une colonne par QCM du cours. Export PDF au format des listes de cohorte.</p>
    </div>
  </header>

  <section class="panel reveal">
    <form class="filters" method="get">
      <label class="field"><span>Cours</span>
        <select name="plan" data-submit-on-change required>
          <option value="">Choisir un cours…</option>
          <?php foreach ($plans as $id => $title): ?><option value="<?= (int)$id ?>"<?= $plan && (int)$plan['id'] === (int)$id ? ' selected' : '' ?>><?= e((string)$title) ?></option><?php endforeach; ?>
        </select></label>
      <label class="field"><span>Cohorte</span>
        <select name="cohort" data-submit-on-change<?= $plan ? '' : ' disabled' ?>>
          <option value=""><?= $plan ? ($cohorts ? 'Choisir une cohorte…' : 'Aucune cohorte pour ce cours') : 'Choisissez d\'abord un cours' ?></option>
          <?php foreach ($cohorts as $c): ?><option value="<?= e($c) ?>"<?= $c === $cohort ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
        </select></label>
      <button class="btn" type="submit" style="align-self:end">Afficher les notes</button>
    </form>

    <?php if ($plan && $cohorts): ?>
      <div class="history-sync">
        <?php if ($cohort !== ''): ?>
          <button class="btn btn-primary" type="button" data-grades-pdf data-plan="<?= (int)$plan['id'] ?>" data-cohorts="<?= e(json_encode([$cohort], JSON_UNESCAPED_UNICODE)) ?>"><span class="btn-label">PDF des notes de <?= e($cohort) ?></span></button>
        <?php endif; ?>
        <button class="btn" type="button" data-grades-pdf data-plan="<?= (int)$plan['id'] ?>" data-cohorts="<?= e(json_encode($cohorts, JSON_UNESCAPED_UNICODE)) ?>"><span class="btn-label">Toutes les cohortes du cours (<?= count($cohorts) ?> PDF, ZIP)</span></button>
        <span class="muted small">Les notes sont lues dans Moodle au moment de l'export.</span>
      </div>
    <?php endif; ?>

    <?php if (!$plan): ?>
      <p class="empty">Choisissez un cours puis une cohorte pour afficher les notes.</p>
    <?php elseif ($cohort === ''): ?>
      <p class="empty"><?= $cohorts ? 'Choisissez une cohorte, ou exportez toutes les cohortes du cours.' : 'Aucune cohorte programmée ni de la filière pour ce cours.' ?></p>
    <?php elseif ($error): ?>
      <p class="empty sync-err"><?= e($error) ?></p>
    <?php else: ?>
      <?php foreach ($data['errors'] as $msg): ?><p class="small sync-warn"><?= e($msg) ?></p><?php endforeach; ?>
      <div class="grades-summary">
        <span><strong><?= count($data['students']) ?></strong> étudiant<?= count($data['students']) > 1 ? 's' : '' ?></span>
        <span>Moyenne générale : <strong><?= $data['overall'] !== null ? grade_fmt($data['overall']) . ' / 20' : '—' ?></strong></span>
        <span class="muted small">Cours Moodle : <?= e($data['course']) ?></span>
      </div>
      <div class="table-wrap">
        <table class="grades-table">
          <thead>
            <tr>
              <th>N°</th><th>Nom complet</th>
              <?php foreach ($data['columns'] as $col): ?>
                <th title="<?= e(implode(' › ', array_filter([$col['section'], $col['subsection']]))) ?>"><?= e($col['title']) ?><?php if ($col['max']): ?><small>/ <?= grade_fmt($col['max']) ?></small><?php endif; ?></th>
              <?php endforeach; ?>
              <th>Moyenne<small>/ 20</small></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($data['students'] as $i => $s): ?>
            <tr>
              <td class="muted small"><?= $i + 1 ?></td>
              <td><strong><?= e($s['name']) ?></strong></td>
              <?php foreach ($s['grades'] as $g): ?><td class="grade<?= $g === null ? ' is-empty' : '' ?>"><?= grade_fmt($g) ?></td><?php endforeach; ?>
              <td class="grade grade-avg"><?= grade_fmt($s['average']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$data['students']): ?>
            <tr><td colspan="<?= count($data['columns']) + 3 ?>" class="empty">Aucun étudiant dans le groupe Moodle de cette cohorte.</td></tr>
          <?php endif; ?>
          </tbody>
          <?php if ($data['students']): ?>
            <tfoot>
              <tr>
                <td></td><td><strong>Moyenne du QCM</strong></td>
                <?php foreach ($data['averages'] as $a): ?><td class="grade"><?= grade_fmt($a) ?></td><?php endforeach; ?>
                <td class="grade grade-avg"><?= grade_fmt($data['overall']) ?></td>
              </tr>
            </tfoot>
          <?php endif; ?>
        </table>
      </div>
      <p class="muted small">« — » : pas de note (QCM non effectué, ou réponses pas encore corrigées). La moyenne sur 20 ne compte que les QCM notés.</p>
    <?php endif; ?>
  </section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
