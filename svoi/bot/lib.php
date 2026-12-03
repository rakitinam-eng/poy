<?php
// Логика бота СВОИ. Совместимо с PHP 7.4+.

define('SVOI_DATA', getenv('SVOI_BOT_DATA') ?: __DIR__ . '/data');
const SVOI_FLOW_TTL = 600;      // 10 минут: следующие сообщения читателя идут с той же пометкой
const SVOI_MAP_LIMIT = 5000;    // сколько связок «сообщение у Маши → читатель» помнить

function svoi_config(): ?array {
  if (getenv('SVOI_BOT_MOCK')) {
    return ['token' => getenv('SVOI_BOT_TOKEN') ?: '1:TEST', 'admins' => getenv('SVOI_BOT_ADMINS') ?: ''];
  }
  $f = SVOI_DATA . '/config.php';
  if (!is_file($f)) return null;
  $c = require $f;
  return (is_array($c) && !empty($c['token'])) ? $c : null;
}

function svoi_log(string $kind, string $line): void {
  @file_put_contents(SVOI_DATA . "/$kind.log", date('Y-m-d H:i:s') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
}

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

class SvoiBot {
  private $cfg; private $t; private $admins; private $db; private $lock;
  private static $mockId = 1000;

  function __construct(array $cfg) {
    $this->cfg = $cfg;
    $this->t = require __DIR__ . '/texts.php';
    $this->admins = array_values(array_filter(array_map(function ($u) {
      return strtolower(ltrim(trim($u), '@'));
    }, explode(',', (string)($cfg['admins'] ?? '')))));
    if (!is_dir(SVOI_DATA)) @mkdir(SVOI_DATA, 0750, true);
    $this->lock = fopen(SVOI_DATA . '/db.json', 'c+');
    flock($this->lock, LOCK_EX);
    $raw = stream_get_contents($this->lock);
    $db = $raw ? json_decode($raw, true) : null;
    $this->db = is_array($db) ? $db : [];
    $this->db += ['users' => [], 'admins' => [], 'map' => [], 'stats' => []];
  }

  function save(): void {
    if (count($this->db['map']) > SVOI_MAP_LIMIT) {
      $this->db['map'] = array_slice($this->db['map'], -SVOI_MAP_LIMIT, null, true);
    }
    ftruncate($this->lock, 0); rewind($this->lock);
    fwrite($this->lock, json_encode($this->db, JSON_UNESCAPED_UNICODE));
    fflush($this->lock); flock($this->lock, LOCK_UN); fclose($this->lock);
  }

  // ───────────────────────── Telegram API ─────────────────────────
  function api(string $method, array $p = []) {
    $mock = getenv('SVOI_BOT_MOCK');
    if ($mock) {
      file_put_contents($mock, json_encode([$method, $p], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
      $fail = getenv('SVOI_BOT_MOCK_FAIL_CHAT');
      if ($fail && isset($p['chat_id']) && (string)$p['chat_id'] === $fail) return null;
      return ['message_id' => ++self::$mockId];
    }
    $ch = curl_init('https://api.telegram.org/bot' . $this->cfg['token'] . '/' . $method);
    curl_setopt_array($ch, [
      CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
      CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
      CURLOPT_POSTFIELDS => json_encode($p, JSON_UNESCAPED_UNICODE),
    ]);
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    if (empty($res['ok'])) {
      svoi_log('error', "$method: " . ($res['description'] ?? 'no response'));
      return null;
    }
    return $res['result'];
  }

  function send($chat, string $text, ?array $kb = null) {
    $p = ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML',
          'link_preview_options' => ['is_disabled' => true]];
    if ($kb) $p['reply_markup'] = ['inline_keyboard' => $kb];
    return $this->api('sendMessage', $p);
  }

  function react($chat, int $msgId, string $emoji = '👌'): void {
    $this->api('setMessageReaction', ['chat_id' => $chat, 'message_id' => $msgId,
      'reaction' => [['type' => 'emoji', 'emoji' => $emoji]]]);
  }

  // ───────────────────────── Разбор события ─────────────────────────
  function handle(array $u): void {
    if (isset($u['pre_checkout_query'])) {
      $this->api('answerPreCheckoutQuery', ['pre_checkout_query_id' => $u['pre_checkout_query']['id'], 'ok' => true]);
      return;
    }
    if (isset($u['my_chat_member'])) {
      $c = $u['my_chat_member']['chat']['id'];
      $st = $u['my_chat_member']['new_chat_member']['status'] ?? '';
      if (isset($this->db['users'][$c])) $this->db['users'][$c]['active'] = !in_array($st, ['kicked', 'left'], true);
      return;
    }
    if (isset($u['callback_query'])) { $this->onCallback($u['callback_query']); return; }
    $m = $u['message'] ?? null;
    if (!$m || ($m['chat']['type'] ?? '') !== 'private') return;
    $this->onMessage($m);
  }

  private function touchUser(array $from): array {
    $id = (string)$from['id'];
    $u = $this->db['users'][$id] ?? ['first' => time(), 'state' => null, 'state_at' => 0];
    $u['name'] = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''));
    $u['username'] = $from['username'] ?? '';
    $u['last'] = time();
    $u['active'] = true;
    $this->db['users'][$id] = $u;
    $un = strtolower($u['username']);
    if ($un && in_array($un, $this->admins, true)) $this->db['admins'][$un] = (int)$id;
    return $u;
  }

  private function isAdmin($chatId): bool {
    return in_array((int)$chatId, array_map('intval', $this->db['admins']), true);
  }

  private function stat(string $k): void { $this->db['stats'][$k] = ($this->db['stats'][$k] ?? 0) + 1; }

  private function onMessage(array $m): void {
    $chat = $m['chat']['id'];
    $this->touchUser($m['from']);

    if (isset($m['successful_payment'])) { $this->onPayment($m); return; }

    $text = $m['text'] ?? '';
    if ($text !== '' && $text[0] === '/') {
      $parts = preg_split('/\s+/', trim($text), 2);
      $cmd = strtolower(preg_replace('/@.*$/', '', substr($parts[0], 1)));
      $arg = $parts[1] ?? '';
      if ($this->isAdmin($chat) && $this->adminCommand($cmd, $m)) return;
      $this->command($chat, $cmd, $arg);
      return;
    }

    // Маша отвечает реплаем на сообщение читателя → ответ уходит читателю.
    if ($this->isAdmin($chat) && isset($m['reply_to_message'])) {
      $rid = (string)$m['reply_to_message']['message_id'];
      if (isset($this->db['map']["$chat:$rid"])) { $this->relayToReader($m, (int)$this->db['map']["$chat:$rid"]); return; }
    }
    // Э1 → Э2: ответ на «Кто там?» (кнопка «Свои!» или любой текст). Маше не пересылается.
    if (($this->db['users'][(string)$chat]['state'] ?? null) === 'knock') {
      $this->db['users'][(string)$chat]['knocked'] = true;
      $this->setState($chat, null);
      $this->stat('knock');
      $this->removeKeyboard($chat);
      $this->welcome($chat);
      return;
    }

    $this->fromReader($m);
  }

  private function command($chat, string $cmd, string $arg): void {
    $id = (string)$chat;
    if ($cmd === 'start') {
      $this->setState($chat, null);
      if ($arg !== '') { $this->db['users'][$id]['knocked'] = true; $this->stat("start_$arg"); $this->deep($chat, $arg); return; }
      if (empty($this->db['users'][$id]['knocked'])) { $this->stat('start_new'); $this->knock($chat); return; }
      $this->stat('start');
      $this->welcome($chat);
      return;
    }
    if ($cmd === 'menu')   { $this->setState($chat, null); $this->welcome($chat); return; }
    if ($cmd === 'afisha') { $this->afisha($chat); return; }
    if ($cmd === 'vypusk') { $this->vypuskMessage($chat); return; }
    if ($cmd === 'donate') { $this->flow($chat, 'partner'); return; }
    if ($cmd === 'write')  { $this->flow($chat, 'write'); return; }
    $this->welcome($chat);
  }

  // Диплинки t.me/svoi_pt_bot?start=<код> — сразу на нужный экран, без стука.
  private function deep($chat, string $arg): void {
    if ($arg === 'afisha') { $this->afisha($chat); return; }
    if ($arg === 'vypusk') { $this->vypuskMessage($chat); return; }
    if ($arg === 'donate') { $this->flow($chat, 'partner'); return; }
    if (isset($this->t['flows'][$arg])) { $this->flow($chat, $arg); return; }
    $this->welcome($chat, in_array($arg, ['read', 'join'], true) ? $arg : 'home');
  }

  private function b(string $k, string $data): array { return ['text' => $this->t['btn'][$k], 'callback_data' => $data]; }

  // Кнопки под обложкой: home = Э2, read = Э3, join = Э4.
  private function kb(string $level): array {
    if ($level === 'read') return [
      [['text' => $this->t['btn']['vypusk'], 'url' => $this->t['vypusk_url']]],
      [$this->b('afisha', 'afisha')],
      [$this->b('print', 'f:print')],
      [$this->b('back', 'nav:home')],
    ];
    if ($level === 'join') return [
      [$this->b('dream', 'f:dream')],
      [$this->b('partner', 'f:partner')],
      [$this->b('write', 'f:write')],
      [$this->b('back', 'nav:home')],
    ];
    return [[$this->b('read', 'nav:read'), $this->b('join', 'nav:join')]];
  }

  private function knock($chat): void {
    $this->setState($chat, 'knock');
    $this->api('sendMessage', ['chat_id' => $chat, 'text' => $this->t['knock'], 'reply_markup' => [
      'keyboard' => [[['text' => $this->t['knock_answer']]]], 'resize_keyboard' => true, 'one_time_keyboard' => true,
    ]]);
  }

  // Убрать кнопку «Свои!» снизу: служебное сообщение со снятием клавиатуры, которое сразу удаляется.
  private function removeKeyboard($chat): void {
    $r = $this->api('sendMessage', ['chat_id' => $chat, 'text' => '🚪', 'reply_markup' => ['remove_keyboard' => true]]);
    if ($r) $this->api('deleteMessage', ['chat_id' => $chat, 'message_id' => $r['message_id']]);
  }

  // Э2: обложка + подпись + кнопки.
  private function welcome($chat, string $level = 'home'): void {
    $kb = ['inline_keyboard' => $this->kb($level)];
    $r = $this->api('sendPhoto', ['chat_id' => $chat, 'photo' => $this->t['cover_url'],
      'caption' => $this->t['welcome'], 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
    if (!$r) $this->send($chat, $this->t['welcome'], $kb['inline_keyboard']);
  }

  private function vypuskMessage($chat): void {
    $this->send($chat, $this->t['vypusk'], [
      [['text' => $this->t['btn']['vypusk'], 'url' => $this->t['vypusk_url']]],
      [$this->b('back', 'go:read')],
    ]);
  }

  private function onCallback(array $q): void {
    $this->api('answerCallbackQuery', ['callback_query_id' => $q['id']]);
    $chat = $q['message']['chat']['id'] ?? $q['from']['id'];
    $mid = $q['message']['message_id'] ?? 0;
    $this->touchUser($q['from']);
    $data = $q['data'] ?? '';
    $this->stat('btn_' . preg_replace('/[^a-z_:]/', '', $data));
    if (strpos($data, 'nav:') === 0) {     // смена кнопок под обложкой (Э2 ↔ Э3 ↔ Э4)
      $this->setState($chat, null);
      $ok = $this->api('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $mid,
        'reply_markup' => ['inline_keyboard' => $this->kb(substr($data, 4))]]);
      if (!$ok) $this->welcome($chat, substr($data, 4));
      return;
    }
    if (strpos($data, 'go:') === 0) { $this->setState($chat, null); $this->welcome($chat, substr($data, 3)); return; }
    if (strpos($data, 'f:') === 0 && isset($this->t['flows'][substr($data, 2)])) { $this->flow($chat, substr($data, 2)); return; }
    if ($data === 'afisha') { $this->afisha($chat); return; }
    if (strpos($data, 'bc:') === 0 && $this->isAdmin($chat)) { $this->broadcastAnswer($chat, substr($data, 3), $mid); return; }
    $this->welcome($chat);                  // кнопки из старых версий бота
  }

  private function setState($chat, ?string $s): void {
    $this->db['users'][(string)$chat]['state'] = $s;
    $this->db['users'][(string)$chat]['state_at'] = $s ? time() : 0;
    $this->db['users'][(string)$chat]['said_thanks'] = false;
  }

  private function flow($chat, string $k): void {
    $this->setState($chat, $k);
    $this->send($chat, $this->t['flows'][$k]['prompt'], [[$this->b('back', 'go:' . $this->t['flows'][$k]['back'])]]);
  }

  // ───────────────────────── Афиша ─────────────────────────
  function afishaMessages(?string $today = null): array {
    $today = $today ?: date('Y-m-d');
    $events = require __DIR__ . '/afisha.php';
    $events = array_values(array_filter($events, function ($e) use ($today) { return ($e['to'] ?? $e['from']) >= $today; }));
    usort($events, function ($a, $b) { return strcmp($a['from'], $b['from']); });
    if (!$events) return [$this->t['afisha_empty']];

    $months = [1 => 'Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь'];
    $msgs = []; $cur = $this->t['afisha_head']; $month = '';
    foreach ($events as $e) {
      $mk = substr(max($e['from'], $today), 0, 7);
      $block = '';
      if ($mk !== $month) { $month = $mk; $block .= "\n\n<b>" . mb_strtoupper($months[(int)substr($mk, 5, 2)]) . "</b>"; }
      $host = preg_replace('#^https?://(www\.)?#', '', $e['url']);
      $host = mb_strlen($host) > 38 ? mb_substr($host, 0, 36) . '…' : $host;
      $block .= "\n\n<b>" . h($e['when']) . '</b> · ' . h($e['title'])
        . "\n" . h($e['place'])
        . (empty($e['note']) ? '' : "\n<i>" . h($e['note']) . '</i>')
        . "\n<a href=\"" . h($e['url']) . '">' . h($host) . '</a>';
      if (mb_strlen($cur . $block) > 3800) { $msgs[] = $cur; $cur = ltrim($block); } else { $cur .= $block; }
    }
    $msgs[] = $cur . "\n\n" . $this->t['afisha_foot'];
    return $msgs;
  }

  private function afisha($chat): void {
    $msgs = $this->afishaMessages();
    foreach ($msgs as $i => $text) {
      $this->send($chat, $text, $i === count($msgs) - 1 ? [[$this->b('event', 'f:event')], [$this->b('back', 'go:read')]] : null);
    }
  }

  // ───────────────────────── Донат ─────────────────────────
  private function onPayment(array $m): void {
    $p = $m['successful_payment'];
    $chat = $m['chat']['id'];
    $amount = $p['total_amount'] . ($p['currency'] === 'XTR' ? ' ⭐' : ' ' . $p['currency']);
    svoi_log('payments', "$chat $amount charge=" . ($p['telegram_payment_charge_id'] ?? ''));
    $this->stat('donations');
    $this->send($chat, $this->t['donate_thanks']);
    $this->notifyAdmins("💛 <b>Донат $amount</b>\nот " . $this->who($m['from']));
  }

  // ───────────────────────── Читатель → Маша ─────────────────────────
  private function who(array $from): string {
    $name = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')) ?: 'без имени';
    $s = '<a href="tg://user?id=' . (int)$from['id'] . '">' . h($name) . '</a>';
    if (!empty($from['username'])) $s .= ' @' . h($from['username']);
    return $s;
  }

  private function notifyAdmins(string $text): array {
    $sent = [];
    foreach (array_unique($this->db['admins']) as $a) {
      $r = $this->send($a, $text);
      if ($r) $sent[$a] = $r['message_id'];
    }
    if (!$sent) svoi_log('inbox', strip_tags($text));
    return $sent;
  }

  private function fromReader(array $m): void {
    $chat = $m['chat']['id'];
    $id = (string)$chat;
    $u = $this->db['users'][$id];
    $flow = $u['state'] ?? null;
    $fresh = $flow && (time() - ($u['state_at'] ?? 0)) < SVOI_FLOW_TTL;
    if (!$fresh) { $flow = 'write'; $this->setState($chat, 'write'); }
    $tag = $this->t['flows'][$flow]['tag'] ?? $this->t['flows']['write']['tag'];
    $this->stat("msg_$flow");

    $continued = !empty($this->db['users'][$id]['said_thanks']);
    if (!$continued) {
      $headers = $this->notifyAdmins("<b>" . h($tag) . "</b>\nот " . $this->who($m['from']) . "\n<i>Ответьте реплаем — ответ уйдёт читателю</i>");
      foreach ($headers as $a => $mid) $this->db['map']["$a:$mid"] = (int)$chat;
    }
    $delivered = false;
    foreach (array_unique($this->db['admins']) as $a) {
      $r = $this->api('copyMessage', ['chat_id' => $a, 'from_chat_id' => $chat, 'message_id' => $m['message_id']]);
      if ($r) { $this->db['map']["$a:" . $r['message_id']] = (int)$chat; $delivered = true; }
    }
    if (!$delivered) svoi_log('inbox', "$chat [$tag] " . ($m['text'] ?? $m['caption'] ?? '(медиа)'));

    $this->db['users'][$id]['state_at'] = time();
    if ($continued) { $this->react($chat, $m['message_id']); return; }
    $this->db['users'][$id]['said_thanks'] = true;
    $back = $this->t['flows'][$flow]['back'] ?? 'join';
    $this->send($chat, $this->t['thanks'], [[$this->b('back', "go:$back")]]);
  }

  // ───────────────────────── Маша → читатель ─────────────────────────
  private function relayToReader(array $m, int $reader): void {
    $admin = $m['chat']['id'];
    if (isset($m['text'])) {
      $ok = $this->send($reader, $this->t['reply_from_masha'] . "\n" . h($m['text']));
    } else {
      $ok = $this->send($reader, $this->t['reply_from_masha'])
        && $this->api('copyMessage', ['chat_id' => $reader, 'from_chat_id' => $admin, 'message_id' => $m['message_id']]);
    }
    if ($ok) { $this->react($admin, $m['message_id']); $this->stat('replies'); }
    else $this->send($admin, 'Не получилось доставить — возможно, читатель остановил бота.');
  }

  // ───────────────────────── Команды Маши ─────────────────────────
  private function adminCommand(string $cmd, array $m): bool {
    $chat = $m['chat']['id'];
    if ($cmd === 'help' || $cmd === 'admin') {
      $this->send($chat,
        "<b>Вы админ бота СВОИ</b>\n\n"
        . "• Сообщения читателей приходят сюда с пометкой. Ответьте на любое из них <b>реплаем</b> — ответ уйдёт читателю от имени «Маша из СВОИ».\n"
        . "• /stats — сколько читателей и что они нажимают.\n"
        . "• /broadcast — ответьте этой командой реплаем на своё сообщение (текст, фото…), и я предложу разослать его всем читателям.\n"
        . "• /menu — меню, как его видят читатели.");
      return true;
    }
    if ($cmd === 'stats') {
      $users = $this->db['users']; $active = 0; $week = 0;
      foreach ($users as $u) { if (!empty($u['active'])) $active++; if (($u['first'] ?? 0) > time() - 7 * 86400) $week++; }
      $s = $this->db['stats']; ksort($s);
      $lines = [];
      foreach ($s as $k => $v) $lines[] = h($k) . ": $v";
      $this->send($chat, "<b>Читателей:</b> " . count($users) . " (не остановили бота: $active, новых за неделю: $week)\n\n" . implode("\n", $lines));
      return true;
    }
    if ($cmd === 'broadcast') {
      if (!isset($m['reply_to_message'])) { $this->send($chat, 'Ответьте /broadcast реплаем на сообщение, которое надо разослать.'); return true; }
      $n = 0; foreach ($this->db['users'] as $id => $u) if (!empty($u['active']) && !$this->isAdmin($id)) $n++;
      $mid = $m['reply_to_message']['message_id'];
      $this->send($chat, "Разослать это сообщение <b>$n</b> читателям?",
        [[['text' => 'Да, разослать', 'callback_data' => "bc:yes:$mid"], ['text' => 'Отмена', 'callback_data' => 'bc:no']]]);
      return true;
    }
    return false;
  }

  private function broadcastAnswer($chat, string $data, int $promptId): void {
    if ($data === 'no') { $this->api('editMessageText', ['chat_id' => $chat, 'message_id' => $promptId, 'text' => 'Рассылку отменила.']); return; }
    if (strpos($data, 'yes:') !== 0) return;
    $mid = (int)substr($data, 4);
    $this->api('editMessageText', ['chat_id' => $chat, 'message_id' => $promptId, 'text' => 'Рассылаю…']);
    @set_time_limit(0);
    $ok = 0; $fail = 0;
    foreach ($this->db['users'] as $id => $u) {
      if (empty($u['active']) || $this->isAdmin($id)) continue;
      if ($this->api('copyMessage', ['chat_id' => $id, 'from_chat_id' => $chat, 'message_id' => $mid])) $ok++;
      else { $fail++; $this->db['users'][$id]['active'] = false; }
      usleep(50000);
    }
    $this->send($chat, "Готово: доставлено $ok" . ($fail ? ", не дошло $fail (остановили бота)" : '') . '.');
  }
}
