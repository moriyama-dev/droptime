/*
 * グラフと帯の動きを「画面に入ったとき」に再生する。
 *
 * 動きそのものは app.css の CSS アニメーションで、ここは再生の合図だけを出す。
 * <html> に .js-motion を付けると、CSS が対象の要素のアニメーションを止めて
 * 待たせる。要素が画面に十分入ったら .is-inview を付けて再生し、監視をやめる
 * （1 回だけ動く）。
 *
 * このファイルが読めない・IntersectionObserver が無い環境では .js-motion が
 * 付かないので、今までどおり表示された瞬間に再生される（何も壊れない）。
 * CSP が script-src 'self' なので、インラインではなくこのファイルで読み込む。
 */
(function () {
    'use strict';

    if (!('IntersectionObserver' in window)) {
        return;
    }

    // app.css の「画面に入るまで止めておく」と同じ並びにする。
    var SELECTOR = '.rise, .chart-frame, .strip-frame, .drop-list__row, .rank-table__row';

    var root = document.documentElement;
    root.classList.add('js-motion');

    // 細かく刻んで、背の高い要素でも「画面の 3 割ほど見えた」ところで拾えるようにする。
    var thresholds = [];

    for (var i = 0; i <= 20; i++) {
        thresholds.push(i / 20);
    }

    function isEnough(entry) {
        if (!entry.isIntersecting) {
            return false;
        }

        var viewHeight = entry.rootBounds ? entry.rootBounds.height : window.innerHeight;
        var need = Math.min(entry.boundingClientRect.height, viewHeight) * 0.3;

        return entry.intersectionRect.height >= need;
    }

    function start() {
        try {
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (isEnough(entry)) {
                        entry.target.classList.add('is-inview');
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: thresholds });

            document.querySelectorAll(SELECTOR).forEach(function (el) {
                observer.observe(el);
            });
        } catch (error) {
            // 止めたまま見えなくなるのを避けるため、失敗したら元の動きに戻す。
            root.classList.remove('js-motion');
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * 合言葉の欄の目のアイコン（templates/auth/_passphrase-input.php）。
 * 目が開いている間は伏せ字、押すと目が閉じて文字がそのまま見える。
 * ボタンは hidden で出力しておき、ここで初めて見せる（JavaScript が無ければ出ない）。
 */
(function () {
    'use strict';

    function setup(button) {
        var input = button.parentNode.querySelector('input');

        if (!input) {
            return;
        }

        button.hidden = false;
        button.addEventListener('click', function () {
            var reveal = input.type === 'password';

            input.type = reveal ? 'text' : 'password';
            button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
            button.setAttribute('aria-label', button.getAttribute(reveal ? 'data-label-hide' : 'data-label-show'));
            input.focus();
        });
    }

    function start() {
        document.querySelectorAll('[data-reveal]').forEach(setup);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * アプリのインストールと、携帯への通知（ホームの下の「携帯で使う」・templates/parent/_app-setup.php）。
 *
 * インストール:
 *   - すでにアプリとして開いている（display-mode: standalone）なら何も出さない。
 *   - Chrome・Edge（Android・PC）は beforeinstallprompt が来たときだけボタンを出す。
 *     インストール済みのブラウザにはこの合図が来ないので、ボタンは出ない。
 *   - iPhone・iPad の Safari は合図が無いので、「共有 → ホーム画面に追加」の説明を出す。
 *
 * 通知:
 *   - Service Worker（/sw.js）を登録し、押されたら許可を求めて pushManager で購読し、サーバーに保存する。
 *   - iPhone は、ホーム画面に追加したアプリから開いたときだけ通知を使える（Safari のタブでは使えない）。
 *   - 購読済みなら、開くたびにサーバーへ送り直す（お気に入りの入れ物や言語が変わっても追いつくように）。
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var base = root.getAttribute('data-base') || '';
    var swReady = null;

    function isStandalone() {
        return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
    }

    function isIos() {
        return /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    }

    if ('serviceWorker' in navigator && window.isSecureContext) {
        swReady = navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).then(function () {
            return navigator.serviceWorker.ready;
        }).catch(function () {
            return null;
        });
    }

    // beforeinstallprompt は読み込みの早い段階で来ることがあるので、画面の準備より先に受けておく。
    var deferredPrompt = null;
    var onPromptReady = null;

    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        deferredPrompt = event;

        if (onPromptReady) {
            onPromptReady();
        }
    });

    function b64uToBytes(text) {
        var padded = (text + '===='.slice((text.length + 3) % 4 + 1)).replace(/-/g, '+').replace(/_/g, '/');
        var raw = window.atob(padded);
        var bytes = new Uint8Array(raw.length);

        for (var i = 0; i < raw.length; i++) {
            bytes[i] = raw.charCodeAt(i);
        }

        return bytes;
    }

    function post(path, fields) {
        var body = new URLSearchParams();

        Object.keys(fields).forEach(function (key) {
            body.append(key, fields[key]);
        });

        return fetch(base + path, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (response) {
            return response.json().catch(function () {
                return { ok: false };
            });
        });
    }

    function setupInstall(box) {
        var button = box.querySelector('[data-install-button]');
        var iosHelp = box.querySelector('[data-install-ios]');

        function hideAll() {
            box.hidden = true;
        }

        if (isStandalone()) {
            hideAll();

            return;
        }

        function showButton() {
            box.hidden = false;
            button.hidden = false;
        }

        if (deferredPrompt) {
            showButton();
        }

        onPromptReady = showButton;

        button.addEventListener('click', function () {
            if (!deferredPrompt) {
                return;
            }

            deferredPrompt.prompt();
            deferredPrompt.userChoice.then(function (choice) {
                if (choice && choice.outcome === 'accepted') {
                    hideAll();
                }

                deferredPrompt = null;
            });
        });

        window.addEventListener('appinstalled', hideAll);

        if (isIos() && !deferredPrompt) {
            box.hidden = false;
            iosHelp.hidden = false;
        }
    }

    function setupPush(box, csrf) {
        var key = box.getAttribute('data-vapid');
        var state = box.querySelector('[data-push-state]');
        var onButton = box.querySelector('[data-push-on]');
        var offButton = box.querySelector('[data-push-off]');
        var testButton = box.querySelector('[data-push-test]');
        var message = box.querySelector('[data-push-message]');
        var current = null;

        function text(name) {
            return box.getAttribute('data-text-' + name) || '';
        }

        function show(mode, note) {
            box.hidden = false;
            onButton.hidden = mode !== 'off';
            offButton.hidden = mode !== 'on';
            testButton.hidden = mode !== 'on';
            state.textContent = text(mode);
            state.className = 'app-setup__state app-setup__state--' + mode;
            message.textContent = note || '';
        }

        var supported = key && swReady && 'PushManager' in window && 'Notification' in window;

        if (!supported) {
            // iPhone の Safari のタブでは使えない。ホーム画面に追加してから開いてもらう。
            if (isIos() && !isStandalone()) {
                show('ios');
            } else {
                show('unsupported');
            }

            return;
        }

        function save(subscription) {
            var json = subscription.toJSON();

            return post('/push/subscribe', {
                _token: csrf,
                endpoint: json.endpoint,
                p256dh: json.keys.p256dh,
                auth: json.keys.auth
            });
        }

        swReady.then(function (registration) {
            if (!registration) {
                show('unsupported');

                return null;
            }

            return registration.pushManager.getSubscription().then(function (subscription) {
                current = subscription;

                if (subscription && Notification.permission === 'granted') {
                    show('on');
                    save(subscription);
                } else if (Notification.permission === 'denied') {
                    show('denied');
                } else {
                    show('off');
                }
            });
        });

        onButton.addEventListener('click', function () {
            onButton.disabled = true;
            message.textContent = text('working');

            Notification.requestPermission().then(function (permission) {
                if (permission !== 'granted') {
                    show(permission === 'denied' ? 'denied' : 'off');

                    return null;
                }

                return swReady.then(function (registration) {
                    return registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: b64uToBytes(key)
                    });
                }).then(function (subscription) {
                    current = subscription;

                    return save(subscription);
                }).then(function (result) {
                    show(result && result.ok ? 'on' : 'off', result && result.ok ? text('saved') : text('failed'));
                });
            }).catch(function () {
                show('off', text('failed'));
            }).then(function () {
                onButton.disabled = false;
            });
        });

        offButton.addEventListener('click', function () {
            if (!current) {
                show('off');

                return;
            }

            var endpoint = current.endpoint;

            current.unsubscribe().catch(function () {}).then(function () {
                current = null;
                show('off');

                return post('/push/unsubscribe', { _token: csrf, endpoint: endpoint });
            });
        });

        testButton.addEventListener('click', function () {
            if (!current) {
                return;
            }

            testButton.disabled = true;
            post('/push/test', { _token: csrf, endpoint: current.endpoint }).then(function (result) {
                message.textContent = result && result.ok ? text('test_sent') : text('failed');
                testButton.disabled = false;
            });
        });
    }

    /*
     * 管理者用のテスト画面（/admin/tools）の「この端末の通知の診断」。
     * 通知が届く条件を上から順に確かめ、最初に欠けているものを原因として示す。
     * サーバー側の登録は、画面の一覧（購読の送り先の SHA-256）と突き合わせる。
     */
    function setupDiag(box) {
        var verdict = box.querySelector('[data-diag-verdict]');
        var message = box.querySelector('[data-diag-message]');
        var localButton = box.querySelector('[data-diag-local]');
        var hasSw = 'serviceWorker' in navigator && window.isSecureContext && swReady;
        var hasPush = 'PushManager' in window && 'Notification' in window;
        var standalone = isStandalone();

        function text(name) {
            return box.getAttribute('data-text-' + name) || '';
        }

        function set(item, value, ok) {
            var row = box.querySelector('[data-diag="' + item + '"]');

            if (!row) {
                return;
            }

            row.querySelector('[data-value]').textContent = value;
            row.className = 'diag__row' + (ok === true ? ' diag__row--ok' : (ok === false ? ' diag__row--ng' : ''));
        }

        function finish(code) {
            verdict.textContent = text('verdict_' + code);
            verdict.className = 'diag__verdict diag__verdict--' + (code === 'ok' ? 'ok' : 'ng');
        }

        function sha256Hex(value) {
            return window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(value)).then(function (buffer) {
                return Array.prototype.map.call(new Uint8Array(buffer), function (byte) {
                    return ('0' + byte.toString(16)).slice(-2);
                }).join('');
            });
        }

        function nothing(code) {
            set('subscription', text('sub_none'), false);
            set('server', text('server_none'), false);
            finish(code);
        }

        var permission = 'Notification' in window ? Notification.permission : 'unsupported';

        set('https', window.isSecureContext ? text('yes') : text('no'), Boolean(window.isSecureContext));
        set('push', hasPush ? text('yes') : text('no'), hasPush);
        set('mode', standalone ? text('mode_app') : text('mode_tab'), isIos() ? standalone : null);
        set('permission', permission === 'granted' ? text('perm_granted') : (permission === 'denied' ? text('perm_denied') : (permission === 'default' ? text('perm_default') : text('no'))),
            permission === 'granted' ? true : (permission === 'default' ? null : false));

        if (!hasSw || !hasPush) {
            set('sw', hasSw ? text('yes') : text('no'), Boolean(hasSw));
            nothing(isIos() && !standalone ? 'ios_tab' : 'unsupported');
        } else {
            set('sw', text('checking'), null);

            swReady.then(function (registration) {
                if (!registration) {
                    set('sw', text('no'), false);
                    nothing('unsupported');

                    return null;
                }

                set('sw', text('yes'), true);

                return registration.pushManager.getSubscription().then(function (subscription) {
                    if (!subscription) {
                        nothing(permission === 'denied' ? 'denied' : 'off');

                        return null;
                    }

                    var host = '';

                    try {
                        host = new URL(subscription.endpoint).hostname;
                    } catch (error) {
                        host = '';
                    }

                    set('subscription', text('yes') + (host ? '（' + host + '）' : ''), true);

                    return sha256Hex(subscription.endpoint).then(function (hash) {
                        var row = document.querySelector('[data-sub-row="' + hash + '"]');
                        var option = document.querySelector('option[data-sub-hash="' + hash + '"]');

                        if (!row) {
                            set('server', text('server_none'), false);
                            finish('not_saved');

                            return;
                        }

                        var badge = row.querySelector('[data-this-device]');

                        if (badge) {
                            badge.textContent = text('this_device');
                            badge.hidden = false;
                        }

                        if (option) {
                            option.selected = true;
                            option.textContent = option.textContent.trim() + '（' + text('this_device') + '）';
                        }

                        set('server', text('server_found').replace('%s', option ? option.value : ''), true);
                        finish(permission === 'granted' ? 'ok' : 'denied');
                    });
                });
            }).catch(function () {
                set('sw', text('no'), false);
                nothing('unsupported');
            });
        }

        if (localButton) {
            localButton.addEventListener('click', function () {
                if (!hasSw || !('Notification' in window)) {
                    message.textContent = text('local_failed');

                    return;
                }

                if (Notification.permission !== 'granted') {
                    message.textContent = text('local_blocked');

                    return;
                }

                swReady.then(function (registration) {
                    return registration.showNotification('DropTime', {
                        body: localButton.getAttribute('data-body') || '',
                        tag: 'local-' + Date.now(),
                        icon: registration.scope + 'assets/icons/icon-192.png'
                    });
                }).then(function () {
                    message.textContent = text('local_shown');
                }).catch(function () {
                    message.textContent = text('local_failed');
                });
            });
        }

        // この画面で通知をオン・オフしたら、一覧（サーバー側の登録）を読み直す。
        var pushBox = document.querySelector('[data-push]');
        var state = pushBox ? pushBox.querySelector('[data-push-state]') : null;
        var touched = false;

        if (pushBox && state && 'MutationObserver' in window) {
            pushBox.addEventListener('click', function (event) {
                if (event.target.closest && event.target.closest('[data-push-on], [data-push-off]')) {
                    touched = true;
                }
            });

            new MutationObserver(function () {
                if (touched && /app-setup__state--(on|off)\b/.test(state.className)) {
                    touched = false;
                    window.setTimeout(function () {
                        window.location.reload();
                    }, 1500);
                }
            }).observe(state, { attributes: true, attributeFilter: ['class'] });
        }
    }

    function start() {
        var diag = document.querySelector('[data-push-diag]');

        if (diag) {
            setupDiag(diag);
        }

        var setup = document.querySelector('[data-app-setup]');

        if (!setup) {
            return;
        }

        var csrf = setup.getAttribute('data-csrf') || '';
        var install = setup.querySelector('[data-install]');
        var push = setup.querySelector('[data-push]');

        if (install) {
            setupInstall(install);
        }

        if (push) {
            setupPush(push, csrf);
        }

        // どちらも出すものが無ければ、見出しごと隠す。
        var refresh = function () {
            setup.hidden = (!install || install.hidden) && (!push || push.hidden);
        };

        refresh();
        window.setInterval(refresh, 1000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * 選手をさがす欄の「入力中の候補」（templates/parent/favorites.php の .suggest）。
 * Google の検索枠のように、打つたびに /favorites/suggest から候補を取って下に並べる。
 * 語順・打ちかけ・綴りの間違いの推測はサーバー側（Domain\NameSearch）。
 * ↑↓ で選び、Enter で決定、Esc で閉じる。候補を選ぶとその名前で検索する。
 */
(function () {
    'use strict';

    function setup(box) {
        var input = box.querySelector('input');
        var list = box.querySelector('.suggest__list');
        var form = box.closest('form');
        var url = box.getAttribute('data-suggest-url');

        if (!input || !list || !form || !url || !window.fetch) {
            return;
        }

        var timer = null;
        var seq = 0;
        var items = [];
        var active = -1;

        function close() {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        }

        function highlight(name, query) {
            // 打った語の頭と同じ部分を太字にする（綴りの推測で当たった語はそのまま）。
            var words = query.toLowerCase().split(/[^a-z0-9]+/).filter(Boolean);
            var frag = document.createDocumentFragment();

            name.split(/(\s+)/).forEach(function (part) {
                var lower = part.toLowerCase();
                var hit = 0;

                words.forEach(function (w) {
                    if (lower.indexOf(w) === 0 && w.length > hit) {
                        hit = w.length;
                    }
                });

                if (hit > 0) {
                    var mark = document.createElement('mark');
                    mark.textContent = part.slice(0, hit);
                    frag.appendChild(mark);
                    frag.appendChild(document.createTextNode(part.slice(hit)));
                } else {
                    frag.appendChild(document.createTextNode(part));
                }
            });

            return frag;
        }

        function setActive(index) {
            var nodes = list.querySelectorAll('.suggest__item');

            nodes.forEach(function (node, i) {
                node.setAttribute('aria-selected', i === index ? 'true' : 'false');
            });

            active = index;

            if (index >= 0 && nodes[index]) {
                input.setAttribute('aria-activedescendant', nodes[index].id);
                nodes[index].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function choose(index) {
            if (!items[index]) {
                return;
            }

            input.value = items[index].name;
            close();
            // requestSubmit は submit の合図を出す（画面の位置を覚える仕組みが動く）。古いブラウザは submit。
            if (form.requestSubmit) {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        function render(data, query) {
            items = data.items || [];
            list.textContent = '';

            if (items.length === 0) {
                close();
                return;
            }

            if (!data.exact) {
                var note = document.createElement('li');
                note.className = 'suggest__note';
                note.setAttribute('role', 'presentation');
                note.textContent = box.getAttribute('data-did-you-mean') || '';
                list.appendChild(note);
            }

            items.forEach(function (item, i) {
                var li = document.createElement('li');
                li.className = 'suggest__item';
                li.id = 'suggest-item-' + i;
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', 'false');

                var name = document.createElement('span');
                name.className = 'suggest__name';
                name.appendChild(highlight(item.name, query));
                li.appendChild(name);

                var metaText = item.meta || '';

                if (item.favorite) {
                    metaText += (metaText ? ' ・ ' : '') + (box.getAttribute('data-registered') || '');
                }

                if (metaText) {
                    var meta = document.createElement('span');
                    meta.className = 'suggest__meta';
                    meta.textContent = metaText;
                    li.appendChild(meta);
                }

                // blur より先に拾うため mousedown で決める。
                li.addEventListener('mousedown', function (event) {
                    event.preventDefault();
                    choose(i);
                });

                list.appendChild(li);
            });

            active = -1;
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function load() {
            var query = input.value.trim();
            var mine = ++seq;

            if (query.length < 2) {
                close();
                return;
            }

            fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + 'q=' + encodeURIComponent(query), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(function (response) {
                return response.ok ? response.json() : null;
            }).then(function (data) {
                // 遅れて届いた古い答えは捨てる。
                if (data && mine === seq && document.activeElement === input) {
                    render(data, query);
                }
            }).catch(function () {
                close();
            });
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(load, 150);
        });

        input.addEventListener('focus', function () {
            if (input.value.trim().length >= 2) {
                load();
            }
        });

        input.addEventListener('blur', function () {
            setTimeout(close, 100);
        });

        input.addEventListener('keydown', function (event) {
            if (list.hidden) {
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActive(active + 1 >= items.length ? 0 : active + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActive(active <= 0 ? items.length - 1 : active - 1);
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                choose(active);
            } else if (event.key === 'Escape') {
                close();
            }
        });
    }

    function start() {
        document.querySelectorAll('.suggest').forEach(setup);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * 成績タブ: 「前回と比べる」「同じ年齢」「同じクラブ」のスイッチの入り切りを、この端末に覚えておく。
 *
 * 年齢の幅を変えるとページを読み込み直すので、覚えておかないと切ったスイッチが全部入った状態に戻る。
 * 覚える先はブラウザの localStorage（サーバーには送らない）。使えない環境では何もしない
 *（スイッチ自体は CSS だけで動く）。数え上げ（下）より先に動かして、切ってある比較は数えさせない。
 */
(function () {
    'use strict';

    var IDS = ['show-prev', 'show-age', 'show-club'];
    var PREFIX = 'dt.switch.';

    function start() {
        IDS.forEach(function (id) {
            var input = document.getElementById(id);

            if (!input) {
                return;
            }

            try {
                var saved = window.localStorage.getItem(PREFIX + id);

                if (saved === '0' || saved === '1') {
                    input.checked = saved === '1';
                }

                input.addEventListener('change', function () {
                    try {
                        window.localStorage.setItem(PREFIX + id, input.checked ? '1' : '0');
                    } catch (error) {
                        // 保存できなくても、その場の切り替えは動く。
                    }
                });
            } catch (error) {
                // localStorage が使えない（プライベートブラウズなど）。
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * 成績タブ ①: 前回から縮めた秒数を、0 から数え上げる（templates/parent/_cmp-card.php の data-countup）。
 *
 * data-countup は 1/100 秒の整数。カードが画面に入ったら約 1 秒かけて結果まで数え、
 * 終わったら親の .cmp-delta__gain に .is-counted を付けて一度弾ませる（動きは app.css）。
 * 「前回と比べる」を切って入れ直したときも、もう一度数える。
 *
 * このファイルが読めない・IntersectionObserver が無い・OS が「視差を減らす」設定の
 * ときは何もしないので、最初から結果の数字が出ている。数えている間の数字は読み上げに
 * 渡さず、結果だけを .sr-only の文字で読ませる。
 */
(function () {
    'use strict';

    var DURATION = 1000;
    var DELAY = 250;

    if (!('IntersectionObserver' in window) || !window.requestAnimationFrame) {
        return;
    }

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    /* SwimTime::format() と同じ書き方（59.87 / 1:02.50）。 */
    function format(cs) {
        var minutes = Math.floor(cs / 6000);
        var seconds = Math.floor((cs % 6000) / 100);
        var centi = cs % 100;
        var tail = (centi < 10 ? '0' : '') + centi;

        if (minutes === 0) {
            return seconds + '.' + tail;
        }

        return minutes + ':' + (seconds < 10 ? '0' : '') + seconds + '.' + tail;
    }

    function finish(el) {
        if (el._countupFrame) {
            cancelAnimationFrame(el._countupFrame);
            el._countupFrame = null;
        }

        clearTimeout(el._countupTimer);
        el.textContent = format(el._countupTarget);
    }

    function run(el) {
        var gain = el.closest('.cmp-delta__gain');
        var began = null;

        finish(el);
        el.textContent = format(0);

        if (gain) {
            gain.classList.remove('is-counted');
        }

        function step(now) {
            if (began === null) {
                began = now;
            }

            var progress = Math.min(1, (now - began) / DURATION);
            // 終わりに向けてゆっくりになる（最後の数字が読める）。
            var eased = 1 - Math.pow(1 - progress, 3);

            el.textContent = format(Math.round(el._countupTarget * eased));

            if (progress < 1) {
                el._countupFrame = requestAnimationFrame(step);
            } else {
                el._countupFrame = null;

                if (gain) {
                    gain.classList.add('is-counted');
                }
            }
        }

        el._countupTimer = setTimeout(function () {
            el._countupFrame = requestAnimationFrame(step);
        }, DELAY);
    }

    function start() {
        var items = Array.prototype.slice.call(document.querySelectorAll('[data-countup]')).filter(function (el) {
            el._countupTarget = parseInt(el.getAttribute('data-countup'), 10);

            return el._countupTarget > 0;
        });

        if (items.length === 0) {
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    observer.unobserve(entry.target);
                    run(entry.target);
                }
            });
        }, { threshold: 0.6 });

        items.forEach(function (el) {
            var spoken = document.createElement('span');

            spoken.className = 'sr-only';
            spoken.textContent = el.textContent;
            el.parentNode.insertBefore(spoken, el);
            el.setAttribute('aria-hidden', 'true');
            el.textContent = format(0);
            observer.observe(el);
        });

        // 「前回と比べる」を入れ直したら、見えているものをもう一度数える。
        var toggle = document.getElementById('show-prev');

        if (toggle) {
            toggle.addEventListener('change', function () {
                if (!toggle.checked) {
                    return;
                }

                items.forEach(function (el) {
                    var box = el.getBoundingClientRect();

                    if (box.bottom > 0 && box.top < window.innerHeight) {
                        observer.unobserve(el);
                        run(el);
                    } else {
                        finish(el);
                    }
                });
            });
        }

        // 印刷では、数えていない数字も結果にしておく。
        window.addEventListener('beforeprint', function () {
            items.forEach(function (el) {
                observer.unobserve(el);
                finish(el);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * 共有のボタン（引き継ぎリンクを、メールやメッセージで自分に送る）。
 * 端末の共有シートが使えない環境（多くのパソコン）ではボタンを出さない。コピーのボタンは別にある。
 */
(function () {
    'use strict';

    function setup(button) {
        var url = button.getAttribute('data-share-url');

        if (!url) {
            return;
        }

        button.hidden = false;
        button.addEventListener('click', function () {
            // 取り消したときも失敗として返るので、何もしない。
            navigator.share({ url: url }).catch(function () {});
        });
    }

    function start() {
        if (typeof navigator.share !== 'function') {
            return;
        }

        Array.prototype.forEach.call(document.querySelectorAll('[data-share-button]'), setup);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * コピーのボタン（設定の合言葉、管理画面のコマンド、引き継ぎリンク）。クリップボードが使えない環境ではボタンを出さない。
 */
(function () {
    'use strict';

    function setup(button) {
        // ボタンと写す元を [data-copy] で囲んであれば、その中の元を写す（1 ページに何組も置ける）。
        var scope = button.closest('[data-copy]') || document;
        var source = scope.querySelector('[data-copy-source]');

        if (!source) {
            return;
        }

        var label = button.textContent;
        button.hidden = false;
        button.addEventListener('click', function () {
            navigator.clipboard.writeText(source.textContent.trim()).then(function () {
                button.textContent = button.getAttribute('data-text-done') || label;
                setTimeout(function () { button.textContent = label; }, 2000);
            });
        });
    }

    function start() {
        if (!navigator.clipboard || !window.isSecureContext) {
            return;
        }

        Array.prototype.forEach.call(document.querySelectorAll('[data-copy-button]'), setup);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * 管理画面の「フィードバック」で、この端末にご意見の知らせを送っているかを見せる（templates/admin/feedback.php）。
 * ブラウザの通知の宛先（endpoint）の SHA-256 を、知らせている端末の一覧（data-hashes）と比べる。
 * 宛先そのものはフォームの隠し欄に入れて送り、サーバーが登録を探す。
 */
(function () {
    'use strict';

    function start() {
        var box = document.querySelector('[data-feedback-alert]');

        if (!box) {
            return;
        }

        var state = box.querySelector('[data-alert-state]');
        var form = box.querySelector('[data-alert-form]');
        var endpointField = box.querySelector('[data-alert-endpoint]');
        var onField = box.querySelector('[data-alert-on]');
        var button = box.querySelector('[data-alert-button]');
        var hashes = (box.getAttribute('data-hashes') || '').split(' ').filter(Boolean);

        function text(name) {
            return box.getAttribute('data-text-' + name) || '';
        }

        function hex(buffer) {
            return Array.prototype.map.call(new Uint8Array(buffer), function (b) {
                return ('0' + b.toString(16)).slice(-2);
            }).join('');
        }

        function check() {
            if (!('serviceWorker' in navigator) || !window.isSecureContext || !('PushManager' in window) || !window.crypto || !window.crypto.subtle) {
                state.textContent = text('unsupported');

                return;
            }

            state.textContent = text('checking');

            navigator.serviceWorker.ready.then(function (registration) {
                return registration.pushManager.getSubscription();
            }).then(function (subscription) {
                if (!subscription) {
                    state.textContent = text('none');
                    form.hidden = true;

                    return null;
                }

                endpointField.value = subscription.endpoint;

                return window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(subscription.endpoint)).then(function (digest) {
                    var on = hashes.indexOf(hex(digest)) !== -1;

                    state.textContent = on ? text('on') : text('off');
                    onField.value = on ? '0' : '1';
                    button.textContent = button.getAttribute(on ? 'data-label-off' : 'data-label-on');
                    button.className = on ? 'button button--quiet' : 'button';
                    form.hidden = false;
                });
            }).catch(function () {
                state.textContent = text('unsupported');
            });
        }

        check();

        // 下の「携帯で使う」で通知をオン・オフしたら、少し待って確かめ直す。
        document.addEventListener('click', function (event) {
            if (event.target.closest && event.target.closest('[data-push-on], [data-push-off]')) {
                window.setTimeout(check, 2500);
                window.setTimeout(check, 6000);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * 設定のスクロールスパイ（templates/parent/settings.php）。
 * 画面の上から 3 割ほどの線を越えたジャンルを「今見ているジャンル」とし、目次の帯をそこへ滑らせる。
 * 携帯の横並びの目次は、今のジャンルが見えるよう横にも送る。いちばん下まで来たら最後のジャンルにする。
 * 目次を押したときは、スクロールが終わるまで帯を押したジャンルに留める（途中のジャンルで光らない）。
 */
(function () {
    'use strict';

    function start() {
        var nav = document.querySelector('[data-spy-nav]');

        if (!nav || !window.requestAnimationFrame) {
            return;
        }

        var track = nav.querySelector('.settings-nav__track');
        var indicator = nav.querySelector('[data-spy-indicator]');
        var links = Array.prototype.slice.call(nav.querySelectorAll('[data-spy-link]'));
        var sections = links.map(function (link) {
            return document.getElementById(link.getAttribute('data-spy-link'));
        });

        if (!track || !indicator || sections.indexOf(null) !== -1 || sections.length === 0) {
            return;
        }

        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var current = -1;
        var lockUntil = 0;
        var ticking = false;

        nav.classList.add('is-spy');

        function place() {
            var link = links[current];

            if (!link) {
                return;
            }

            indicator.style.width = link.offsetWidth + 'px';
            indicator.style.height = link.offsetHeight + 'px';
            indicator.style.transform = 'translate(' + link.offsetLeft + 'px, ' + link.offsetTop + 'px)';
        }

        function reveal(link) {
            if (track.scrollWidth <= track.clientWidth + 1) {
                return;
            }

            var left = link.offsetLeft - (track.clientWidth - link.offsetWidth) / 2;

            if (track.scrollTo) {
                track.scrollTo({ left: Math.max(0, left), behavior: reduce ? 'auto' : 'smooth' });
            } else {
                track.scrollLeft = Math.max(0, left);
            }
        }

        function activate(index) {
            if (index === current) {
                return;
            }

            current = index;
            links.forEach(function (link, i) {
                link.classList.toggle('is-active', i === index);

                if (i === index) {
                    link.setAttribute('aria-current', 'location');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
            sections.forEach(function (section, i) {
                section.classList.toggle('is-current', i === index);
            });
            place();
            reveal(links[index]);
        }

        function pick() {
            ticking = false;

            if (Date.now() < lockUntil) {
                return;
            }

            var navBottom = nav.getBoundingClientRect().bottom;
            var line = Math.max(window.innerHeight * 0.3, navBottom + 24);
            var index = 0;

            sections.forEach(function (section, i) {
                if (section.getBoundingClientRect().top <= line) {
                    index = i;
                }
            });

            var doc = document.documentElement;

            if (window.innerHeight + window.pageYOffset >= doc.scrollHeight - 4) {
                index = sections.length - 1;
            }

            activate(index);
        }

        function onScroll() {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(pick);
            }
        }

        links.forEach(function (link, i) {
            link.addEventListener('click', function () {
                activate(i);
                lockUntil = Date.now() + (reduce ? 100 : 1200);
            });
        });

        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('scrollend', function () {
            lockUntil = 0;
            onScroll();
        });
        window.addEventListener('resize', function () {
            place();
            onScroll();
        });
        // 文字の読み込みで幅が変わることがあるので、読み終えたら置き直す。
        window.addEventListener('load', place);

        pick();
        // 最初の位置は動かさずに置き、そのあとから帯を滑らせる。
        window.requestAnimationFrame(function () {
            window.requestAnimationFrame(function () {
                nav.classList.add('is-ready');
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

/*
 * アプリを開き直したときに出した「前回の画面」を、最新の画面に差し替える（public/sw.js の 3）。
 *
 * Service Worker が前回の画面を出したときは、<html data-dt-from-cache="1"> になっている。
 * そのときは上に「最新に更新しています…」を出し、裏で同じ画面を取り直す。中身が同じなら印を消すだけ、
 * 変わっていれば読み込み直す（取り直した画面は Service Worker が取っておくので、すぐ出る）。
 * ログインが切れていたら、そのままログイン画面へ移る。
 *
 * ログイン前の画面などでは <html data-dt-cache="clear"> になっていて、取っておいた画面を消す
 * （ログアウトや「この端末のお気に入りを消す」のあとに、前の人の画面が出ないように）。
 */
(function () {
    'use strict';

    var PAGES = 'dt-launch-v1';
    var root = document.documentElement;

    if (!('caches' in window)) {
        return;
    }

    if (root.getAttribute('data-dt-cache') === 'clear') {
        caches.delete(PAGES).catch(function () {});

        return;
    }

    if (root.getAttribute('data-dt-from-cache') !== '1' || !window.fetch) {
        return;
    }

    var url = window.location.href.split('#')[0];
    var bar = null;

    // 毎回変わる値（CSP の nonce・CSRF のトークン）と印を除いて、中身が同じかを比べる。
    function normalize(html) {
        return html
            .replace(/ data-dt-from-cache="1"/g, '')
            .replace(/nonce="[^"]*"/g, '')
            .replace(/value="[a-f0-9]{64}"/g, '')
            .replace(/data-csrf="[^"]*"/g, '');
    }

    function showBar(text, failed) {
        if (!document.body) {
            return;
        }

        if (!bar) {
            bar = document.createElement('div');
            bar.setAttribute('role', 'status');
            document.body.appendChild(bar);
        }

        bar.className = 'refresh-pill' + (failed ? ' refresh-pill--failed' : '');
        bar.textContent = text;
    }

    function hideBar() {
        if (bar && bar.parentNode) {
            bar.parentNode.removeChild(bar);
        }

        bar = null;
    }

    function reloadOnce() {
        // 万一くり返さないよう、20 秒以内に 1 回だけ。
        var key = 'dt-launch-reload';
        var last = Number(window.sessionStorage.getItem(key) || 0);

        if (Date.now() - last < 20000) {
            hideBar();

            return;
        }

        window.sessionStorage.setItem(key, String(Date.now()));
        window.location.reload();
    }

    function refresh() {
        showBar(root.getAttribute('data-text-refreshing') || '…', false);

        var before = caches.open(PAGES).then(function (cache) {
            return cache.match(url);
        }).then(function (cached) {
            return cached ? cached.text() : '';
        }).catch(function () {
            return '';
        });

        before.then(function (oldHtml) {
            return fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-DT-Refresh': '1' }
            }).then(function (response) {
                // ログインが切れた・選手がいなくなった等で別の画面へ送られた。
                if (response.redirected) {
                    window.location.replace(response.url);

                    return;
                }

                if (!response.ok) {
                    throw new Error('status ' + response.status);
                }

                return response.text().then(function (newHtml) {
                    if (oldHtml !== '' && normalize(oldHtml) === normalize(newHtml)) {
                        hideBar();
                    } else {
                        reloadOnce();
                    }
                });
            });
        }).catch(function () {
            showBar(root.getAttribute('data-text-refresh-failed') || '!', true);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refresh);
    } else {
        refresh();
    }
})();

/*
 * ボタンを押したり、同じ画面の表示を変えたりしたあと、画面を上下に動かさない（2026-12-12 Yoshi の指示）。
 *
 * フォームを送ると画面ぜんたいを読み直すので、ブラウザは最上部から描き直し、送り先に「#…」があれば
 * そこまで滑って下りていた。目が疲れるので、次のようにする。
 *   1. 送る直前（同じ画面のリンクを押す直前も）に、今の画面の位置を sessionStorage に覚える。
 *      POST のフォームには印（_dt_keep=1）を足し、サーバーは送り先の「#…」を外す（src/Http/Kernel.php）。
 *      同じ画面へのリンクも「#…」を外して開く。
 *   2. 同じ画面に戻ってきたら、描く前に覚えた位置へ戻す（戻すまでは中身を隠しておくので、最上部は見えない）。
 *   3. 新しく出たもの（[data-reveal]。作った直後の QR コード・コード、結果のお知らせ）が画面からはみ出して
 *      いれば、その分だけ少しずらして見せる。
 * なめらかに動くのは、読み終わったあとのページ内の移動だけ（html.dt-smooth。app.css）。読み込みの途中の
 * 目印への移動は、すぐ移る。JavaScript が無ければ、これまでどおり「#…」の目印へ飛ぶ。
 */
(function () {
    'use strict';

    var KEY = 'dt-keep-scroll';
    var FIELD = '_dt_keep';
    var root = document.documentElement;
    var store = null;

    try {
        store = window.sessionStorage;
        store.setItem(KEY + '-test', '1');
        store.removeItem(KEY + '-test');
    } catch (e) {
        store = null; // プライベートブラウズなど。位置は戻さない（これまでどおり）。
    }

    // 読み終わってから、ページ内の移動をなめらかにする。
    window.addEventListener('load', function () {
        window.requestAnimationFrame(function () {
            root.classList.add('dt-smooth');
        });
    });

    if (!store) {
        return;
    }

    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ── 2. 戻ってきたら、覚えた位置へ ─────────────────────────────
    var saved = null;

    try {
        saved = JSON.parse(store.getItem(KEY) || 'null');
    } catch (e) {
        saved = null;
    }

    store.removeItem(KEY);

    if (saved && saved.path === window.location.pathname && typeof saved.y === 'number'
        && Date.now() - saved.at < 20000) {
        root.classList.add('dt-restoring');

        var done = false;
        var restore = function () {
            if (done) {
                return;
            }

            done = true;
            window.scrollTo(0, saved.y);
            root.classList.remove('dt-restoring');

            var reveal = document.querySelector('[data-reveal]');

            if (!reveal) {
                return;
            }

            var box = reveal.getBoundingClientRect();
            var bottom = window.innerHeight - 16;
            var shift = 0;

            if (box.bottom > bottom) {
                // 下にはみ出している。上端が画面の上に隠れない範囲で、はみ出した分だけ下げる。
                shift = Math.min(box.bottom - bottom, Math.max(0, box.top - 90));
            } else if (box.top < 70) {
                shift = box.top - 90; // 上に隠れている（上部の帯の下に出す）。
            }

            if (shift !== 0) {
                window.scrollBy({ top: shift, behavior: reduce ? 'auto' : 'smooth' });
            }
        };

        document.addEventListener('DOMContentLoaded', restore);
        window.setTimeout(restore, 2000); // 万一 DOMContentLoaded を逃しても、隠したままにしない。
    }

    // ── 1. 送る直前に、今の位置を覚える ──────────────────────────
    function remember() {
        try {
            store.setItem(KEY, JSON.stringify({ path: window.location.pathname, y: window.scrollY, at: Date.now() }));
        } catch (e) {
            // 覚えられなければ、これまでどおり。
        }
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.hasAttribute('data-no-keep-scroll')) {
            return;
        }

        remember();

        if ((form.getAttribute('method') || 'get').toLowerCase() === 'post' && !form.querySelector('input[name="' + FIELD + '"]')) {
            var mark = document.createElement('input');
            mark.type = 'hidden';
            mark.name = FIELD;
            mark.value = '1';
            form.appendChild(mark);
        }
    });

    // 同じ画面で表示だけを変えるリンク（成績の年齢の幅など。?… が変わる）。
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        var link = event.target instanceof Element ? event.target.closest('a[href]') : null;

        if (!link || link.target || link.hasAttribute('download') || link.hasAttribute('data-no-keep-scroll')) {
            return;
        }

        var url = new URL(link.href, window.location.href);

        if (url.origin !== window.location.origin || url.pathname !== window.location.pathname
            || url.search === window.location.search) {
            return; // 別の画面、またはページ内の目印だけのリンク。
        }

        remember();

        if (url.hash) {
            event.preventDefault();
            window.location.assign(url.href.split('#')[0]);
        }
    });
})();
