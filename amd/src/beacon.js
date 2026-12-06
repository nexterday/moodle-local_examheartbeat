// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Runs in the learner's quiz page: sends the heartbeat and shows what proctors push.
 *
 * @module     local_examheartbeat/beacon
 * @copyright  2026 Nexterday
 * @author     Nexterday (https://github.com/Nexterday)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import * as Api from 'local_examheartbeat/api';
import {esc, makeT, dom, clamp} from 'local_examheartbeat/util';

const LOCK_Z = 2147483000;

/**
 * Starts the heartbeat on a quiz attempt page.
 *
 * @param {Object} cfg attemptid, interval, screenmode, shotinterval, cameramode and strings.
 */
export const init = (options) => {
    if (window.__ehbBeacon) {
        return;
    }
    window.__ehbBeacon = true;
    // Strings and settings travel in a data attribute, because they are too big for js_call_amd.
    let cfg = options || {};
    try {
        const holder = document.getElementById('ehb-beacon-config');
        cfg = {...cfg, ...JSON.parse((holder && holder.dataset.config) || '{}')};
    } catch (e) {
        // Fall back to what was passed directly.
    }
    const t = makeT(cfg.strings || {});
    const interval = clamp(cfg.interval || 15, 5, 120) * 1000;

    const state = {
        queue: [],
        lastInput: Date.now(),
        maxLag: 0,
        latency: 0,
        battery: -1,
        charging: -1,
        screen: 0,
        camera: 0,
        stream: null,
        cameraStream: null,
        busy: false,
        stopped: false,
        shotTimer: null,
        locked: false,
        shown: new Set(),
    };

    const clientId = (() => {
        const fresh = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');
        try {
            let id = window.localStorage.getItem('ehb_client');
            if (!id) {
                id = fresh();
                window.localStorage.setItem('ehb_client', id);
            }
            return id;
        } catch (e) {
            return fresh();
        }
    })();

    const push = (type, detail = '') => {
        if (state.queue.length < 60) {
            state.queue.push({type, detail: String(detail).slice(0, 200), at: Date.now()});
        }
    };

    // Watching the page. Nothing here reads what the learner types or answers.
    document.addEventListener('visibilitychange', () => {
        push(document.hidden ? 'tabhidden' : 'tabvisible');
        if (!document.hidden) {
            beat();
        }
    });
    window.addEventListener('blur', () => push('blur'));
    window.addEventListener('focus', () => push('focus'));
    ['copy', 'cut', 'paste'].forEach((name) => document.addEventListener(name, () => push(name)));
    document.addEventListener('contextmenu', () => push('contextmenu'));
    document.addEventListener('keyup', (e) => {
        if (e.key === 'PrintScreen') {
            push('printscreen');
        }
    });
    document.addEventListener('fullscreenchange', () => push(document.fullscreenElement ? 'fullscreenenter' : 'fullscreenexit'));
    window.addEventListener('offline', () => push('offline'));
    window.addEventListener('online', () => {
        push('online');
        beat();
    });
    ['mousemove', 'keydown', 'pointerdown', 'scroll', 'touchstart'].forEach((name) =>
        window.addEventListener(name, () => {
            state.lastInput = Date.now();
        }, {passive: true, capture: true}));

    try {
        const nav = performance.getEntriesByType('navigation')[0];
        const key = `ehb_seen_${cfg.attemptid}`;
        if (nav && nav.type === 'reload' && window.sessionStorage.getItem(key)) {
            push('reload');
        }
        window.sessionStorage.setItem(key, '1');
    } catch (e) {
        // Reload detection is best effort.
    }

    // A browser that freezes cannot report it, but it notices when its own timer arrives late.
    let expected = Date.now() + 1000;
    setInterval(() => {
        const now = Date.now();
        state.maxLag = Math.max(state.maxLag, now - expected);
        expected = now + 1000;
    }, 1000);

    if (navigator.getBattery) {
        navigator.getBattery().then((battery) => {
            const read = () => {
                state.battery = Math.round(battery.level * 100);
                state.charging = battery.charging ? 1 : 0;
            };
            read();
            battery.addEventListener('levelchange', read);
            battery.addEventListener('chargingchange', read);
        }).catch(() => null);
    }

    const page = () => {
        const params = new URLSearchParams(window.location.search);
        if (document.body.id === 'page-mod-quiz-summary') {
            return 9000;
        }
        return parseInt(params.get('page') || '0', 10) || 0;
    };

    const metrics = () => {
        const buttons = document.querySelectorAll('.qn_buttons .qnbutton');
        const answered = document.querySelectorAll('.qn_buttons .qnbutton.answersaved, .qn_buttons .qnbutton.complete').length;
        const conn = navigator.connection || {};
        const m = {
            page: page(),
            answered: buttons.length ? answered : -1,
            total: buttons.length,
            visible: document.hidden ? 0 : 1,
            focused: document.hasFocus() ? 1 : 0,
            idle: Math.round((Date.now() - state.lastInput) / 1000),
            fullscreen: document.fullscreenElement ? 1 : 0,
            screenstate: state.screen,
            battery: state.battery,
            charging: state.charging,
            net: conn.effectiveType || '',
            latency: state.latency,
            lag: state.maxLag,
            camera: state.camera,
        };
        state.maxLag = 0;
        return m;
    };

    // Dialogs and messages.
    const layer = dom('<div class="ehb-stu" data-region="ehb-student"></div>');
    document.body.appendChild(layer);
    const badge = dom(`<div class="ehb-stu-badge" role="status"><span class="ehb-dot ehb-dot-live"></span> ${esc(t('stu_badge'))}
        <button type="button" class="ehb-stu-help" data-action="help">${esc(t('stu_help'))}</button></div>`);
    layer.appendChild(badge);

    const level = (name) => (['info', 'warning', 'critical'].includes(name) ? name : 'info');

    const showMessage = (command) => {
        let payload = {};
        try {
            payload = JSON.parse(command.payload);
        } catch (e) {
            return;
        }
        const ack = async(node) => {
            node.remove();
            if (payload.requireack || payload.style === 'modal') {
                try {
                    await Api.ackCommand(command.id);
                } catch (e) {
                    // The proctor will see it as unconfirmed, and the learner has read it.
                }
            }
        };
        const style = ['toast', 'drawer', 'modal'].includes(payload.style) ? payload.style : 'drawer';
        const needsButton = payload.requireack || style === 'modal';
        const node = dom(`<div class="ehb-stu-msg ehb-stu-${style} ehb-lvl-${level(payload.level)}"
            role="${style === 'modal' || payload.level === 'critical' ? 'alertdialog' : 'status'}" aria-live="assertive"
            ${style === 'modal' ? 'aria-modal="true"' : ''} tabindex="-1">
            <div class="ehb-stu-msg-head"><i class="fa-solid ${payload.level === 'critical' ? 'fa-triangle-exclamation' :
                (payload.level === 'warning' ? 'fa-circle-exclamation' : 'fa-circle-info')}" aria-hidden="true"></i>
                <strong>${esc(payload.subject || t('stu_message'))}</strong>
                ${needsButton ? '' : `<button type="button" class="ehb-stu-x" aria-label="${esc(t('stu_dismiss'))}">&times;</button>`}</div>
            <div class="ehb-stu-msg-body"></div>
            ${needsButton ? `<div class="ehb-stu-msg-foot"><button type="button" class="btn btn-primary">${esc(t('stu_understood'))}</button></div>` : ''}
        </div>`);
        node.querySelector('.ehb-stu-msg-body').textContent = payload.body || '';
        if (style === 'modal') {
            const back = dom('<div class="ehb-stu-back"></div>');
            layer.appendChild(back);
            const done = node.remove.bind(node);
            node.remove = () => {
                back.remove();
                done();
            };
        }
        layer.appendChild(node);
        node.focus();
        const button = node.querySelector('.btn');
        if (button) {
            button.addEventListener('click', () => ack(node));
        }
        const close = node.querySelector('.ehb-stu-x');
        if (close) {
            close.addEventListener('click', () => ack(node));
        }
        if (style === 'toast' && !needsButton) {
            setTimeout(() => node.isConnected && node.remove(), 14000);
        }
    };

    // The lock stops everything behind it with the inert attribute, so keyboard and screen readers are held too.
    // A block uses the same screen with different words, and the learner has no way to dismiss either.
    let lockNode = null;
    let inertTargets = [];
    const setLocked = (locked, message, reason = 'proctor') => {
        const titles = {screen: t('stu_screen_title'), blocked: t('stu_blocked_title'), proctor: t('stu_locked')};
        const texts = {screen: t('stu_screen_text'), blocked: t('stu_blocked_text'), proctor: t('stu_locked_text')};
        const icons = {screen: 'fa-display', blocked: 'fa-hand', proctor: 'fa-lock'};
        if (locked && !lockNode) {
            lockNode = dom(`<div class="ehb-stu-lock" role="alertdialog" aria-modal="true" aria-live="assertive"
                style="z-index:${LOCK_Z}" tabindex="-1"><div class="ehb-stu-lock-box">
                <i class="fa-solid fa-2x" data-region="lock-icon" aria-hidden="true"></i>
                <h2 data-region="lock-title"></h2>
                <p data-region="lock-text"></p><div data-region="lock-actions"></div></div></div>`);
            // Everything on the page except this plugin's own layer, so a message can still be confirmed during a lock.
            inertTargets = Array.from(document.body.children).filter((el) => !el.matches('script, style, link, [data-region="ehb-student"]') &&
                !el.hasAttribute('inert'));
            document.body.appendChild(lockNode);
            inertTargets.forEach((el) => el.setAttribute('inert', ''));
            lockNode.focus();
        }
        if (lockNode && locked) {
            lockNode.dataset.reason = reason;
            lockNode.querySelector('[data-region="lock-icon"]').className = `fa-solid fa-2x ${icons[reason] || icons.proctor}`;
            lockNode.querySelector('[data-region="lock-title"]').textContent = titles[reason] || titles.proctor;
            lockNode.querySelector('[data-region="lock-text"]').textContent = message || texts[reason] || texts.proctor;
        }
        if (!locked && lockNode) {
            lockNode.remove();
            lockNode = null;
            inertTargets.forEach((el) => el.removeAttribute('inert'));
            inertTargets = [];
        }
        return lockNode;
    };

    // Screen sharing, with consent every time.
    const video = document.createElement('video');
    video.muted = true;
    video.playsInline = true;
    const capture = async(reason) => {
        if (!state.stream || state.screen !== 2 || !video.videoWidth) {
            return;
        }
        const scale = Math.min(1, 1280 / video.videoWidth);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
        const image = canvas.toDataURL('image/jpeg', 0.5).split(',')[1];
        try {
            await Api.uploadScreenshot(cfg.attemptid, image, reason, canvas.width, canvas.height);
        } catch (e) {
            // A rejected screenshot (too soon, too large) is not worth interrupting an exam for.
        }
    };

    const stopShot = () => {
        clearInterval(state.shotTimer);
        state.shotTimer = null;
    };

    const startSharing = async() => {
        try {
            const stream = await navigator.mediaDevices.getDisplayMedia({video: {displaySurface: 'monitor'}, audio: false});
            const track = stream.getVideoTracks()[0];
            state.stream = stream;
            video.srcObject = stream;
            await video.play();
            state.screen = 2;
            push('screenshare_started');
            const surface = (track.getSettings() || {}).displaySurface;
            if (surface && surface !== 'monitor') {
                state.screen = 4;
                push('screenshare_partial', surface);
            }
            track.addEventListener('ended', () => {
                state.stream = null;
                state.screen = 3;
                stopShot();
                push('screenshare_stopped');
                beat();
                if (cfg.screenmode >= 3) {
                    askScreen();
                }
            });
            if (cfg.shotinterval > 0) {
                stopShot();
                state.shotTimer = setInterval(() => capture('periodic'), cfg.shotinterval * 1000);
                setTimeout(() => capture('periodic'), 2500);
            }
            if (cfg.screenmode >= 3) {
                setLocked(false);
            }
            const card = layer.querySelector('.ehb-stu-consent');
            if (card) {
                card.remove();
            }
            beat();
            return true;
        } catch (e) {
            state.screen = 1;
            push('screenshare_declined', e && e.name ? e.name : '');
            beat();
            return false;
        }
    };

    function askScreen() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
            return;
        }
        const enforced = cfg.screenmode >= 3;
        if (enforced) {
            const lock = setLocked(true, t('stu_screen_text'), 'screen');
            if (lock && !lock.querySelector('[data-action="share"]')) {
                lock.querySelector('[data-region="lock-actions"]').innerHTML =
                    `<button type="button" class="btn btn-primary" data-action="share">${esc(t('stu_share'))}</button>`;
            }
            return;
        }
        if (layer.querySelector('.ehb-stu-consent')) {
            return;
        }
        const card = dom(`<div class="ehb-stu-consent" role="dialog" aria-label="${esc(t('stu_screen_title'))}">
            <strong>${esc(t('stu_screen_title'))}</strong><p>${esc(t('stu_consent'))}</p>
            <div><button type="button" class="btn btn-sm btn-primary" data-action="share">${esc(t('stu_share'))}</button>
            ${cfg.screenmode === 1 ? `<button type="button" class="btn btn-sm btn-outline-secondary" data-action="skip">${esc(t('stu_skip'))}</button>` : ''}</div></div>`);
        layer.appendChild(card);
    }

    // Camera liveness: the camera is kept open so it can be seen to work. No picture ever leaves the device.
    const startCamera = async() => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            state.camera = 3;
            return;
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({video: {width: 160, height: 120}, audio: false});
            state.cameraStream = stream;
            state.camera = 1;
            push('camera_ok');
            const preview = dom('<video class="ehb-stu-cam" muted playsinline autoplay></video>');
            preview.srcObject = stream;
            layer.appendChild(preview);
            stream.getVideoTracks()[0].addEventListener('ended', () => {
                state.camera = 4;
                push('camera_lost');
                beat();
            });
        } catch (e) {
            state.camera = e && e.name === 'NotFoundError' ? 3 : 2;
            push('camera_denied', e && e.name ? e.name : '');
        }
        beat();
    };

    layer.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-action]');
        if (!button) {
            return;
        }
        if (button.dataset.action === 'share') {
            await startSharing();
        } else if (button.dataset.action === 'skip') {
            const card = layer.querySelector('.ehb-stu-consent');
            if (card) {
                card.remove();
            }
            state.screen = 1;
            push('screenshare_declined', 'skipped');
        } else if (button.dataset.action === 'help') {
            if (layer.querySelector('.ehb-stu-helpbox')) {
                return;
            }
            const box = dom(`<div class="ehb-stu-helpbox" role="dialog" aria-label="${esc(t('stu_help'))}">
                <label for="ehb-help-text">${esc(t('stu_help_prompt'))}</label>
                <textarea id="ehb-help-text" class="form-control" maxlength="180" rows="3"></textarea>
                <div><button type="button" class="btn btn-sm btn-primary" data-action="sendhelp">${esc(t('stu_help_send'))}</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-action="cancelhelp">${esc(t('stu_cancel'))}</button></div></div>`);
            layer.appendChild(box);
            box.querySelector('textarea').focus();
        } else if (button.dataset.action === 'sendhelp') {
            const box = button.closest('.ehb-stu-helpbox');
            push('helprequest', box.querySelector('textarea').value || t('stu_help'));
            box.remove();
            beat();
            const ok = dom(`<div class="ehb-stu-msg ehb-stu-toast ehb-lvl-info" role="status"><strong>${esc(t('stu_help_sent'))}</strong></div>`);
            layer.appendChild(ok);
            setTimeout(() => ok.remove(), 6000);
        } else if (button.dataset.action === 'cancelhelp') {
            button.closest('.ehb-stu-helpbox').remove();
        }
    });

    // The heartbeat itself.
    let timer = null;
    const schedule = () => {
        clearTimeout(timer);
        if (!state.stopped) {
            timer = setTimeout(beat, interval * (0.9 + Math.random() * 0.2));
        }
    };

    async function beat() {
        if (state.busy || state.stopped) {
            return;
        }
        state.busy = true;
        clearTimeout(timer);
        const now = Date.now();
        const batch = state.queue.splice(0, 25).map((e) => ({
            type: e.type, detail: e.detail, offset: Math.max(0, Math.round((now - e.at) / 1000)),
        }));
        const started = performance.now();
        try {
            const response = await Api.beat(cfg.attemptid, clientId, metrics(), batch);
            state.latency = Math.round(performance.now() - started);
            if (!response.ok) {
                state.stopped = true;
                badge.remove();
                return;
            }
            if (response.locked) {
                state.locked = true;
                setLocked(true, response.lockmessage, response.blocked ? 'blocked' : 'proctor');
            } else if (state.locked) {
                state.locked = false;
                setLocked(false);
            }
            JSON.parse(response.commands || '[]').forEach((command) => {
                if (state.shown.has(command.id)) {
                    return;
                }
                state.shown.add(command.id);
                if (command.type === 'message') {
                    showMessage(command);
                } else if (command.type === 'snapshot') {
                    capture('requested');
                }
            });
        } catch (e) {
            state.queue.unshift(...batch.map((b) => ({type: b.type, detail: b.detail, at: now - b.offset * 1000})));
            state.queue.length = Math.min(state.queue.length, 60);
        } finally {
            state.busy = false;
            schedule();
        }
    }

    if (cfg.screenmode >= 1) {
        askScreen();
    }
    if (cfg.cameramode >= 1) {
        startCamera();
    }
    beat();
};
