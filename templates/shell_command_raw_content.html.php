<?php $isTopPage = rtrim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') === '/top'; ?>
<?php if (!$isTopPage): ?>
    <div class="page-heading">
        <h1>Обзор</h1>
        <button class="btn btn-outline-primary" id="system-info-retry" type="button" disabled>Обновить</button>
    </div>
    <div id="system-info-status" role="status" class="mb-3 text-secondary">Получаем данные…</div>
    <div class="row g-3">
        <?php foreach (['system' => 'Система', 'disks' => 'USB-накопители', 'temperature' => 'Температура SSD'] as $key => $title): ?>
            <div class="<?= $key === 'system' ? 'col-12' : 'col-md-6' ?>">
                <section class="card card-body h-100" data-metric="<?= $key ?>">
                    <h2 class="h5"><?= $title ?></h2>
                    <pre class="console-pre">…</pre>
                    <small class="text-secondary mt-2"></small>
                </section>
            </div>
        <?php endforeach; ?>
    </div>
    <details class="mt-4">
        <summary>Подробности</summary>
        <pre class="console-box console-pre mt-2" id="system-info-output"></pre>
    </details>
    <script>
    (() => {
        const status = document.getElementById('system-info-status');
        const output = document.getElementById('system-info-output');
        const retry = document.getElementById('system-info-retry');
        const cards = document.querySelectorAll('[data-metric]');
        async function refresh() {
            retry.disabled = true;
            status.className = 'mb-3 text-secondary';
            status.textContent = 'Получаем данные…';
            try {
                const response = await fetch('/system-info', {cache: 'no-store'});
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const {sections, lines} = await response.json();
                output.textContent = lines.join('\n');
                const time = new Date().toLocaleTimeString('ru-RU');
                let available = 0;
                for (const card of cards) {
                    const {ok, lines} = sections[card.dataset.metric];
                    const value = card.querySelector('pre');
                    const updated = card.querySelector('small');
                    if (ok) {
                        available++;
                        updated.textContent = 'Обновлено в ' + time;
                        value.textContent = lines.join('\n').replace(/\x1b\[[0-9;]*m/g, '').trim() || 'Накопители не подключены';
                    } else {
                        value.textContent = 'Нет данных';
                        if (updated.textContent) updated.textContent = updated.textContent.replace('Обновлено', 'Последние данные получены');
                    }
                }
                status.textContent = available === cards.length ? 'Данные обновлены' : available ? 'Часть данных недоступна' : 'Данные недоступны';
                status.className = 'mb-3 ' + (available === cards.length ? 'text-success' : 'text-warning-emphasis');
            } catch (error) {
                status.className = 'mb-3 text-danger';
                status.textContent = 'Не удалось обновить данные. Повторите попытку.';
                output.textContent = error.message;
                for (const card of cards) {
                    if (!card.querySelector('small').textContent) card.querySelector('pre').textContent = 'Нет данных';
                }
            } finally {
                retry.disabled = false;
            }
        }
        retry.addEventListener('click', refresh);
        refresh();
    })();
    </script>
<?php else: ?>
    <h1>Процессы</h1>
    <div class="mb-3 d-flex align-items-center gap-2 flex-wrap">
        <div class="btn-group" role="group" aria-label="Режим просмотра процессов">
            <a class="btn btn-outline-primary" id="top-static-mode" href="/top">Снимок</a>
            <a class="btn btn-outline-primary" id="top-live-mode" href="/top?mode=live">В реальном времени</a>
        </div>
        <span class="badge text-bg-secondary" id="top-live-status" role="status" aria-live="polite">Снимок процессов</span>
    </div>

    <?php
    /** @var array|string $shellCommandRawContent */
    $raw = is_array($shellCommandRawContent)
        ? implode("\n", $shellCommandRawContent)
        : (string)$shellCommandRawContent;

    // Simple ANSI to HTML converter with HTML escaping
    if (!function_exists('ansi_to_html')) {
        function ansi_to_html(string $text): string {
            $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            $fg = [
                30 => '#000000', 31 => '#AA0000', 32 => '#00AA00', 33 => '#AA5500',
                34 => '#0000AA', 35 => '#AA00AA', 36 => '#00AAAA', 37 => '#AAAAAA',
                90 => '#555555', 91 => '#FF5555', 92 => '#55FF55', 93 => '#FFFF55',
                94 => '#5555FF', 95 => '#FF55FF', 96 => '#55FFFF', 97 => '#FFFFFF',
            ];
            $bg = [
                40 => '#000000', 41 => '#AA0000', 42 => '#00AA00', 43 => '#AA5500',
                44 => '#0000AA', 45 => '#AA00AA', 46 => '#00AAAA', 47 => '#AAAAAA',
                100 => '#555555', 101 => '#FF5555', 102 => '#55FF55', 103 => '#FFFF55',
                104 => '#5555FF', 105 => '#FF55FF', 106 => '#55FFFF', 107 => '#FFFFFF',
            ];

            $result = '';
            $offset = 0;
            $current = [
                'color' => null,
                'background' => null,
                'bold' => false,
                'italic' => false,
                'underline' => false,
            ];
            $open = false;

            $pattern = "/\x1b\[((?:\d{1,3};?)+)m/"; // ESC[ ... m
            if (!preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
                return $text;
            }

            foreach ($matches[0] as $i => $match) {
                [$full, $pos] = $match;
                $codesStr = $matches[1][$i][0];

                // Append text before this escape
                $chunk = substr($text, $offset, $pos - $offset);
                $result .= $chunk;
                $offset = $pos + strlen($full);

                // Parse codes
                $codes = array_filter(
                    array_map('intval', explode(';', $codesStr)),
                    function ($c) use ($codesStr) { return $c !== 0 || $codesStr === '0'; }
                );
                if ($codes === []) {
                    $codes = [0];
                }

                foreach ($codes as $code) {
                    switch ($code) {
                        case 0: // reset
                            $current = [
                                'color' => null,
                                'background' => null,
                                'bold' => false,
                                'italic' => false,
                                'underline' => false,
                            ];
                            if ($open) { $result .= '</span>'; $open = false; }
                            break;
                        case 1: $current['bold'] = true; break;
                        case 3: $current['italic'] = true; break;
                        case 4: $current['underline'] = true; break;
                        case 22: $current['bold'] = false; break;
                        case 23: $current['italic'] = false; break;
                        case 24: $current['underline'] = false; break;
                        case 39: $current['color'] = null; break;
                        case 49: $current['background'] = null; break;
                        default:
                            if (isset($fg[$code])) { $current['color'] = $fg[$code]; }
                            if (isset($bg[$code])) { $current['background'] = $bg[$code]; }
                            break;
                    }
                }

                // Open/update span with current styles
                $styleParts = [];
                if ($current['color']) { $styleParts[] = 'color:' . $current['color']; }
                if ($current['background']) { $styleParts[] = 'background-color:' . $current['background']; }
                if ($current['bold']) { $styleParts[] = 'font-weight:bold'; }
                if ($current['italic']) { $styleParts[] = 'font-style:italic'; }
                if ($current['underline']) { $styleParts[] = 'text-decoration:underline'; }

                $style = implode(';', $styleParts);
                if ($open) { $result .= '</span>'; $open = false; }
                if ($style !== '') { $result .= '<span style="' . $style . '">'; $open = true; }
            }

            // Append the rest
            $result .= substr($text, $offset);
            if ($open) { $result .= '</span>'; }
            return $result;
        }
    }

    $html = ansi_to_html($raw);
    ?>

    <div class="console-box console-box-top">
        <pre class="console-pre" id="top-output" aria-live="off"><?= $html ?></pre>
    </div>
    <script>
        (function () {
            const params = new URLSearchParams(window.location.search);
            const liveMode = params.get('mode') === 'live';
            const staticButton = document.getElementById('top-static-mode');
            const liveButton = document.getElementById('top-live-mode');
            const status = document.getElementById('top-live-status');
            const output = document.getElementById('top-output');

            staticButton.classList.toggle('active', !liveMode);
            liveButton.classList.toggle('active', liveMode);

            if (!liveMode || !window.EventSource) {
                if (liveMode && !window.EventSource) {
                    status.className = 'badge text-bg-danger';
                    status.textContent = 'Браузер не поддерживает поток данных';
                }
                return;
            }

            status.className = 'badge text-bg-warning';
            status.textContent = 'Подключение…';

            const source = new EventSource('/top/live');
            source.addEventListener('snapshot', function (event) {
                try {
                    const snapshot = JSON.parse(event.data);
                    output.textContent = snapshot.output || '';
                    status.className = 'badge text-bg-success';
                    status.textContent = 'Обновлено в ' + new Date(snapshot.timestamp).toLocaleTimeString();
                } catch (error) {
                    status.className = 'badge text-bg-danger';
                    status.textContent = 'Не удалось прочитать данные';
                }
            });

            source.onerror = function () {
                status.className = 'badge text-bg-warning';
                status.textContent = 'Повторное подключение…';
            };

            window.addEventListener('pagehide', function () {
                source.close();
            }, {once: true});
        }());
    </script>
<?php endif; ?>
