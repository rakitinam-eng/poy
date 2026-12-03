<?php
// Вебхук телеграм-бота журнала СВОИ (@svoi_pt_bot).
// Telegram присылает сюда каждое событие; адрес: https://pointofyou.world/svoi/bot/hook.php
// Токен и админы — в data/config.php (его пишет GitHub Actions из секретов, в git его нет).

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');
date_default_timezone_set('Europe/Lisbon');

require __DIR__ . '/lib.php';

$cfg = svoi_config();
if (!$cfg) { http_response_code(503); exit; }

// Проверка, что запрос пришёл от Telegram: секрет вебхука = первые 32 символа sha256 от токена.
$expected = substr(hash('sha256', $cfg['token']), 0, 32);
$got = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!hash_equals($expected, $got)) { http_response_code(403); exit; }

$raw = file_get_contents('php://input');
$update = json_decode((string)$raw, true);
http_response_code(200);
if (!is_array($update)) exit;

try {
  $bot = new SvoiBot($cfg);
  $bot->handle($update);
  $bot->save();
} catch (Throwable $e) {
  svoi_log('error', get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getLine());
}
