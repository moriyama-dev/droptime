<?php

declare(strict_types=1);

use DropTime\Http\Access;
use DropTime\Http\Controllers\AdminController;
use DropTime\Http\Controllers\AdminFeedbackController;
use DropTime\Http\Controllers\AdminPreviewController;
use DropTime\Http\Controllers\AdminToolsController;
use DropTime\Http\Controllers\AuthController;
use DropTime\Http\Controllers\FavoritesController;
use DropTime\Http\Controllers\HomeController;
use DropTime\Http\Controllers\LinkController;
use DropTime\Http\Controllers\MeetController;
use DropTime\Http\Controllers\PushController;
use DropTime\Http\Controllers\PwaController;
use DropTime\Http\Controllers\ScoreController;
use DropTime\Http\Controllers\SettingsController;
use DropTime\Http\Controllers\SourceController;
use DropTime\Http\Controllers\SwimmerController;

/**
 * ルート定義表。
 *
 * 1 件は [メソッド, パス, [コントローラ, アクション], アクセス区分, ルート名]。
 * アクセス区分は省略できない。省略するとルーターが例外を投げる。
 */
return [
    ['GET', '/', [HomeController::class, 'index'], Access::PARENT, 'home'],

    ['GET', '/meets', [MeetController::class, 'index'], Access::PARENT, 'meets'],
    ['GET', '/meets/{meet}', [MeetController::class, 'show'], Access::PARENT, 'meets.show'],
    ['GET', '/meets/{meet}/events/{event}', [MeetController::class, 'event'], Access::PARENT, 'meets.event'],

    ['GET', '/swimmers/{swimmer}', [SwimmerController::class, 'show'], Access::PARENT, 'swimmers.show'],
    // 旧アドレス。成績タブに一本化したので、そちらへ送る。
    ['GET', '/swimmers/{swimmer}/progress', [SwimmerController::class, 'progress'], Access::PARENT, 'swimmers.progress'],

    // 成績タブ。順位（その日の他の選手との比較）と推移（自分の過去との比較）。
    ['GET', '/scores', [ScoreController::class, 'index'], Access::PARENT, 'scores'],
    ['GET', '/scores/{swimmer}', [ScoreController::class, 'show'], Access::PARENT, 'scores.show'],
    // 同じクラブの年の近い仲間との自己ベスト比較。
    ['GET', '/scores/{swimmer}/club', [ScoreController::class, 'club'], Access::PARENT, 'scores.club'],

    // データの出典。取得元ページを公開状態で保存した証拠を見せる。
    ['GET', '/sources', [SourceController::class, 'index'], Access::PARENT, 'sources'],
    ['GET', '/sources/{capture}', [SourceController::class, 'show'], Access::PARENT, 'sources.show'],
    ['GET', '/sources/{capture}/file', [SourceController::class, 'file'], Access::PARENT, 'sources.file'],

    ['GET', '/favorites', [FavoritesController::class, 'index'], Access::PARENT, 'favorites'],
    ['GET', '/favorites/suggest', [FavoritesController::class, 'suggest'], Access::PARENT, 'favorites.suggest'],
    ['POST', '/favorites/add', [FavoritesController::class, 'add'], Access::PARENT, 'favorites.add'],
    ['POST', '/favorites/remove', [FavoritesController::class, 'remove'], Access::PARENT, 'favorites.remove'],
    ['POST', '/favorites/code', [FavoritesController::class, 'issueCode'], Access::PARENT, 'favorites.code'],
    ['POST', '/favorites/claim', [FavoritesController::class, 'claim'], Access::PARENT, 'favorites.claim'],
    // 引き継ぎリンク（QR コードとコピー用のリンク）を作る。
    ['POST', '/favorites/link', [FavoritesController::class, 'issueLink'], Access::PARENT, 'favorites.link'],
    ['POST', '/favorites/forget', [FavoritesController::class, 'forget'], Access::PARENT, 'favorites.forget'],

    // 設定。他の家族に伝えるための合言葉など。
    ['GET', '/settings', [SettingsController::class, 'index'], Access::PARENT, 'settings'],
    // 使い勝手のご意見を送る。届いたものは管理画面の「フィードバック」で読む。
    ['POST', '/settings/feedback', [SettingsController::class, 'feedback'], Access::PARENT, 'settings.feedback'],

    // PWA。ログイン前でも読めるが、含まれるのはアプリ名だけ。
    // 携帯への通知（Web Push）の購読。public/assets/app.js から呼ぶ。
    ['POST', '/push/subscribe', [PushController::class, 'subscribe'], Access::PARENT, 'push.subscribe'],
    ['POST', '/push/unsubscribe', [PushController::class, 'unsubscribe'], Access::PARENT, 'push.unsubscribe'],
    ['POST', '/push/test', [PushController::class, 'test'], Access::PARENT, 'push.test'],

    ['GET', '/manifest.json', [PwaController::class, 'manifest'], Access::PUBLIC, 'manifest'],

    ['GET', '/login', [AuthController::class, 'form'], Access::PUBLIC, 'login'],
    ['POST', '/login', [AuthController::class, 'submit'], Access::PUBLIC, 'login.submit'],
    ['POST', '/logout', [AuthController::class, 'logout'], Access::PARENT, 'logout'],

    // 引き継ぎリンクを別の端末で開く。合言葉の代わりになるので、ログインの前でも開ける（PUBLIC）。
    // 開いただけでは使われない（メールやメッセージのアプリがリンクを先読みしても無効にならないように）。
    // 画面のボタンを押す（POST）と、ログインとお気に入りの結び付けを一度に行う。
    ['GET', '/link/{token}', [LinkController::class, 'show'], Access::PUBLIC, 'link.show'],
    ['POST', '/link', [LinkController::class, 'claim'], Access::PUBLIC, 'link.claim'],

    // 管理画面はクラブの合言葉を通ったうえで、もう一段別の合言葉を要求する。
    ['GET', '/admin/login', [AuthController::class, 'adminForm'], Access::PARENT, 'admin.login'],
    ['POST', '/admin/login', [AuthController::class, 'adminSubmit'], Access::PARENT, 'admin.login.submit'],

    ['GET', '/admin', [AdminController::class, 'index'], Access::ADMIN, 'admin.home'],
    // 大会データの正は常時起動 VM。本番での取り込み・取得・選手の統合は次の同期で戻るので、管理画面には置かない（2026-12-11）。
    // ここでは常時起動 VM から届いた取得の結果とログを見るだけ。
    ['GET', '/admin/fetch', [AdminController::class, 'fetchShow'], Access::ADMIN, 'admin.fetch'],

    // 利用者の画面を試す（はじめての人・ログイン済みの人）。試し終えるボタンは、ログインしていない画面にも出すので PUBLIC。
    ['POST', '/admin/preview', [AdminPreviewController::class, 'start'], Access::ADMIN, 'admin.preview'],
    ['POST', '/preview/end', [AdminPreviewController::class, 'end'], Access::PUBLIC, 'preview.end'],

    // 届いたご意見の一覧と、届いたことを携帯へ知らせる端末の切り替え。
    ['GET', '/admin/feedback', [AdminFeedbackController::class, 'index'], Access::ADMIN, 'admin.feedback'],
    ['POST', '/admin/feedback/alerts', [AdminFeedbackController::class, 'alerts'], Access::ADMIN, 'admin.feedback.alerts'],
    ['POST', '/admin/feedback/{feedback}/done', [AdminFeedbackController::class, 'done'], Access::ADMIN, 'admin.feedback.done'],

    // 管理者用のテスト（通知の診断とテスト送信・テスト時刻・稼働の確認）。
    ['GET', '/admin/tools', [AdminToolsController::class, 'index'], Access::ADMIN, 'admin.tools'],
    ['POST', '/admin/tools/push', [AdminToolsController::class, 'push'], Access::ADMIN, 'admin.tools.push'],
    ['POST', '/admin/tools/push/delete', [AdminToolsController::class, 'pushDelete'], Access::ADMIN, 'admin.tools.push.delete'],
    ['POST', '/admin/tools/clock', [AdminToolsController::class, 'clock'], Access::ADMIN, 'admin.tools.clock'],
];
