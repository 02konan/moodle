<?php
declare(strict_types=1);
// Utilisateurs du backoffice : ajout, nom, mot de passe, suppression.
require __DIR__ . '/../../src/bootstrap.php';
require_admin();

$pdo = db();
$meId = (int)$_SESSION['admin_id'];
$envEmail = mb_strtolower(trim((string)env('ADMIN_EMAIL', '')));   // compte recréé à chaque démarrage (Dokploy)
const ADMIN_MIN_PASSWORD = 10;

$errors = []; $old = [];
/** Contrôles communs : retourne le message d'erreur ou null. */
$checkPassword = function (string $pw, string $confirm): ?string {
    if (mb_strlen($pw) < ADMIN_MIN_PASSWORD) return 'Le mot de passe doit contenir au moins ' . ADMIN_MIN_PASSWORD . ' caractères.';
    if ($pw !== $confirm) return 'Les deux mots de passe ne correspondent pas.';
    return null;
};
$getUser = function (int $id) use ($pdo): ?array {
    $st = $pdo->prepare('SELECT * FROM admins WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) { flash('Session expirée, rechargez la page.', 'error'); redirect('./utilisateurs.php'); }
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($action) {
            case 'create':
                $old = ['fullname' => trim((string)($_POST['fullname'] ?? '')), 'email' => mb_strtolower(trim((string)($_POST['email'] ?? '')))];
                if ($old['fullname'] === '') $errors['fullname'] = 'Indiquez le nom.';
                if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Adresse e-mail invalide.';
                if ($msg = $checkPassword((string)($_POST['password'] ?? ''), (string)($_POST['password_confirm'] ?? ''))) $errors['password'] = $msg;
                if (!$errors) {
                    $st = $pdo->prepare('SELECT 1 FROM admins WHERE email = ?');
                    $st->execute([$old['email']]);
                    if ($st->fetchColumn()) $errors['email'] = 'Un utilisateur existe déjà avec cette adresse.';
                }
                if ($errors) break;   // le formulaire est réaffiché avec les erreurs
                $pdo->prepare('INSERT INTO admins (email, fullname, password_hash, created_at) VALUES (?, ?, ?, ?)')
                    ->execute([$old['email'], mb_substr($old['fullname'], 0, 150), password_hash((string)$_POST['password'], PASSWORD_DEFAULT), now_sql()]);
                flash("Utilisateur {$old['fullname']} ajouté : il peut se connecter avec {$old['email']}.", 'success');
                redirect('./utilisateurs.php');
            case 'rename':
                $u = $getUser($id) ?? throw new RuntimeException('Utilisateur introuvable.');
                $fullname = mb_substr(trim((string)($_POST['fullname'] ?? '')), 0, 150);
                if ($fullname === '') throw new RuntimeException('Indiquez le nom.');
                $pdo->prepare('UPDATE admins SET fullname = ? WHERE id = ?')->execute([$fullname, $id]);
                flash('Nom enregistré.', 'success');
                break;
            case 'password':
                $u = $getUser($id) ?? throw new RuntimeException('Utilisateur introuvable.');
                if ($envEmail !== '' && $u['email'] === $envEmail) throw new RuntimeException('Le mot de passe de ce compte est défini dans Dokploy (ADMIN_PASSWORD).');
                if ($id === $meId && !password_verify((string)($_POST['current'] ?? ''), $u['password_hash'])) throw new RuntimeException('Mot de passe actuel incorrect.');
                if ($msg = $checkPassword((string)($_POST['password'] ?? ''), (string)($_POST['password_confirm'] ?? ''))) throw new RuntimeException($msg);
                $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash((string)$_POST['password'], PASSWORD_DEFAULT), $id]);
                flash($id === $meId ? 'Votre mot de passe a été changé.' : "Mot de passe de {$u['email']} changé.", 'success');
                break;
            case 'delete':
                $u = $getUser($id) ?? throw new RuntimeException('Utilisateur introuvable.');
                if ($id === $meId) throw new RuntimeException('Vous ne pouvez pas supprimer votre propre compte.');
                if ($envEmail !== '' && $u['email'] === $envEmail) throw new RuntimeException('Ce compte est recréé à chaque déploiement (ADMIN_EMAIL dans Dokploy) : retirez-le d\'abord de Dokploy.');
                if ((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() <= 1) throw new RuntimeException('Il doit rester au moins un utilisateur.');
                $pdo->prepare('DELETE FROM admins WHERE id = ?')->execute([$id]);
                flash("Utilisateur {$u['email']} supprimé : il n'a plus accès au backoffice.", 'success');
                break;
            default:
                throw new RuntimeException('Action inconnue.');
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    }
    if (!$errors) redirect('./utilisateurs.php');
}

// Mon compte en premier, puis les autres par nom
$st = $pdo->prepare('SELECT id, email, fullname, created_at, last_login_at FROM admins ORDER BY id = ? DESC, fullname = \'\', fullname, email');
$st->execute([$meId]);
$users = $st->fetchAll();
$fmt = fn(?string $dt) => $dt ? date('d/m/Y à H:i', strtotime($dt)) : 'Jamais';
$hidden = fn(string $action, int $id) => '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '">';
$userInitials = fn(array $u) => mb_strtoupper(mb_substr(trim($u['fullname']) !== '' ? $u['fullname'] : $u['email'], 0, 2));

$pageTitle = 'Utilisateurs';
$active = 'users';
require __DIR__ . '/../../includes/header.php';
?>
  <header class="reveal page-head">
    <div>
      <h1>Utilisateurs</h1>
      <p class="muted">Comptes ayant accès au backoffice. Chaque utilisateur se connecte avec son adresse e-mail et son mot de passe.</p>
    </div>
  </header>

  <section class="stats">
    <div class="stat reveal"><span class="stat-n"><?= count($users) ?></span><span class="muted">Utilisateur<?= count($users) > 1 ? 's' : '' ?></span></div>
    <div class="stat reveal" style="--d:.06s"><span class="stat-n"><?= count(array_filter($users, fn($u) => $u['last_login_at'] && strtotime($u['last_login_at']) >= strtotime('-30 days'))) ?></span><span class="muted">Connectés ces 30 derniers jours</span></div>
  </section>

  <section class="panel reveal" style="--d:.1s">
    <h2>Ajouter un utilisateur</h2>
    <form method="post" action="./utilisateurs.php" class="form user-form" data-key="user-create" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div class="grid-2">
        <label class="field<?= isset($errors['fullname']) ? ' has-error' : '' ?>"><span>Nom complet</span>
          <input type="text" name="fullname" maxlength="150" required value="<?= e($old['fullname'] ?? '') ?>" placeholder="Ex. Awa Koné">
          <?php if (isset($errors['fullname'])): ?><small class="err"><?= e($errors['fullname']) ?></small><?php endif; ?></label>
        <label class="field<?= isset($errors['email']) ? ' has-error' : '' ?>"><span>Adresse e-mail (identifiant de connexion)</span>
          <input type="email" name="email" maxlength="190" required value="<?= e($old['email'] ?? '') ?>" placeholder="prenom.nom@exemple.ci" autocomplete="off">
          <?php if (isset($errors['email'])): ?><small class="err"><?= e($errors['email']) ?></small><?php endif; ?></label>
        <label class="field<?= isset($errors['password']) ? ' has-error' : '' ?>"><span>Mot de passe (<?= ADMIN_MIN_PASSWORD ?> caractères minimum)</span>
          <span class="pw-wrap"><input type="password" name="password" minlength="<?= ADMIN_MIN_PASSWORD ?>" required autocomplete="new-password" data-pw>
            <button class="btn btn-sm" type="button" data-pw-generate title="Générer un mot de passe solide">Générer</button></span>
          <?php if (isset($errors['password'])): ?><small class="err"><?= e($errors['password']) ?></small><?php endif; ?></label>
        <label class="field"><span>Confirmer le mot de passe</span>
          <input type="password" name="password_confirm" minlength="<?= ADMIN_MIN_PASSWORD ?>" required autocomplete="new-password" data-pw-confirm></label>
      </div>
      <p class="muted small">Communiquez le mot de passe à l'utilisateur par un moyen sûr ; il pourra le changer depuis « Mon compte ».</p>
      <div class="export"><button class="btn btn-primary" type="submit">Ajouter l'utilisateur</button></div>
    </form>
  </section>

  <section class="panel reveal" style="--d:.14s">
    <h2>Comptes</h2>
    <div class="user-list">
      <?php foreach ($users as $u): $id = (int)$u['id']; $isMe = $id === $meId; $isEnv = $envEmail !== '' && $u['email'] === $envEmail; ?>
        <article class="user-card<?= $isMe ? ' is-me' : '' ?>"<?= $isMe ? ' id="me"' : '' ?>>
          <div class="user-head">
            <span class="person-avatar"><?= e($userInitials($u)) ?></span>
            <div class="user-id">
              <strong><?= e($u['fullname'] !== '' ? $u['fullname'] : 'Sans nom') ?></strong>
              <span class="muted small"><?= e($u['email']) ?></span>
            </div>
            <span class="user-tags">
              <?php if ($isMe): ?><span class="tag tag-done">Vous</span><?php endif; ?>
              <?php if ($isEnv): ?><span class="tag" title="Recréé à chaque déploiement avec ADMIN_EMAIL / ADMIN_PASSWORD">Compte Dokploy</span><?php endif; ?>
            </span>
            <span class="muted small user-dates">Créé le <?= e($fmt($u['created_at'])) ?><br>Dernière connexion : <?= e($fmt($u['last_login_at'])) ?></span>
            <?php if (!$isMe && !$isEnv): ?>
              <form method="post" action="./utilisateurs.php">
                <?= $hidden('delete', $id) ?>
                <button class="icon-btn" type="submit" title="Supprimer" aria-label="Supprimer <?= e($u['email']) ?>"
                        data-confirm-title="Supprimer cet utilisateur ?" data-confirm="<?= e($u['email']) ?> n'aura plus accès au backoffice." data-confirm-danger><?= ui_icon('trash') ?></button>
              </form>
            <?php endif; ?>
          </div>
          <details class="user-edit"<?= $isMe && ($_SERVER['QUERY_STRING'] ?? '') === 'me' ? ' open' : '' ?>>
            <summary><?= $isMe ? 'Modifier mon nom ou mon mot de passe' : 'Modifier le nom ou le mot de passe' ?></summary>
            <div class="user-edit-body">
              <form method="post" action="./utilisateurs.php" class="filters" data-key="rename-<?= $id ?>">
                <?= $hidden('rename', $id) ?>
                <label class="field"><span>Nom complet</span><input type="text" name="fullname" maxlength="150" required value="<?= e($u['fullname']) ?>"></label>
                <button class="btn" type="submit" style="align-self:end">Enregistrer le nom</button>
              </form>
              <?php if ($isEnv): ?>
                <p class="muted small">Le mot de passe de ce compte est défini dans Dokploy (ADMIN_PASSWORD) et réappliqué à chaque déploiement.</p>
              <?php else: ?>
                <form method="post" action="./utilisateurs.php" class="filters" autocomplete="off">
                  <?= $hidden('password', $id) ?>
                  <?php if ($isMe): ?><label class="field"><span>Mot de passe actuel</span><input type="password" name="current" required autocomplete="current-password"></label><?php endif; ?>
                  <label class="field"><span>Nouveau mot de passe</span><input type="password" name="password" minlength="<?= ADMIN_MIN_PASSWORD ?>" required autocomplete="new-password"></label>
                  <label class="field"><span>Confirmer</span><input type="password" name="password_confirm" minlength="<?= ADMIN_MIN_PASSWORD ?>" required autocomplete="new-password"></label>
                  <button class="btn" type="submit" style="align-self:end">Changer le mot de passe</button>
                </form>
              <?php endif; ?>
            </div>
          </details>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
