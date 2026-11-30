# СВОИ — лендинг журнала

Страница: https://pointofyou.world/svoi/

- `svoi/` — сам сайт (index.html + img/).
- `.github/workflows/deploy-svoi.yml` — после каждого пуша в `main` копирует `svoi/` по SFTP в `/pointofyou/svoi` на хостинге IONOS. Ничего на хостинге не удаляет.
- Доступ к SFTP хранится в секретах репозитория: `SFTP_HOST`, `SFTP_USER`, `SFTP_PASSWORD` (Settings → Secrets and variables → Actions).
