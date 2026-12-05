<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Http\Auth;
use DropTime\Http\Controller;
use DropTime\Http\Request;
use DropTime\Http\Response;

/**
 * 「設定」タブ。今は、他の家族に伝えるためのログインの合言葉を見せる。
 */
final class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $config = $this->context->config;

        return $this->view('parent/settings', [
            'sharePassphrase' => Auth::sharablePassphrase(
                $config->string('auth.share_passphrase'),
                $config->string('auth.password_hash'),
            ),
        ]);
    }
}
