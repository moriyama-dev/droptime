<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Http\Controller;
use DropTime\Http\HttpException;
use DropTime\Http\Preview;
use DropTime\Http\ProfileSession;
use DropTime\Http\Request;
use DropTime\Http\Response;
use DropTime\Repository\FavoriteRepository;

/**
 * 管理画面の「利用者の画面を試す」。仕組みは src/Http/Preview.php。
 *
 * start は管理者だけ。end はログインしていない状態（はじめての人として試している途中）からも押せるよう、
 * アクセス区分を PUBLIC にしている。end が消すのは試しの Cookie と、試しの印の付いた入れ物だけ。
 */
final class AdminPreviewController extends Controller
{
    public function start(Request $request): Response
    {
        $mode = $request->postString('mode');

        if (!in_array($mode, Preview::MODES, true)) {
            throw HttpException::badRequest('試すモードが分かりません。');
        }

        // 前に試した跡（閉じ忘れ）を先に片付ける。
        (new FavoriteRepository($this->context->db))->deletePreviewProfiles(Preview::previewDeviceHash());

        Preview::begin($mode, ProfileSession::currentId(), $this->context->db);

        // 利用者がアプリを開いたときと同じく、トップから始める（はじめての人はログイン画面へ送られる）。
        return Response::redirect($this->context->config->string('app.base_path', '') . '/');
    }

    public function end(Request $request): Response
    {
        (new FavoriteRepository($this->context->db))->deletePreviewProfiles(Preview::previewDeviceHash());

        Preview::finish();

        return Response::redirect($this->context->config->string('app.base_path', '') . '/admin');
    }
}
