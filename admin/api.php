<?php
// OpenCat — токены API: доступ для внешних инструментов и ИИ-агентов
require __DIR__ . '/_inc.php';

admin_guard('api');

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');
$newToken = null;

/** Все возможные права */
if (!function_exists('api_scope_list')) {
	function api_scope_list(): array {
		return [
			'read' => 'Чтение каталога, страниц, новостей',
			'write' => 'Создание, изменение и удаление контента',
			'media' => 'Загрузка и удаление изображений',
			'settings' => 'Чтение и изменение настроек сайта',
			'admin' => 'Заказы и сообщения (персональные данные)',
		];
	}
}

if (is_post()) {
	check_csrf();

	if ($a === 'create') {
		$name = trim((string)($_POST['name'] ?? ''));
		if ($name === '') { flash('Укажите название токена — для кого он', 'err'); redirect('api.php'); }

		$scopes = array_values(array_intersect(array_keys(api_scope_list()), (array)($_POST['scopes'] ?? [])));
		if (!$scopes) { flash('Отметьте хотя бы одно право', 'err'); redirect('api.php'); }

		// сам токен показываем один раз: в базе только его SHA-256
		$token = 'oc_' . bin2hex(random_bytes(24));
		q("INSERT INTO api_tokens (name, token_hash, scopes, is_active, created_at) VALUES (?,?,?,1,?)",
			[$name, hash('sha256', $token), json_encode($scopes), now()]);
		$_SESSION['api_new_token'] = ['token' => $token, 'name' => $name];
		flash('Токен создан — скопируйте его сейчас, позже он не показывается');
		redirect('api.php');
	}

	if ($a === 'toggle') {
		$id = (int)($_POST['id'] ?? 0);
		$row = q1("SELECT * FROM api_tokens WHERE id=?", [$id]);
		if ($row) {
			$active = empty($row['is_active']) ? 1 : 0;
			q("UPDATE api_tokens SET is_active=? WHERE id=?", [$active, $id]);
			flash($active ? 'Токен включён' : 'Токен отозван');
		}
		redirect('api.php');
	}

	if ($a === 'delete') {
		q("DELETE FROM api_tokens WHERE id=?", [(int)($_POST['id'] ?? 0)]);
		flash('Токен удалён');
		redirect('api.php');
	}
}

// одноразовый показ нового токена
if (!empty($_SESSION['api_new_token'])) {
	$newToken = $_SESSION['api_new_token'];
	unset($_SESSION['api_new_token']);
}

$tokens = q("SELECT * FROM api_tokens ORDER BY id DESC")->fetchAll();
$baseUrl = rtrim(site_url(), '/') . '/api';

admin_layout_start('API для агентов', 'api');
?>

<p class="muted">
	API позволяет управлять контентом и настройками снаружи — скриптом, ботом или ИИ-агентом.
	Запросы идут по адресу <code><?= e($baseUrl) ?></code>, доступ выдаётся токеном с нужными правами.
	Каждое действие проверяется: без права запрос отклоняется.
</p>

<?php if ($newToken): ?>
<div class="panel" style="border-color:#a7f3d0;background:#f0fdf4">
	<h2>Токен создан</h2>
	<p class="muted">Скопируйте сейчас — после перезагрузки страницы он больше не показывается.</p>
	<label>Для: <strong><?= e($newToken['name']) ?></strong></label>
	<input type="text" readonly value="<?= e($newToken['token']) ?>" onclick="this.select()"
		style="width:100%;font-family:ui-monospace,Consolas,monospace;font-size:13px;padding:10px">
	<p class="muted small">Пример проверки:</p>
	<pre class="update-report">curl -H "Authorization: Bearer <?= e($newToken['token']) ?>" <?= e($baseUrl) ?>/ping</pre>
</div>
<?php endif; ?>

<div class="panel">
	<h2>Новый токен</h2>
	<form method="post" action="api.php">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="a" value="create">
		<div class="user-form">
			<label>Для чего (название) <input name="name" placeholder="Например: агент-редактор" required></label>
		</div>
		<fieldset class="perms-box">
			<legend>Права токена</legend>
			<div class="perms-groups">
				<?php foreach (api_scope_list() as $code => $label): ?>
				<label class="check"><input type="checkbox" name="scopes[]" value="<?= e($code) ?>"
					<?= in_array($code, ['read', 'write', 'media'], true) ? 'checked' : '' ?>> <code><?= e($code) ?></code> — <?= e($label) ?></label>
				<?php endforeach; ?>
			</div>
			<p class="muted small">Начните с минимума: агенту для работы с товарами хватает read, write и media.</p>
		</fieldset>
		<button class="btn btn-pri" type="submit">Создать токен</button>
	</form>
</div>

<div class="panel">
	<h2>Токены (<?= count($tokens) ?>)</h2>
	<?php if ($tokens): ?>
	<table>
		<thead><tr><th>Название</th><th>Права</th><th>Состояние</th><th>Последний запрос</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($tokens as $t):
			$sc = json_decode((string)$t['scopes'], true) ?: [];
			$active = !empty($t['is_active']);
		?>
		<tr class="<?= $active ? '' : 'row-read' ?>">
			<td><strong><?= e($t['name']) ?></strong></td>
			<td class="users-perms"><?php foreach ($sc as $s): ?><code><?= e($s) ?></code> <?php endforeach; ?></td>
			<td><?= $active ? '<span class="pill pill-ok">активен</span>' : '<span class="pill">отозван</span>' ?></td>
			<td class="muted"><?= e($t['last_used_at'] ? substr((string)$t['last_used_at'], 0, 16) : '—') ?></td>
			<td class="ta-r nowrap">
				<form method="post" class="inline">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="toggle">
					<input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
					<button class="btn btn-sm" type="submit"><?= $active ? 'Отозвать' : 'Включить' ?></button>
				</form>
				<form method="post" class="inline" onsubmit="return confirm('Удалить токен «<?= e($t['name']) ?>»?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php else: ?>
	<p class="muted">Токенов пока нет.</p>
	<?php endif; ?>
</div>

<div class="panel">
	<h2>Как пользоваться</h2>
	<p class="muted">Полный список методов отдаётся по адресу <code><?= e($baseUrl) ?></code> без токена.
		Запросы с телом — JSON, ответы тоже JSON.</p>

	<h3 style="margin:14px 0 6px;font-size:14px">Примеры</h3>
	<pre class="update-report"># проверка связи
curl -H "Authorization: Bearer ТОКЕН" <?= e($baseUrl) ?>/ping

# список товаров раздела
curl -H "Authorization: Bearer ТОКЕН" "<?= e($baseUrl) ?>/products?category_id=1"

# создать товар
curl -X POST <?= e($baseUrl) ?>/products \
  -H "Authorization: Bearer ТОКЕН" -H "Content-Type: application/json" \
  -d '{"title":"Ящик 20×20","category_id":1,"price":450,"short_description":"Фанера","images":[]}'

# загрузить картинку и привязать к товару
curl -X POST <?= e($baseUrl) ?>/media \
  -H "Authorization: Bearer ТОКЕН" -F "file=@photo.jpg" -F "product_id=5"

# изменить настройки
curl -X PATCH <?= e($baseUrl) ?>/settings \
  -H "Authorization: Bearer ТОКЕН" -H "Content-Type: application/json" \
  -d '{"phone":"+7 900 000-00-00"}'</pre>

	<h3 style="margin:14px 0 6px;font-size:14px">Что важно</h3>
	<ul class="muted small" style="line-height:1.6;margin:0 0 0 18px;padding:0">
		<li>Токен передаётся в заголовке <code>Authorization: Bearer …</code>; в базе хранится только его хеш.</li>
		<li>Права ограничивают доступ: без <code>settings</code> нельзя менять настройки, без <code>admin</code> — читать заказы.</li>
		<li>После любых изменений кэш сайта очищается автоматически.</li>
		<li>Лимит — 600 запросов в минуту на токен. Отозванный токен перестаёт работать сразу.</li>
		<li>HTML в описаниях очищается так же, как при правке в админке.</li>
	</ul>
</div>

<?php admin_layout_end(); ?>
