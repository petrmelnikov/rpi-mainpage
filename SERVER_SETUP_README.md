# Настройка сервера

Актуальная установка Docker-версии проекта с нуля находится в [README.md](README.md).

Если файлы хранятся на [внешнем SSD](#внешний-ssd), проверьте монтирование до установки. Если на хосте осталась служба `rpi-mainpage.service`, проверьте её командой `systemctl cat rpi-mainpage.service`. Только если она запускает старый PHP-сервер проекта, отключите её командой `sudo systemctl disable --now rpi-mainpage.service`.

После установки Docker Engine и Compose plugin включите автозапуск Docker и установите приложение.

```bash
sudo systemctl enable --now docker.service containerd.service
git clone https://github.com/petrmelnikov/rpi-mainpage.git /apps/rpi-mainpage
cd /apps/rpi-mainpage
cp .env.example .env
./scripts/server-install.sh
```

Для существующей установки см. [обновление и проверку автозапуска](README.md#автозапуск-после-перезагрузки).

## Внешний SSD

Панель запускается и без SSD. «Файлы» и очередь показывают сообщение о недоступном каталоге. При открытой вкладке браузер проверяет диск каждые пять секунд. Когда диск смонтирован и папка снова доступна, вкладка открывает прежний путь с сохранёнными поиском и сортировкой. Сервер проверяет диск при каждом запросе, даже если JavaScript отключён.

### Где хранить файлы

Оставьте `HOST_MEDIA_ROOT=/media` на постоянном разделе. Проект, настройки и `/media/.rpi-mainpage-data` должны оставаться доступными без SSD. Монтируйте диск **внутри** `/media`, например в `/media/usb_ssd`. В «Настройки → Каталог» выберите папку на этом диске, например `/media/usb_ssd/downloads`.

- В Linux `FILE_INDEX_MOUNT=auto` требует отдельную точку монтирования `/media/<имя>` для каталога под ней. Учитываются доступность папки, режим чтения и записи раздела и наличие блочного устройства. Сам `/media` для каталога со съёмным диском не подходит.
- Для вложенной точки монтирования укажите в `.env` её полный путь внутри контейнера, например `FILE_INDEX_MOUNT=/media/user/usb_ssd`. Каталог должен находиться на этом диске. Для путей за пределами `/media` в режиме `auto` проверяется только доступность папки.
- Только для постоянного хранилища можно явно отключить проверку монтирования через `FILE_INDEX_MOUNT=none`. Это снимает защиту от записи в пустую точку монтирования.
- Оставьте **пустую точку монтирования при снятом разделе** во владении `root:root` с правами `0755`. Убедитесь, что пользователи PHP и SSH не могут писать в неё или заменить её. Это дополнительная защита при отключении посреди операции. Смена прав при смонтированном SSD затронет сам диск.

### Автоматическое подключение в Ubuntu или Armbian

Если система уже монтирует SSD в одно и то же место при каждом подключении, переходите к проверке Docker. Иначе настройте это на хосте. Пример ниже использует ext4 и `/media/usb_ssd`. Подставьте реальный UUID, тип файловой системы и путь. Приложение проверяет точку монтирования, выбор диска по UUID выполняет хост.

1. Узнайте UUID раздела через `lsblk -f`. Создайте точку монтирования командой `sudo mkdir -p /media/usb_ssd`, если её ещё нет. Добавьте или исправьте единственную запись для этого раздела в `/etc/fstab`.

   ```fstab
   UUID=<UUID-раздела> /media/usb_ssd ext4 defaults,nofail,x-systemd.device-bound 0 2
   ```

   С [`nofail`](https://man7.org/linux/man-pages/man5/systemd.mount.5.html) загрузка продолжается без диска. Уберите зависимость Docker от этого SSD, если раньше задавали `RequiresMountsFor`, `ConditionPathIsMountPoint` или `x-systemd.before=docker.service`.

2. Чтобы поднимать раздел и при подключении после загрузки, добавьте в `/etc/udev/rules.d/99-rpi-mainpage-media.rules` правило для того же UUID. Имя службы монтирования для другого пути получите через `systemd-escape --path --suffix=mount /media/usb_ssd`.

   ```udev
   ACTION=="add", SUBSYSTEM=="block", ENV{ID_FS_UUID}=="<UUID-раздела>", TAG+="systemd", ENV{SYSTEMD_WANTS}+="media-usb_ssd.mount"
   ```

3. Проверьте конфигурацию и перечитайте правила. [SYSTEMD_WANTS](https://man7.org/linux/man-pages/man5/systemd.device.5.html) срабатывает при появлении устройства. Для уже подключённого SSD можно один раз выполнить `sudo systemctl start media-usb_ssd.mount` после успешной проверки.

   ```bash
   sudo findmnt --verify
   sudo systemctl daemon-reload
   sudo udevadm control --reload-rules
   ```

### Проверка Docker

На Linux команда `findmnt -T /media -o TARGET,PROPAGATION` должна показать `shared` для файловой системы, содержащей `/media`. При `MEDIA_BIND_PROPAGATION=rslave` [Docker передаёт события монтирования с хоста в контейнер](https://docs.docker.com/engine/storage/bind-mounts/#configure-bind-propagation). Если источник имеет режим `private`, настройте на хосте общий режим монтирования для родительского каталога до запуска контейнеров. Docker Desktop эту возможность не поддерживает. Для локальной разработки используйте `./scripts/dev-start.sh`.

После обновления Compose или `.env` один раз пересоздайте контейнеры через `./scripts/server-restart.sh`. Перезапуск при каждом подключении SSD не требуется. Сверьте UUID раздела и ответ приложения.

```bash
findmnt --mountpoint /media/usb_ssd -o SOURCE,UUID,TARGET,FSTYPE,OPTIONS
curl -fsS http://127.0.0.1/file-index/availability
```

Без диска ожидается `"available":false`, после монтирования — `"available":true`. Новые операции при недоступности получают HTTP 503. Задания, которые ещё не начались, ждут диска в очереди. Уже прерванные операции могут завершиться ошибкой. Проверьте результат перед повтором и всегда размонтируйте диск перед физическим отключением.
