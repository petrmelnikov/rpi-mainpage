#!/usr/bin/env node
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const template = fs.readFileSync(path.join(__dirname, '../templates/file_index.html.php'), 'utf8');
for (const match of template.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/g)) {
    new vm.Script(match[1], { filename: 'file_index.inline.js' });
}
const capabilities = template.slice(template.indexOf('    function mimeTypeWithCodecs('), template.indexOf('    function destroyHlsInstance('));
const start = template.slice(template.indexOf('    function setPlaybackMode('), template.indexOf('    // --- Backend media progress helpers'));
const errorStart = template.indexOf("mediaModalElement.addEventListener('error'");
const mediaError = template.slice(errorStart, template.indexOf("window.addEventListener('pagehide'", errorStart));

function fixture(nativeHls = false, mode = 'software-transcode') {
    const requests = [];
    const stopped = [];
    const timers = new Set();
    class Hls {
        static isSupported() { return true; }
        static Events = { ERROR: 'error' };
        static DefaultConfig = { fragLoadPolicy: { default: { maxLoadTimeMs: 120000, timeoutRetry: { maxNumRetry: 4 } } } };
        constructor(config) { this.config = config; }
        on() {}
        loadSource(url) { this.url = url; }
        attachMedia(media) { this.media = media; }
    }
    const context = vm.createContext({
        console, Hls, HLS_MIME_TYPE: 'application/vnd.apple.mpegurl', window: {}, navigator: {},
        currentMediaPath: '/movie.mkv', playbackRequestId: 1, currentMediaProgressRequest: Promise.resolve(22.5),
        playbackBadge: {}, playbackModeTimer: null, playbackAbortController: null, seekNotifyTimer: null,
        setTimeout(fn, delay, ...args) {
            const callback = () => fn(...args);
            timers.add(callback);
            return callback;
        },
        clearTimeout(callback) { timers.delete(callback); },
        activeTranscodeSessionId: 'old-session', hlsInstance: null, seekSequence: 0, player: {},
        mediaElement: {
            pause() {}, removeAttribute() {}, querySelectorAll() { return []; }, load() {},
            canPlayType(type) {
                if (type.startsWith('application/')) return nativeHls ? 'maybe' : '';
                return 'probably';
            }
        },
        destroyHlsInstance() {}, showPlaybackError() {},
        stopTranscodeSession(id) { stopped.push(id); return new Promise(() => {}); },
        async fetch(url, options) {
            requests.push({ url, body: JSON.parse(options.body) });
            return { ok: true, async json() { return { mode, sessionId: 'new-session', playlistUrl: '/playlist', startTime: 22.5, segmentWaitSeconds: 45 }; } };
        },
    });
    vm.runInContext(capabilities + start, context);
    return { context, requests, stopped, timers };
}

(async () => {
    const { context, requests, stopped } = fixture();
    await context.startHlsPlayback('/movie.mkv', 'Movie', 1);
    assert.equal(context.playbackBadge.textContent, 'HLS · Программное кодирование (libx264)');
    assert.equal(requests.length, 1);
    assert.equal(requests[0].body.startTime, 22.5, 'send saved position before starting worker');
    assert.equal(context.hlsInstance.config.startPosition, 22.5, 'Hls.js must start fetching at saved position');
    assert.equal(context.hlsInstance.config.fragLoadPolicy.default.maxTimeToFirstByteMs, 50000, 'wait for server generation before retrying');
    assert.equal(context.hlsInstance.config.fragLoadPolicy.default.maxLoadTimeMs, 120000, 'preserve remaining library policy');
    assert.deepEqual(stopped, ['old-session'], 'old stop request must not block new playback');
    const replaced = fixture();
    const replacement = { pause() {}, removeAttribute() {}, querySelectorAll() { return []; }, load() {} };
    replaced.context.player.media = replacement;
    await replaced.context.startHlsPlayback('/movie.mkv', 'Movie', 1);
    assert.equal(replaced.context.hlsInstance.media, replacement, 'attach to the current Plyr node after source replacement');

    const stale = fixture();
    let resolveProgress;
    stale.context.currentMediaProgressRequest = new Promise(resolve => { resolveProgress = resolve; });
    const pending = stale.context.startHlsPlayback('/movie.mkv', 'Movie', 1);
    stale.context.playbackRequestId = 2;
    stale.context.currentMediaPath = '/different.mkv';
    resolveProgress(22.5);
    await pending;
    assert.equal(stale.requests.length, 0, 'do not launch an abandoned selection after awaiting progress');

    const late = fixture();
    late.context.fetch = async () => {
        late.context.playbackRequestId = 2;
        return { ok: true, async json() { return { sessionId: 'late-session', playlistUrl: '/late' }; } };
    };
    await late.context.startHlsPlayback('/movie.mkv', 'Movie', 1);
    assert.ok(late.stopped.includes('late-session'), 'stop a session created after selection was abandoned');
    assert.equal(late.context.hlsInstance, null);

    const native = fixture(true, 'audio-transcode');
    await native.context.startHlsPlayback('/movie.mkv', 'Movie', 1);
    assert.equal(native.context.player.source.sources[0].type, 'application/vnd.apple.mpegurl');
    assert.equal(native.context.hlsInstance, null, 'native HLS must not attach Hls.js');
    assert.equal(native.context.playbackBadge.textContent, 'HLS · Аудио · Программно (AAC)', 'native HLS can still transcode audio');

    const webm = { source: { mime: 'video/webm', codecs: 'av01.0.08M.08, opus' }, audio: { codec: 'opus' } };
    const ipad = { userAgent: 'Mozilla/5.0 (iPad; CPU OS 17_4 like Mac OS X)' };
    const desktopIpad = { userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X)', platform: 'MacIntel', maxTouchPoints: 5 };
    for (const [device, plan, nativeHls, expectHls] of [
        [ipad, webm, true, true],
        [desktopIpad, webm, true, true],
        [{ ...desktopIpad, platform: '' }, webm, true, true],
        [{ userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X)' }, webm, true, true],
        [{ ...desktopIpad, maxTouchPoints: 0 }, webm, true, false],
        [{ userAgent: 'Android', maxTouchPoints: 5 }, webm, true, false],
        [ipad, webm, false, false],
        [ipad, { source: { mime: 'video/webm', codecs: 'av01.0.08M.08' }, audio: null }, true, false],
        [ipad, { source: { mime: 'video/mp4', codecs: 'avc1.64001f, mp4a.40.2' }, audio: { codec: 'aac' } }, true, false],
    ]) {
        const { context: ctx, requests } = fixture(nativeHls);
        ctx.navigator = device;
        ctx.getPlaybackPlan = async () => plan;
        ctx.currentMediaPath = 'downloads/example.' + plan.source.mime.split('/')[1];
        await ctx.selectVideoSource(ctx.currentMediaPath, ctx.currentMediaPath, 1);
        if (expectHls) {
            assert.equal(requests.length, 1, 'select a single HLS session for WebM/Opus on iOS');
            assert.equal(requests[0].url, '/file-index/transcode/start');
            assert.equal(requests[0].body.startTime, 22.5);
            assert.equal(ctx.player.source.sources[0].src, '/playlist', 'iPad WebM/Opus needs AAC even if canPlayType returns probably');
            assert.equal(ctx.hlsInstance, null);
        } else {
            assert.equal(requests.length, 0, 'keep supported files direct outside the iPad audio workaround');
            assert.match(ctx.player.source.sources[0].src, /^\/file-index\/stream\?/);
        }
    }

    const direct = fixture().context;
    for (const type of ['audio', 'video']) {
        direct.setDirectSource('file', 'file', type, type + '/mp4');
        assert.equal(direct.playbackBadge.textContent, 'Прямое воспроизведение');
    }

    let onError;
    direct.mediaModalElement = { addEventListener(event, handler) { onError = handler; } };
    direct.player.media = direct.mediaElement;
    direct.currentMediaType = 'video';
    direct.currentMediaName = 'Movie';
    direct.directFallbackAttempted = direct.isMediaReadyForSave = false;
    vm.runInContext(mediaError, direct);
    onError({ target: { tagName: 'SOURCE', parentElement: {} } });
    assert.equal(direct.playbackBadge.textContent, 'Прямое воспроизведение', 'ignore errors from replaced sources');
    onError({ target: { tagName: 'SOURCE', parentElement: direct.player.media } });
    assert.equal(direct.playbackBadge.textContent, 'Запуск HLS…');
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(direct.playbackBadge.textContent, 'HLS · Программное кодирование (libx264)', 'source errors must trigger HLS fallback');

    const remux = fixture(false, 'remux');
    await remux.context.startHlsPlayback('/movie.mkv', 'Movie', 1);
    assert.equal(remux.context.playbackBadge.textContent, 'HLS · Remux');
    assert.equal(remux.timers.size, 0, 'remux needs no polling');

    for (const session of [{ hardwareFailed: true, actualMode: 'hardware-transcode' }, { actualMode: 'software-transcode' }]) {
        const hardware = fixture(false, 'hardware-transcode');
        const { context: ctx, timers } = hardware;
        await ctx.startHlsPlayback('/movie.mkv', 'Movie', 1);
        assert.equal(ctx.playbackBadge.textContent, 'HLS · Проверка ускорения…', 'do not promise hardware based on the plan alone');
        ctx.fetch = async () => ({ async json() { return { session: { actualMode: 'hardware-transcode' } }; } });
        await ctx.playbackModeTimer();
        assert.equal(ctx.playbackBadge.textContent, 'HLS · Аппаратное кодирование (RKMPP)');
        ctx.fetch = async url => {
            assert.match(url, /status\?modeOnly=1&sessionId=new-session/);
            return { ok: true, async json() { return { session }; } };
        };
        await ctx.playbackModeTimer();
        assert.equal(ctx.playbackBadge.textContent, 'HLS · Программное кодирование (libx264)');
        assert.equal(timers.size, 0, 'stop polling on fallback');
    }

    const hybrid = fixture(true, 'hardware-transcode').context;
    await hybrid.startHlsPlayback('/movie.mkv', 'Movie', 1);
    hybrid.fetch = async () => ({ async json() { return { session: { actualMode: 'hybrid-transcode' } }; } });
    await hybrid.playbackModeTimer();
    assert.match(hybrid.playbackBadge.textContent, /Программное декодирование \/ аппаратное кодирование/);
    hybrid.fetch = async () => ({ async json() { return { session: { actualMode: 'software-transcode' } }; } });
    await hybrid.playbackModeTimer();
    assert.match(hybrid.playbackBadge.textContent, /Программное кодирование \(libx264\)/);

    const previous = fixture(false, 'hardware-transcode');
    await previous.context.startHlsPlayback('/movie.mkv', 'Movie', 1);
    previous.context.fetch = async () => ({ async json() { return { session: { hardwareFailed: true } }; } });
    const checking = previous.context.playbackModeTimer();
    void previous.context.releaseCurrentPlayback();
    assert.equal(previous.context.playbackBadge.hidden, true);
    previous.context.setDirectSource('other', 'other', 'video', 'video/mp4');
    await checking;
    assert.equal(previous.context.playbackBadge.textContent, 'Прямое воспроизведение', 'ignore stale hardware status');
    assert.equal(previous.timers.size, 0);
    previous.context.failPlayback('failed');
    assert.equal(previous.context.playbackBadge.textContent, 'Ошибка воспроизведения');

    const swipe = fixture(true);
    const ctx = swipe.context;
    await ctx.startHlsPlayback('/movie.mkv', 'Movie', 1);
    const seekStart = template.indexOf('    function notifyHlsSeek(');
    vm.runInContext(template.slice(seekStart, template.indexOf('    // Handle local video', seekStart)), ctx);
    ctx.notifyHlsSeek(18);
    ctx.notifyHlsSeek(62);
    ctx.notifyHlsSeek(1200);
    ctx.player.currentTime = 0;
    assert.equal(swipe.timers.size, 1, 'coalesce repeated touches during a pending seek');
    ctx.seekNotifyTimer();
    assert.equal(swipe.requests[1].body.time, 1200, 'send the last gesture position even if Safari still reports an old time');
    assert.equal(swipe.requests[1].body.sequence, 3);
    console.log('media player startup tests: OK');
})().catch(error => { console.error(error); process.exitCode = 1; });
