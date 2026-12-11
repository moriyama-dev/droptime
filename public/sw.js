/*
 * DropTime の Service Worker。
 *
 * 役割は 3 つ:
 *   1. 携帯への通知（Web Push）を受けて表示し、押されたらアプリを開く。
 *   2. アプリとしてインストールできる条件を満たす。
 *   3. アプリを開き直したときに、前回の画面をすぐ出す（2026-12-11 Yoshi の OK）。
 *
 * 3 は、ほかに画面が 1 つも開いていないとき（＝アイコンから開き直したとき）の画面の読み込みだけ。
 * 取っておいた前回の画面を先に出し、最新への差し替えは public/assets/app.js が裏で行う。
 * アプリの中での移動・再読み込みは、これまでどおり毎回サーバーから最新を取る。
 * 取っておくのは、サーバーが X-DT-Launch-Cache を付けた保護者の画面だけ（src/Http/LaunchCache.php）。
 * ログイン前の画面などが開くと、app.js が取っておいたものを消す。
 *
 * 通知の本文はサーバーが端末の鍵で暗号化して送り、ここに届く時点でブラウザが復号済み。
 */
'use strict';

/** 前回の画面。名前を変えると、古いものは activate で消える。app.js の PAGES と同じにする。 */
var PAGES = 'dt-launch-v1';
/** デザインとプログラム（?v= 付きの版ごとのファイル）。 */
var ASSETS = 'dt-assets-v1';
var KEEP_PAGES = 20;

self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (names) {
        return Promise.all(names.filter(function (name) {
            return name !== PAGES && name !== ASSETS;
        }).map(function (name) {
            return caches.delete(name);
        }));
    }).then(function () {
        return self.clients.claim();
    }));
});

function scopePath() {
    return new URL(self.registration.scope).pathname;
}

/** 取っておいてよい画面か。サーバーの印があり、HTML で、成功したものだけ。 */
function storable(response) {
    return response && response.ok && response.type === 'basic' && !response.redirected
        && response.headers.get('X-DT-Launch-Cache') === '1'
        && (response.headers.get('Content-Type') || '').indexOf('text/html') === 0;
}

/** 最新の画面を受け取ったら取っておく。取っておけない答え（ログイン画面へ送られた等）なら、前の分を消す。 */
function remember(url, response) {
    return caches.open(PAGES).then(function (cache) {
        if (!storable(response)) {
            return cache.delete(url);
        }

        return cache.put(url, response).then(function () {
            return cache.keys();
        }).then(function (keys) {
            // 古いものから消して、数を抑える。
            return Promise.all(keys.slice(0, Math.max(0, keys.length - KEEP_PAGES)).map(function (key) {
                return cache.delete(key);
            }));
        });
    }).catch(function () {});
}

/** 取っておいた画面に「前回の画面」の印を付けて返す。app.js がこれを見て最新に差し替える。 */
function markStale(cached) {
    return cached.text().then(function (html) {
        var headers = new Headers();

        cached.headers.forEach(function (value, name) {
            if (name !== 'content-encoding' && name !== 'content-length') {
                headers.set(name, value);
            }
        });

        return new Response(html.replace('<html ', '<html data-dt-from-cache="1" '), {
            status: 200,
            statusText: 'OK',
            headers: headers
        });
    });
}

function fromNetwork(request, url) {
    return fetch(request).then(function (response) {
        remember(url, response.clone());

        return response;
    });
}

function navigate(event) {
    var request = event.request;
    var url = request.url.split('#')[0];

    return self.clients.matchAll({ type: 'window' }).then(function (windows) {
        // アプリの中での移動（ほかの画面が開いている）は、いつも最新を取る。
        if (windows.length > 0) {
            return fromNetwork(request, url);
        }

        return caches.open(PAGES).then(function (cache) {
            return cache.match(url);
        }).then(function (cached) {
            return cached ? markStale(cached) : fromNetwork(request, url);
        });
    }).catch(function () {
        return fetch(request);
    });
}

/** ?v= 付きのファイルは版ごとに中身が変わらないので、取っておいたものを使う。古い版は消す。 */
function asset(request) {
    return caches.open(ASSETS).then(function (cache) {
        return cache.match(request).then(function (hit) {
            if (hit) {
                return hit;
            }

            return fetch(request).then(function (response) {
                if (response.ok && response.type === 'basic') {
                    var path = new URL(request.url).pathname;
                    var copy = response.clone();

                    cache.keys().then(function (keys) {
                        return Promise.all(keys.filter(function (key) {
                            return new URL(key.url).pathname === path;
                        }).map(function (key) {
                            return cache.delete(key);
                        }));
                    }).then(function () {
                        return cache.put(request, copy);
                    }).catch(function () {});
                }

                return response;
            });
        });
    });
}

self.addEventListener('fetch', function (event) {
    var request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    var url = new URL(request.url);

    if (url.origin !== self.location.origin || url.pathname.indexOf(scopePath()) !== 0) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(navigate(event));

        return;
    }

    // app.js が前回の画面を最新に差し替えるときの取り直し。答えを取っておく。
    if (request.headers.get('X-DT-Refresh') === '1') {
        event.respondWith(fromNetwork(request, request.url.split('#')[0]));

        return;
    }

    if (url.pathname.indexOf(scopePath() + 'assets/') === 0 && /(^|&)v=/.test(url.search.slice(1))) {
        event.respondWith(asset(request));
    }
});

self.addEventListener('push', function (event) {
    var data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch (error) {
        data = { body: event.data ? event.data.text() : '' };
    }

    var scope = self.registration.scope;

    event.waitUntil(self.registration.showNotification(data.title || 'DropTime', {
        body: data.body || '',
        tag: data.tag || undefined,
        renotify: Boolean(data.tag),
        icon: scope + 'assets/icons/icon-192.png',
        badge: scope + 'assets/icons/icon-192.png',
        data: { url: data.url || scope }
    }));
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();

    var url = new URL((event.notification.data && event.notification.data.url) || self.registration.scope, self.registration.scope).href;

    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (windows) {
        for (var i = 0; i < windows.length; i++) {
            if (windows[i].url.indexOf(self.registration.scope) === 0 && 'focus' in windows[i]) {
                windows[i].navigate(url);

                return windows[i].focus();
            }
        }

        return self.clients.openWindow(url);
    }));
});
