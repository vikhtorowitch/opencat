<?php
// OpenCat — администраторы: учётные записи и права по разделам
require __DIR__ . '/_inc.php';

admin_guard('users');

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

admin_guard('users');

if (is_post()) {
	check_csrf();

	if ($a === 'save') {
		$login = trim((string)($_POST['login'] ?? ''));
		$pass = (string)($_POST['pass'] ?? '');
		$isActive = isset($_POST['is_active']) ? 1 : 0;
		$full = !empty($_POST['full_access']);
		$perms = $full ? ['*'] : array_values(array_intersect(array_keys(admin_sections()), (array)($_POST['perms'] ?? [])));

		$errors = [];
		if (!preg_match('/^[A-Za-z0-9_.\-]{3,32}$/', $login)) $errors[] = 'Логин: 3–32 символа, латиница, цифры, «_», «-», «.»';
		if ($id === 0 && strlen($pass) < 6) $errors[] = 'Пароль: минимум 6 символов';
		if ($id > 0 && $pass !== '' && strlen($pass) < 6) $errors[] = 'Пароль: минимум 6 символов';
		if (!$full && !$perms) $errors[] = 'Отметьте хотя бы один раздел или дайте полный доступ';

		// уникальность логина
		if (!$errors) {
			$ex = (int)qv("SELECT COUNT(*) FROM users WHERE login=? AND id<>?", [$login, $id]);
			if ($ex) $errors[] = 'Такой логин уже занят';
		}
		// нельзя удалить/забрать права у последнего полного администратора
		if (!$errors && $id > 0) {
			$cur = q1("SELECT * FROM users WHERE id=?", [$id]);
			if ($cur && admin_is_full($cur) && (!$full || !$isActive)) {
				$others = (int)qv("SELECT COUNT(*) FROM users WHERE id<>? AND (perms IS NULL OR perms='' OR perms LIKE ?)", [$id, '%"*"%']);
				if ($others === 0) $errors[] = 'Это последний администратор с полным доступом — у сайта должен остаться хотя бы один';
			}
		}

		if ($errors) {
			flash(implode('. ', $errors), 'err');
			redirect($id ? 'users.php?a=edit&id=' . $id : 'users.php?a=edit');
		}

		$permsJson = json_encode($perms, JSON_UNESCAPED_UNICODE);
		// свою учётную запись нельзя отключить
		if ($id > 0 && $id === (int)$_SESSION['admin_id']) $isActive = 1;
		if ($id > 0) {
			if ($pass !== '') {
				q("UPDATE users SET login=?, pass_hash=?, perms=?, is_active=? WHERE id=?",
					[$login, password_hash($pass, PASSWORD_DEFAULT), $permsJson, $isActive, $id]);
			} else {
				q("UPDATE users SET login=?, perms=?, is_active=? WHERE id=?", [$login, $permsJson, $isActive, $id]);
			}
			flash('Администратор «' . $login . '» обновлён');
		} else {
			q("INSERT INTO users (login, pass_hash, perms, is_active, created_at) VALUES (?,?,?,?,?)",
				[$login, password_hash($pass, PASSWORD_DEFAULT), $permsJson, $isActive, now()]);
			$id = (int)last_id();
			flash('Администратор «' . $login . '» создан');
		}

		// если правили себя — права в текущей сессии меняются сразу
		if ($id === (int)$_SESSION['admin_id']) {
			$me = q1("SELECT * FROM users WHERE id=?", [$id]);
			if ($me && isset($me['is_active']) && !$me['is_active']) { session_destroy(); redirect('login.php'); }
		}
		redirect('users.php');
	}

	if ($a === 'delete') {
		$did = (int)($_POST['id'] ?? 0);
		if ($did === (int)$_SESSION['admin_id']) {
			flash('Нельзя удалить свою учётную запись', 'err');
		} else {
			$cur = q1("SELECT * FROM users WHERE id=?", [$did]);
			if ($cur && admin_is_full($cur)) {
				$others = (int)qv("SELECT COUNT(*) FROM users WHERE id<>? AND (perms IS NULL OR perms='' OR perms LIKE ?)", [$did, '%"*"%']);
				if ($others === 0) { flash('Это последний администратор с полным доступом', 'err'); redirect('users.php'); }
			}
			q("DELETE FROM users WHERE id=?", [$did]);
			flash('Администратор удалён');
		}
		redirect('users.php');
	}

	if ($a === 'toggle') {
		$did = (int)($_POST['id'] ?? 0);
		$cur = q1("SELECT * FROM users WHERE id=?", [$did]);
		if (!$cur) redirect('users.php');
		$newActive = empty($cur['is_active']) ? 1 : 0;
		if (admin_is_full($cur) && !$newActive) {
			$others = (int)qv("SELECT COUNT(*) FROM users WHERE id<>? AND (perms IS NULL OR perms='' OR perms LIKE ?)", [$did, '%"*"%']);
			if ($others === 0) { flash('Нельзя отключить последнего администратора с полным доступом', 'err'); redirect('users.php'); }
		}
		if ($did === (int)$_SESSION['admin_id'] && !$newActive) {
			flash('Нельзя отключить свою учётную запись', 'err');
		} else {
			q("UPDATE users SET is_active=? WHERE id=?", [$newActive, $did]);
			flash($newActive ? 'Учётная запись включена' : 'Учётная запись отключена');
		}
		redirect('users.php');
	}
}

$me = (int)$_SESSION['admin_id'];

if ($a === 'edit'):
	$u = $id ? q1("SELECT * FROM users WHERE id=?", [$id]) : null;
	if ($id && !$u) { flash('Администратор не найден', 'err'); redirect('users.php'); }
	$isFull = $u ? admin_is_full($u) : false;
	$curPerms = $u ? admin_perms($u) : [];
	admin_layout_start($u ? 'Редактирование администратора' : 'Новый администратор', 'users');
	$isSelf = $u && (int)$u['id'] === $me;
?>
<div class="panel">
	<h2><?= $u ? 'Администратор «' . e($u['login']) . '»' : 'Новый администратор' ?></h2>
	<form method="post" action="users.php">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="a" value="save">
		<input type="hidden" name="id" value="<?= $id ?>">
		<div class="user-form">
			<label>Логин * <input type="text" name="login" value="<?= e($u['login'] ?? '') ?>" required pattern="[A-Za-z0-9_.\-]{3,32}"></label>
			<label>Пароль<?= $u ? ' (оставьте пустым, чтобы не менять)' : ' *' ?>
				<input type="password" name="pass"<?= $u ? '' : ' required' ?> minlength="6" autocomplete="new-password"></label>
			<label class="check"><input type="checkbox" name="is_active" value="1"<?= (!$u || !empty($u['is_active'])) ? ' checked' : '' ?><?= $isSelf ? ' disabled' : '' ?>> Учётная запись активна</label>
		</div>

		<fieldset class="perms-box">
			<legend>Права доступа</legend>
			<label class="check perms-full"><input type="radio" name="full_access" value="1"<?= $isFull ? ' checked' : '' ?>> <strong>Полный доступ</strong> — все разделы, включая управление пользователями</label>
			<label class="check"><input type="radio" name="full_access" value=""<?= !$isFull ? ' checked' : '' ?>> <strong>Ограниченный доступ</strong> — только отмеченные разделы:</label>
			<div class="perms-groups">
				<?php foreach (admin_section_groups() as $group => $sections): ?>
				<div class="perms-group">
					<div class="perms-group-title"><?= e($group) ?></div>
					<?php foreach ($sections as $s): ?>
					<label class="check"><input type="checkbox" name="perms[]" value="<?= e($s) ?>"<?= in_array($s, $curPerms, true) ? ' checked' : '' ?>> <?= e(admin_sections()[$s]) ?></label>
					<?php endforeach; ?>
				</div>
				<?php endforeach; ?>
			</div>
			<p class="muted small">Редактор контента и шаблонов использует загрузку картинок — она доступна автоматически.</p>
		</fieldset>

		<div class="ta-l">
			<button class="btn btn-pri" type="submit"><?= $u ? 'Сохранить' : 'Создать' ?></button>
			<a class="btn" href="users.php">Назад</a>
		</div>
	</form>
</div>

<?php else:
	$rows = q("SELECT * FROM users ORDER BY id")->fetchAll();
	admin_layout_start('Пользователи', 'users');
?>
<p class="muted">Каждый администратор входит в панель под своим логином и видит только разрешённые разделы. Управлять пользователями может только администратор с полным доступом.</p>

<div class="panel">
	<div class="users-head">
		<h2>Администраторы (<?= count($rows) ?>)</h2>
		<a class="btn btn-pri" href="users.php?a=edit">+ Добавить администратора</a>
	</div>
	<table>
		<thead><tr><th>Логин</th><th>Права</th><th>Состояние</th><th>Создан</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($rows as $u):
			$isSelf = (int)$u['id'] === $me;
			$active = !isset($u['is_active']) || !empty($u['is_active']);
		?>
		<tr class="<?= $active ? '' : 'row-read' ?>">
			<td><strong><?= e($u['login']) ?></strong><?= $isSelf ? ' <span class="pill">вы</span>' : '' ?>
				<?php if ($u['id'] === 1): ?><span class="pill pill-ok">владелец</span><?php endif; ?></td>
			<td class="users-perms"><?= e(admin_perms_label($u)) ?></td>
			<td><?= $active ? '<span class="pill pill-ok">активен</span>' : '<span class="pill">отключён</span>' ?></td>
			<td class="muted"><?= e(substr((string)($u['created_at'] ?? ''), 0, 10)) ?></td>
			<td class="ta-r nowrap">
				<a class="btn btn-sm" href="users.php?a=edit&id=<?= (int)$u['id'] ?>">Изменить</a>
				<?php if (!$isSelf): ?>
				<form method="post" class="inline">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="toggle">
					<input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
					<button class="btn btn-sm" type="submit"><?= $active ? 'Отключить' : 'Включить' ?></button>
				</form>
				<form method="post" class="inline" onsubmit="return confirm('Удалить администратора «<?= e($u['login']) ?>»?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
				<?php endif; ?>
			</td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
<?php endif; ?>

<?php admin_layout_end(); ?>
