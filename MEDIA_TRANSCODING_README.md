# Совместимое с браузером транскодирование видео

Для форматов, которые браузер поддерживает самостоятельно, File Index сохраняет обычный HTTP Range endpoint `/file-index/stream`. Если контейнер или кодеки не поддерживаются, приложение создаёт приватную HLS-сессию и использует `jellyfin-ffmpeg` внутри контейнера `app`.

Jellyfin Server не устанавливается и не является runtime-зависимостью.

## Установка на Orange Pi 5 Plus

Полная установка описана в [README.md](README.md):

```bash
cp .env.example .env
./scripts/server-install.sh
```

Скрипты автоматически подключают `docker-compose.opi.yml`, если найдены `/dev/mpp_service`, `/dev/rga` и `/dev/mali0`. Явное управление находится в `.env`:

```dotenv
RPI_MAINPAGE_USE_OPI=auto
```

Аппаратный override передаёт в `app`:

- `/dev/dri`;
- `/dev/dma_heap`;
- `/dev/mali0`;
- `/dev/rga`;
- `/dev/mpp_service`.

При старте контейнер добавляет PHP-FPM пользователя в группы фактических GID этих устройств. Это учитывает различия групп между Ubuntu/Armbian на хосте и Debian внутри контейнера.

Образ закрепляет `jellyfin-ffmpeg 7.1.4-3` для arm64/amd64 и проверяет SHA256 официальных Debian-пакетов. На arm64 также устанавливается закреплённый Mali G610 userspace runtime для OpenCL tone mapping. Для обновления необходимо одновременно изменить версию и контрольные суммы в `docker/php/Dockerfile`; неверная сумма останавливает сборку.

## Проверка установки

```bash
./scripts/server-check.sh
```

Дополнительные команды:

```bash
docker compose -f docker-compose.yml -f docker-compose.opi.yml exec app ffmpeg -version
docker compose -f docker-compose.yml -f docker-compose.opi.yml exec app sh -lc 'ffmpeg -hide_banner -encoders 2>&1 | grep rkmpp'
docker compose -f docker-compose.yml -f docker-compose.opi.yml exec app sh -lc 'ffmpeg -hide_banner -filters 2>&1 | grep rkrga'
docker compose -f docker-compose.yml -f docker-compose.opi.yml exec app ls -l /dev/mpp_service /dev/rga /dev/dri /dev/mali0
```

Video Info и HLS используют одни и те же `/usr/local/bin/ffmpeg` и `/usr/local/bin/ffprobe`, указывающие на `/usr/lib/jellyfin-ffmpeg`. Параллельного Debian FFmpeg в образе нет.

## Выбор режима воспроизведения

1. Браузер запрашивает `/file-index/playback-plan`; `ffprobe` определяет контейнер, кодеки, профиль, bit depth, HDR и длительность. Метаданные кешируются между запросами с проверкой изменения файла и бинарника `ffprobe`.
2. JavaScript вызывает `canPlayType()` с MIME и codec string.
3. Поддерживаемое видео остаётся на прямом Range stream. Для WebM со звуком Opus на iPad и iPhone плеер сразу выбирает встроенный HLS с конвертацией звука в AAC, если браузер поддерживает HLS. При прямом воспроизведении картинка может идти без звука и без события ошибки. Скачивание сохраняет исходный WebM.
4. Для неподдерживаемого видео вызывается `/file-index/transcode/start` с сохранённой позицией. Первая обработка начинается с нужного сегмента, без предварительной подготовки начала фильма.
5. Safari/iOS/iPadOS использует встроенный HLS; остальные браузеры — закреплённый `hls.js`.
6. Если прямое воспроизведение было ошибочно признано доступным, событие `video.error` один раз переключает плеер на HLS.

Если Safari сообщает поддержку HEVC и HDR, сервер сохраняет исходный HEVC Main10/HDR10, выставляет тег `hvc1` для Apple HLS и при необходимости преобразует только звук в AAC. Для SDR-клиента используется аппаратная цепочка `RKMPP decode → RKRGA P010 → OpenCL tone map → RKMPP H.264 encode`.

Сервер выбирает один из режимов:

- `remux` — видео и AAC копируются, меняется только контейнер.
- `audio-transcode` — видео копируется, звук преобразуется в AAC.
- `hardware-transcode` — RKMPP декодирует исходное видео и кодирует H.264.
- `hybrid-transcode` — CPU декодирует AV1, RKMPP кодирует H.264.
- `software-transcode` — резервный `libx264` и AAC.

При ошибке запуска аппаратного декодера AV1 без тональной коррекции worker пробует программное декодирование с [аппаратным кодером H.264](https://github.com/nyanmisaka/ffmpeg-rockchip/wiki/Encoder). Если кодер тоже недоступен, worker переходит на `libx264`. Выбранный резервный режим сохраняется при перемотке. Причина последнего переключения доступна в `fallbackReason`.

В заголовке плеера **Native playback** означает прямую передачу файла. Для HLS плеер различает смену контейнера (**Remux**), перекодирование только звука (**Audio transcoding**) и три способа обработки видео.

| Индикатор | Декодирование | Кодирование |
| --- | --- | --- |
| Hardware (RKMPP) | RKMPP | RKMPP |
| Soft decode / Hardware encode | CPU | RKMPP |
| Soft (libx264) | CPU | CPU |

Пока worker запускается, плеер показывает **Checking hardware…**. Фактический режим берётся из `actualMode` через `/file-index/transcode/status` с параметром `modeOnly=1`. После запуска плеер проверяет аппаратный режим каждые пять секунд. При переходе на полностью программный режим опрос прекращается. Проверки не продлевают срок жизни сессии.

Для копирования видео из MKV границы сегментов берутся из `Cues` контейнера. Читаются только метаданные через `SeekHead`, без полного прохода по видеопакетам. Длительности в плейлисте соответствуют этим границам; при редких ключевых кадрах сегменты могут быть длиннее `MEDIA_HLS_SEGMENT_SECONDS`. При отсутствии пригодного индекса используется перекодирование с заданными границами (RKMPP, если доступен). Это также относится к HLS для других контейнеров, чей индекс пока не поддержан.

## HLS worker

PHP-FPM не удерживает FFmpeg внутри HTTP-запроса. Контроллер запускает отдельный CLI worker через:

```text
/usr/local/bin/php /app/scripts/media-transcode-worker.php
```

Worker публикует готовую пару init/fMP4 сразу после завершения сегмента, не дожидаясь всей группы. FFmpeg пишет в отдельный временный каталог; прерывание не изменяет уже опубликованные сегменты. Для копирования видео создаётся один сегмент между границами индекса, для перекодирования — небольшая группа.

При перемотке `/file-index/transcode/seek` даёт приоритет последней выбранной позиции. Запоздавшие запросы фрагментов Safari не прерывают обработку целевого пакета. В очереди остаются соседние фрагменты и максимум один дальний переход для клиентов, которые не отправляют явную команду перемотки. Если для того же сегмента запущен новый процесс, открытый HTTP-запрос продолжает ждать результат.

Каталог сессии:

```text
/media/.rpi-mainpage-data/transcodes/<session-id>/
```

Содержимое:

- `state.json` — состояние, выбранный и фактический режим, PID, очередь и ошибка;
- `worker-launch.log` — stdout/stderr detached worker до инициализации состояния;
- `worker.lock`, `state.lock` — защита от параллельного запуска;
- `command.jsonl` — журнал argv FFmpeg;
- `ffmpeg.log` — stderr FFmpeg;
- `init-*.mp4`, `segment-*.m4s` — готовые HLS-артефакты.

Nginx может читать каталоги сессий, но URL `/_internal/transcodes/` объявлен `internal`. Клиент получает файл только после проверки session ID и имени артефакта PHP-контроллером.

## Настройки

Изменяемые значения находятся в `.env`:

- `MEDIA_H264_BITRATE=6000k`;
- `MEDIA_SOFTWARE_MAX_HEIGHT=1080` ограничивает высоту выходного видео при декодировании на CPU, включая смешанный режим. Значение `0` сохраняет исходное разрешение. Ограничение не касается прямой передачи, копирования видео и полностью аппаратной обработки.
- `MEDIA_HLS_SEGMENT_SECONDS=4`;
- `MEDIA_HLS_BATCH_SEGMENTS=4`;
- `MEDIA_SEGMENT_WAIT_SECONDS=30`;
- `MEDIA_WORKER_IDLE_SECONDS=15`;
- `MEDIA_MAX_SESSIONS=3`;
- `MEDIA_SESSION_TTL_SECONDS=1800`.

Кеш `ffprobe` хранится в системном временном каталоге, действует 24 часа и сбрасывается при изменении файла или инструмента. Для недоступного/повреждённого кеша автоматически выполняется обычный `ffprobe`; ошибки анализа не кешируются.

Внутренние пути контейнера задаются в `docker-compose.yml` и обычно не требуют изменения:

- `MEDIA_FFMPEG_BIN=/usr/local/bin/ffmpeg`;
- `MEDIA_FFPROBE_BIN=/usr/local/bin/ffprobe`;
- `MEDIA_PHP_CLI_BIN=/usr/local/bin/php`;
- `MEDIA_TRANSCODE_DIR=/media/.rpi-mainpage-data/transcodes`.

## Диагностика проблем

Сначала выполните:

```bash
./scripts/server-check.sh
./scripts/server-logs.sh
```

Если плеер создал сессию, но она остаётся в `queued`:

```bash
find /media/.rpi-mainpage-data/transcodes -name state.json -exec grep -H -E '"status"|"workerPid"|"error"' {} \;
```

Затем откройте `worker-launch.log` соответствующей сессии. Если статус `failed`, проверьте `error`, `fallbackReason` и `ffmpeg.log`.

При ошибке `Failed to init MPP context` проверьте запуск декодера и кодера по отдельности. Команды ниже выполняются от пользователя PHP-FPM внутри контейнера `app`. Для первой команды задайте `INPUT` с путём к AV1-файлу внутри контейнера. Вывод идёт в пустой приёмник.

```bash
ffmpeg -v error -c:v av1_rkmpp -i "$INPUT" -map 0:v:0 -frames:v 1 -f null -
ffmpeg -v error -f lavfi -i testsrc2=s=1280x720,format=nv12 -frames:v 2 -c:v h264_rkmpp -f null -
```

Если декодер не запускается, проверьте доступ пользователя к устройствам из [конфигурации Rockchip для Docker](https://jellyfin.org/docs/general/post-install/transcoding/hardware-acceleration/rockchip/). Библиотека [Rockchip MPP](https://github.com/rockchip-linux/mpp/blob/develop/osal/mpp_soc.c) читает модель чипа из `/proc/device-tree/compatible`. Доступность файла внутри контейнера можно проверить командой `test -r /proc/device-tree/compatible`.

Проверить реальную загрузку блоков RK3588 во время воспроизведения:

```bash
sudo sh -c 'echo 1000 > /proc/mpp_service/load_interval'
sudo watch -n 1 cat /proc/mpp_service/load
```

В отдельном терминале:

```bash
sudo watch -n 1 cat /sys/kernel/debug/rkrga/load
```

## Ограничения

- Используется первая видео- и первая аудиодорожка.
- Субтитры в compatibility HLS пока не передаются.
- Точные границы remux зависят от ключевых кадров исходного видео.
- Независимые on-demand группы используют discontinuity; seek не требует обработки всего файла.
- Реальные RKMPP/RGA/OpenCL комбинации зависят от ядра и драйверов конкретного Orange Pi.

Локальные структурные проверки:

```bash
php scripts/test-media-transcoding.php
php scripts/test-media-playback.php
node scripts/test-media-player.js
docker compose config
docker compose -f docker-compose.yml -f docker-compose.opi.yml config
```

Проверка настоящих MKV с B-кадрами, редкими ключевыми кадрами, запуском с сохранённой позиции и перемоткой назад:

```bash
TEST_FFMPEG_BIN=/usr/local/bin/ffmpeg TEST_FFPROBE_BIN=/usr/local/bin/ffprobe php scripts/test-media-playback.php --ffmpeg
```

Тест создаёт небольшие временные файлы и проверяет независимое декодирование, точное число кадров и совпадение первого кадра с исходной позицией. RKMPP/OpenCL требует отдельной проверки на Orange Pi.
