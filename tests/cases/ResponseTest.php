<?php

declare(strict_types=1);

use DropTime\Http\Response;
use DropTime\Tests\Assert;

return [
    '送り先の「#…」を外せる（画面の位置を app.js が戻すとき）' => static function (): void {
        $response = Response::redirect('/settings#issued-link')->withoutFragment();

        Assert::same('/settings', $response->header('Location'));
        Assert::same(302, $response->status());
    },
    '「#…」が無ければそのまま' => static function (): void {
        Assert::same('/favorites?q=a', Response::redirect('/favorites?q=a')->withoutFragment()->header('Location'));
    },
    '送り先の無い答えでは何もしない' => static function (): void {
        Assert::null(Response::html('<p>x</p>')->withoutFragment()->header('Location'));
    },
];
