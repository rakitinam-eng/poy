# СВОИ — лендинг журнала

Страница: https://pointofyou.world/svoi/

- `svoi/` — сам сайт (index.html + img/).
- `.github/workflows/deploy-svoi.yml` — после каждого пуша в `main` копирует `svoi/` по SFTP в `/pointofyou/svoi` на хостинге IONOS. Ничего на хостинге не удаляет.
- Доступ к SFTP хранится в секретах репозитория: `SFTP_HOST`, `SFTP_USER`, `SFTP_PASSWORD` (Settings → Secrets and variables → Actions).

## Бот @svoi_pt_bot

`svoi/bot/` — телеграм-бот журнала на PHP (вебхук `https://pointofyou.world/svoi/bot/hook.php`), выкладывается тем же workflow.

- Тексты и кнопки — `svoi/bot/texts.php`, афиша — `svoi/bot/afisha.php` (прошедшие события бот скрывает сам).
- Секреты репозитория: `BOT_TOKEN` (из BotFather) и `BOT_ADMINS` (ники в Telegram через запятую — кому приходят сообщения читателей). Workflow сам пишет `svoi/bot/data/config.php` и ставит вебхук.
- Админ один раз жмёт /start в боте — после этого сообщения читателей приходят ему; ответ реплаем уходит читателю. /help — команды админа (/stats, /broadcast).
- На хостинге в `svoi/bot/data/` (закрыто от веба): `db.json` (читатели), `error.log`, `inbox.log` (если админ ещё не нажал /start), `payments.log`.
- Проверка без Telegram: `php tools/bot_test.php`.
