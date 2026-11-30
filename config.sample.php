<?php
// Образец конфига OpenCat. Установщик создаёт config.php автоматически.
// Этот файл — только для справки, его можно удалить.

return [
	// Драйвер БД: 'mysql' или 'sqlite'
	'driver' => 'mysql',

	// Настройки MySQL (для driver = mysql)
	'host'   => 'localhost',
	'dbname' => 'opencat',
	'user'   => 'user',
	'pass'   => 'password',

	// Путь к файлу БД (для driver = sqlite), относительно корня сайта
	'sqlite_path' => 'data/site.sqlite',

	// Префикс имён таблиц (например 'oc_'). Пустая строка — без префикса.
	// Позволяет держать несколько сайтов в одной базе.
	'prefix' => '',

	// Показывать ошибки PHP на экране (только для отладки!)
	'debug' => false,
];
