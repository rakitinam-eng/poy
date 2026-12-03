<?php
// Локальная проверка бота без Telegram: php tools/bot_test.php
// Вызовы API пишутся в файл и печатаются.
$dir = sys_get_temp_dir() . '/svoi-bot-test-' . getmypid();
mkdir($dir);
$log = "$dir/api.log";
putenv("SVOI_BOT_DATA=$dir"); putenv("SVOI_BOT_MOCK=$log"); putenv('SVOI_BOT_ADMINS=@masha_admin');
date_default_timezone_set('Europe/Lisbon');
require __DIR__ . '/../svoi/bot/lib.php';

$MASHA = ['id' => 111, 'first_name' => 'Маша', 'username' => 'Masha_Admin'];
$READER = ['id' => 222, 'first_name' => 'Костя', 'username' => 'kiism'];
$n = 1;
function upd(array $u) {
  global $log; @unlink($log);
  $b = new SvoiBot(svoi_config()); $b->handle($u); $b->save();
  return array_map(function ($l) { return json_decode($l, true); }, is_file($log) ? file($log) : []);
}
function msg($from, $text, $extra = []) { global $n; return ['message' => array_merge(['message_id' => $n++, 'chat' => ['id' => $from['id'], 'type' => 'private'], 'from' => $from, 'text' => $text], $extra)]; }
function cb($from, $data) { global $n; return ['callback_query' => ['id' => 'q' . $n++, 'from' => $from, 'data' => $data, 'message' => ['message_id' => 1, 'chat' => ['id' => $from['id']]]]]; }
function show($title, $calls) {
  echo "\n=== $title\n";
  foreach ($calls as [$m, $p]) {
    $t = $p['text'] ?? ($p['title'] ?? '');
    echo "  $m → " . ($p['chat_id'] ?? '') . ': ' . str_replace("\n", ' ⏎ ', mb_substr($t, 0, 140)) . "\n";
  }
}
$ok = true;
function check($cond, $what) { global $ok; echo $cond ? "  ✓ $what\n" : "  ✗ $what\n"; if (!$cond) $ok = false; }

$c = upd(msg($MASHA, '/start'));                       show('Маша /start (становится админом)', $c);
$c = upd(msg($READER, '/start'));                      show('Читатель /start', $c);
check(count($c[0][1]['reply_markup']['inline_keyboard']) === 5, 'меню из 5 рядов');
$c = upd(cb($READER, 'm:afisha'));                     show('Афиша', $c);
$all = implode("\n", array_map(function ($x) { return $x[1]['text'] ?? ''; }, $c));
check(strpos($all, 'Leap') !== false && strpos($all, 'ДЕКАБРЬ') !== false, 'афиша с месяцами и событиями');
foreach ($c as $x) if (isset($x[1]['text'])) check(mb_strlen($x[1]['text']) < 4096, 'сообщение короче лимита Telegram (' . mb_strlen($x[1]['text']) . ')');
$c = upd(cb($READER, 'm:dream'));                      show('Кнопка «Запуск или мечта»', $c);
$c = upd(msg($READER, 'Мечтаю о столярной мастерской'));show('Читатель пишет мечту', $c);
check($c[0][0] === 'sendMessage' && $c[0][1]['chat_id'] == 111 && strpos($c[0][1]['text'], 'Запуск / мечта') !== false, 'Маше пришла карточка с пометкой');
check($c[1][0] === 'copyMessage' && $c[1][1]['chat_id'] == 111, 'и само сообщение');
check(end($c)[1]['chat_id'] == 222, 'читателю — спасибо');
$copyId = 1000 + 2; // id сообщения у Маши из мок-счётчика не важен: возьмём из базы
$db = json_decode(file_get_contents("$dir/db.json"), true);
$key = array_key_last($db['map']); [$a, $mid] = explode(':', $key);
$c = upd(msg($READER, 'И фото потом пришлю', []));     show('Второе сообщение подряд', $c);
check($c[0][0] === 'copyMessage' && end($c)[0] === 'setMessageReaction', 'без повторного спасибо, с реакцией');
$c = upd(msg($MASHA, 'Костя, круто! Возьмём в выпуск', ['reply_to_message' => ['message_id' => (int)$mid]])); show('Маша отвечает реплаем', $c);
check($c[0][1]['chat_id'] == 222 && strpos($c[0][1]['text'], 'Маша из СВОИ') !== false, 'ответ ушёл читателю');
$c = upd(cb($READER, 'm:donate'));                     show('Донат', $c);
$c = upd(cb($READER, 'star:150'));                     show('Счёт на 150 звёзд', $c);
check($c[1][0] === 'sendInvoice' && $c[1][1]['currency'] === 'XTR', 'счёт в звёздах');
$c = upd(['pre_checkout_query' => ['id' => 'pc1']]);   show('pre_checkout', $c);
$c = upd(msg($READER, '', ['successful_payment' => ['currency' => 'XTR', 'total_amount' => 150, 'telegram_payment_charge_id' => 'ch1']])); show('Оплата прошла', $c);
check(count($c) === 2, 'спасибо читателю и уведомление Маше');
$c = upd(msg($READER, '/start print'));                show('Диплинк /start print', $c);
$c = upd(msg($MASHA, '/stats'));                       show('/stats', $c);
$c = upd(msg($MASHA, '/broadcast', ['reply_to_message' => ['message_id' => 5]])); show('/broadcast', $c);
$c = upd(cb($MASHA, 'bc:yes:5'));                      show('Подтверждение рассылки', $c);
check(count(array_filter($c, function ($x) { return $x[0] === 'copyMessage'; })) === 1, 'разослано одному читателю (не себе)');
$c = upd(msg($READER, 'Привет без кнопки'));           show('Сообщение без кнопки (через 0 сек — тот же поток печатного)', $c);

$b = new SvoiBot(svoi_config());
$late = $b->afishaMessages('2027-01-22'); $b->save();
check(strpos(implode('', $late), 'Leap') === false && strpos(implode('', $late), 'Venture') !== false, 'прошедшие события скрываются, идущие остаются');
$b = new SvoiBot(svoi_config()); $none = $b->afishaMessages('2027-03-01'); $b->save();
check(strpos($none[0], 'закончилась') !== false, 'после зимы — заглушка');

echo $ok ? "\nВСЁ ОК\n" : "\nЕСТЬ ОШИБКИ\n";
exec('rm -rf ' . escapeshellarg($dir));
exit($ok ? 0 : 1);
