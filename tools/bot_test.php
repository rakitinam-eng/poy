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
$c = upd(msg($READER, '/start'));                      show('Э1: читатель впервые жмёт Старт', $c);
check($c[0][1]['text'] === 'Кто там?' && $c[0][1]['reply_markup']['keyboard'][0][0]['text'] === 'Свои!', 'стук «Кто там?» и кнопка «Свои!» внизу');
$c = upd(msg($READER, 'Свои!'));                       show('Читатель отвечает «Свои!»', $c);
check(!array_filter($c, function ($x) { return ($x[1]['chat_id'] ?? 0) == 111; }), 'Маше ничего не ушло');
check($c[1][0] === 'deleteMessage' && !empty($c[0][1]['reply_markup']['remove_keyboard']), 'кнопка внизу убрана');
$w = end($c); check($w[0] === 'sendPhoto' && strpos($w[1]['caption'], 'Добро пожаловать') === 0 && count($w[1]['reply_markup']['inline_keyboard'][0]) === 2, 'Э2: обложка, подпись, две кнопки');
$c = upd(msg($READER, '/start'));                      show('Повторный Старт', $c);
check($c[0][0] === 'sendPhoto', 'без стука — сразу Э2');
$c = upd(cb($READER, 'nav:read'));                     show('Читать', $c);
check($c[1][0] === 'editMessageReplyMarkup' && isset($c[1][1]['reply_markup']['inline_keyboard'][0][0]['url']), 'кнопки меняются на месте, электронная версия — ссылка');
$c = upd(cb($READER, 'nav:join'));                     show('Участвовать', $c);
check(count($c[1][1]['reply_markup']['inline_keyboard']) === 4, 'Э4: три пункта + назад');
$c = upd(cb($READER, 'afisha'));                       show('Афиша', $c);
$all = implode("\n", array_map(function ($x) { return $x[1]['text'] ?? ''; }, $c));
check(strpos($all, 'Leap') !== false && strpos($all, 'ДЕКАБРЬ') !== false, 'афиша с месяцами и событиями');
foreach ($c as $x) if (isset($x[1]['text'])) check(mb_strlen($x[1]['text']) < 4096, 'сообщение короче лимита Telegram (' . mb_strlen($x[1]['text']) . ')');
check(end($c)[1]['reply_markup']['inline_keyboard'][0][0]['callback_data'] === 'f:event', 'под афишей — «Подкинуть событие»');
$c = upd(cb($READER, 'f:dream'));                      show('Э4.1', $c);
check(end($c)[1]['reply_markup']['inline_keyboard'][0][0]['callback_data'] === 'go:join', 'Назад → Э4');
$c = upd(msg($READER, 'Мечтаю о столярной мастерской'));show('Читатель пишет мечту', $c);
check($c[0][0] === 'sendMessage' && $c[0][1]['chat_id'] == 111 && strpos($c[0][1]['text'], 'Запуск / мечта / история') !== false, 'Маше пришла карточка с пометкой');
check($c[1][0] === 'copyMessage' && $c[1][1]['chat_id'] == 111, 'и само сообщение');
check(end($c)[1]['chat_id'] == 222 && strpos(end($c)[1]['text'], 'Спасибо') === 0, 'читателю — спасибо');
$db = json_decode(file_get_contents("$dir/db.json"), true);
$key = array_key_last($db['map']); [$a, $mid] = explode(':', $key);
$c = upd(msg($READER, 'И фото потом пришлю'));        show('Второе сообщение подряд', $c);
check($c[0][0] === 'copyMessage' && end($c)[0] === 'setMessageReaction', 'без повторного спасибо, с реакцией');
$c = upd(msg($MASHA, 'Костя, круто! Возьмём в выпуск', ['reply_to_message' => ['message_id' => (int)$mid]])); show('Маша отвечает реплаем', $c);
check($c[0][1]['chat_id'] == 222 && strpos($c[0][1]['text'], 'Маша из СВОИ') !== false, 'ответ ушёл читателю');
$c = upd(cb($READER, 'f:print'));                      show('Э3.3 Бумажная версия', $c);
check(strpos(end($c)[1]['text'], 'чашечкой кофе') !== false && end($c)[1]['reply_markup']['inline_keyboard'][0][0]['callback_data'] === 'go:read', 'текст из сценария, Назад → Э3');
$c = upd(msg($READER, 'Хочу журнал в своё кафе'));    show('Место для журнала', $c);
check(strpos($c[0][1]['text'], 'Место для журнала') !== false, 'пометка «Место для журнала»');
$c = upd(cb($READER, 'go:read'));                      show('Назад → Э3 новым сообщением', $c);
check($c[1][0] === 'sendPhoto' && count($c[1][1]['reply_markup']['inline_keyboard']) === 4, 'обложка с кнопками Э3');
$c = upd(msg($READER, '/donate'));                     show('/donate', $c);
check(strpos($c[0][1]['text'], 'Спасибо до неба') === 0, '/donate → Э4.2');
$c = upd(['pre_checkout_query' => ['id' => 'pc1']]);   show('pre_checkout (на будущее)', $c);
$c = upd(msg($READER, '/start afisha'));               show('Диплинк /start afisha', $c);
$c = upd(msg($MASHA, '/stats'));                       show('/stats', $c);
$c = upd(msg($MASHA, '/broadcast', ['reply_to_message' => ['message_id' => 5]])); show('/broadcast', $c);
$c = upd(cb($MASHA, 'bc:yes:5'));                      show('Подтверждение рассылки', $c);
check(count(array_filter($c, function ($x) { return $x[0] === 'copyMessage'; })) === 1, 'разослано одному читателю (не себе)');
$c = upd(cb($READER, 'm:afisha'));                     show('Кнопка из старой версии бота', $c);
check($c[1][0] === 'sendPhoto', 'старые кнопки открывают Э2');

$b = new SvoiBot(svoi_config());
$late = $b->afishaMessages('2027-01-22'); $b->save();
check(strpos(implode('', $late), 'Leap') === false && strpos(implode('', $late), 'Venture') !== false, 'прошедшие события скрываются, идущие остаются');
$b = new SvoiBot(svoi_config()); $none = $b->afishaMessages('2027-03-01'); $b->save();
check(strpos($none[0], 'закончилась') !== false, 'после зимы — заглушка');

echo $ok ? "\nВСЁ ОК\n" : "\nЕСТЬ ОШИБКИ\n";
exec('rm -rf ' . escapeshellarg($dir));
exit($ok ? 0 : 1);
