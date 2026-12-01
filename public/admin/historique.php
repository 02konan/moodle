<?php
declare(strict_types=1);
// Historique des programmations : QCM déjà passés (ou tous), avec cours, section, sous-section et cohortes concernées.
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/course_plans.php';
require __DIR__ . '/../../src/moodle_courses.php';
require __DIR__ . '/../../src/agenda.php';
require __DIR__ . '/../../src/moodle_agenda.php';
require_admin();

$pdo = db();
$date = fn(string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET[$k] ?? '')) ? (string)$_GET[$k] : '';
$f = [
    'state'  => ($_GET['state'] ?? '') === 'all' ? 'all' : 'done',
    'q'      => trim((string)($_GET['q'] ?? '')),
    'cohort' => trim((string)($_GET['cohort'] ?? '')),
    'course' => trim((string)($_GET['course'] ?? '')),
    'from'   => $date('from'),
    'to'     => $date('to'),
];
$rows = history_schedules($pdo, $f);

// Une ligne par QCM et par fenêtre : les cohortes programmées aux mêmes dates sont réunies
$lines = [];
foreach ($rows as $r) {
    $k = $r['item_id'] . '|' . $r['opens_at'] . '|' . $r['closes_at'];
    $lines[$k] ??= $r + ['cohorts' => []];
    $lines[$k]['cohorts'][] = $r;
}
$lines = array_values($lines);

$stats = [
    'lines'   => count($rows),
    'quizzes' => count(array_unique(array_column($rows, 'item_id'))),
    'cohorts' => count(array_unique(array_column($rows, 'cohort'))),
    'plans'   => count(array_unique(array_column($rows, 'plan_id'))),
];

$perPage = per_page($_GET);
$total = count($lines);
$pages = max(1, (int)ceil($total / $perPage));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $pages);
$pageLines = array_slice($lines, ($page - 1) * $perPage, $perPage);
$byPlan = [];
foreach ($pageLines as $l) $byPlan[$l['plan_id']][] = $l;

$query = fn(array $extra = []) => http_build_query(array_filter(array_merge($_GET, $extra), fn($v) => $v !== '' && $v !== null));
$quizUrl = fn(array $s) => './quiz-agenda.php?plan=' . (int)$s['plan_id'] . '&item=' . (int)$s['item_id'];
$fmt = fn(string $dt) => date('d/m/Y H:i', strtotime($dt));
$plans = $pdo->query('SELECT title FROM course_plans ORDER BY title')->fetchAll(PDO::FETCH_COLUMN);
$filtered = $f['q'] !== '' || $f['cohort'] !== '' || $f['course'] !== '' || $f['from'] !== '' || $f['to'] !== '' || $f['state'] === 'all';

$pageTitle = 'Historique';
$active = 'history';
require __DIR__ . '/../../includes/header.php';
?>
  <header class="reveal page-head">
    <div>
      <h1>Historique des programmations</h1>
      <p class="muted">QCM déjà passés, avec leur cours, leur section et les cohortes concernées. Les plus récents d'abord.</p>
    </div>
  </header>

  <section class="stats">
    <div class="stat reveal"><span class="stat-n"><?= $stats['lines'] ?></span><span class="muted">Programmations</span></div>
    <div class="stat reveal" style="--d:.04s"><span class="stat-n"><?= $stats['quizzes'] ?></span><span class="muted">QCM</span></div>
    <div class="stat reveal" style="--d:.08s"><span class="stat-n"><?= $stats['cohorts'] ?></span><span class="muted">Cohortes</span></div>
    <div class="stat reveal" style="--d:.12s"><span class="stat-n"><?= $stats['plans'] ?></span><span class="muted">Cours</span></div>
  </section>

  <section class="panel reveal" style="--d:.16s">
    <form class="filters history-filters" method="get" data-live-form role="search">
      <?php if (isset($_GET['per_page'])): ?><input type="hidden" name="per_page" value="<?= $perPage ?>"><?php endif; ?>
      <input type="search" name="q" data-live autocomplete="off" placeholder="QCM, section ou sous-section" value="<?= e($f['q']) ?>" aria-label="Rechercher un QCM ou une section">
      <input name="cohort" list="history-cohorts" data-live autocomplete="off" placeholder="Toutes les cohortes" value="<?= e($f['cohort']) ?>" aria-label="Filtrer par cohorte">
      <datalist id="history-cohorts"><?php foreach (array_keys(all_cohorts($pdo)) as $c): ?><option value="<?= e((string)$c) ?>"></option><?php endforeach; ?></datalist>
      <input name="course" list="history-courses" data-live autocomplete="off" placeholder="Tous les cours" value="<?= e($f['course']) ?>" aria-label="Filtrer par cours">
      <datalist id="history-courses"><?php foreach ($plans as $t): ?><option value="<?= e((string)$t) ?>"></option><?php endforeach; ?></datalist>
      <label class="field"><span>Fermés du</span><input type="date" name="from" value="<?= e($f['from']) ?>" data-submit-on-change></label>
      <label class="field"><span>au</span><input type="date" name="to" value="<?= e($f['to']) ?>" data-submit-on-change></label>
      <select name="state" data-submit-on-change aria-label="Programmations affichées">
        <option value="done"<?= $f['state'] === 'done' ? ' selected' : '' ?>>Terminées uniquement</option>
        <option value="all"<?= $f['state'] === 'all' ? ' selected' : '' ?>>Toutes (y compris en cours et à venir)</option>
      </select>
      <button class="btn" type="submit">Filtrer</button>
      <?php if ($filtered): ?><a class="btn" href="./historique.php">Effacer</a><?php endif; ?>
    </form>

    <?php if (!$lines): ?>
      <p class="empty"><?= $filtered ? 'Aucune programmation ne correspond à ces critères.' : 'Aucun QCM terminé pour l\'instant.' ?></p>
    <?php endif; ?>

    <?php foreach ($byPlan as $planLines): $p = $planLines[0]; ?>
      <article class="history-plan">
        <header class="history-plan-head">
          <a class="history-plan-title" href="./programme.php?id=<?= (int)$p['plan_id'] ?>"><?= e($p['plan']) ?></a>
          <span class="muted small"><?= count($planLines) ?> programmation<?= count($planLines) > 1 ? 's' : '' ?> sur cette page</span>
        </header>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Période</th><th>Section</th><th>QCM</th><th>Cohortes concernées</th><th>État</th></tr></thead>
            <tbody>
            <?php foreach ($planLines as $l): $stt = schedule_status($l); ?>
              <tr>
                <td class="nowrap small"><strong><?= e(date('d/m/Y', strtotime($l['opens_at']))) ?></strong><br><?= e(schedule_hours($l)) ?></td>
                <td class="small"><?= e((string)$l['section']) ?><?php if ($l['subsection']): ?><span class="muted"> › <?= e($l['subsection']) ?></span><?php endif; ?></td>
                <td><a class="link" href="<?= e($quizUrl($l)) ?>"><?= e($l['quiz']) ?></a></td>
                <td>
                  <div class="history-cohorts">
                    <?php foreach ($l['cohorts'] as $c): $sync = schedule_sync_state($c); ?>
                      <span class="pill history-cohort" title="<?= e('Du ' . $fmt($c['opens_at']) . ' au ' . $fmt($c['closes_at']) . ' · Moodle : ' . SCHEDULE_SYNC_LABELS[$sync]) ?>">
                        <i class="sync-dot sync-<?= $sync ?>" aria-hidden="true"></i><?= e($c['cohort']) ?></span>
                    <?php endforeach; ?>
                  </div>
                </td>
                <td><span class="tag tag-<?= $stt ?>"><?= SCHEDULE_STATUS[$stt] ?></span></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </article>
    <?php endforeach; ?>

    <?php if ($lines): ?>
      <p class="muted small history-legend"><i class="sync-dot sync-synced"></i> envoyé à Moodle · <i class="sync-dot sync-stale"></i> modifié depuis l'envoi · <i class="sync-dot sync-none"></i> non envoyé</p>
    <?php endif; ?>
    <?= pager_html($page, $pages, $perPage, $total, $query, $_GET) ?>
  </section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
