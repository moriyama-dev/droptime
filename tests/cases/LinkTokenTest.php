<?php

declare(strict_types=1);

use DropTime\Support\LinkToken;
use DropTime\Tests\Assert;

/*
 * 引き継ぎリンクの合い札（src/Support/LinkToken.php）。
 */
return [
    '合い札は小文字と数字の 26 桁で、毎回違う' => static function (): void {
        $a = LinkToken::generate();
        $b = LinkToken::generate();
        Assert::same(1, preg_match('/^[0-9a-z]{26}$/', $a), $a);
        Assert::true(LinkToken::isValid($a));
        Assert::true($a !== $b);
    },
    '形の違うものは合い札として扱わない' => static function (): void {
        Assert::false(LinkToken::isValid(''));
        Assert::false(LinkToken::isValid('abc'));
        Assert::false(LinkToken::isValid(str_repeat('a', 25)));
        Assert::false(LinkToken::isValid(str_repeat('a', 27)));
        Assert::false(LinkToken::isValid(str_repeat('A', 26)), '大文字');
        Assert::false(LinkToken::isValid(str_repeat('a', 25) . 'l'), '使わない文字（l）');
        Assert::false(LinkToken::isValid(str_repeat('a', 25) . '/'));
    },
    '貼り付けたリンクから合い札を取り出す' => static function (): void {
        $token = '0123456789abcdefghjkmnpqrs';
        Assert::same($token, LinkToken::extract('https://example.test/link/' . $token));
        Assert::same($token, LinkToken::extract("  https://example.test/app/link/{$token}\n"), '前後の空白とサブディレクトリ');
        Assert::same($token, LinkToken::extract('<https://example.test/link/' . $token . '>'), 'メールが付けた括弧');
        Assert::same($token, LinkToken::extract('HTTPS://EXAMPLE.TEST/LINK/' . strtoupper($token)), '大文字になっていても');
        Assert::same($token, LinkToken::extract($token), '合い札だけ');
    },
    '合い札の無い文字からは取り出さない' => static function (): void {
        Assert::null(LinkToken::extract(''));
        Assert::null(LinkToken::extract('ABC23-DEF45'), '10 文字の引き継ぎコード');
        Assert::null(LinkToken::extract('https://example.test/link/short'));
        Assert::null(LinkToken::extract('https://example.test/link/' . str_repeat('a', 27)), '長すぎる');
        Assert::null(LinkToken::extract('https://example.test/favorites'));
    },
    '期限は QR コードが 10 分、コピー用のリンクが 24 時間' => static function (): void {
        Assert::same(600, LinkToken::LIFETIME[LinkToken::KIND_QR]);
        Assert::same(86400, LinkToken::LIFETIME[LinkToken::KIND_URL]);
    },
    '保存するのはハッシュだけ（合い札そのものと違う）' => static function (): void {
        $token = LinkToken::generate();
        Assert::same(64, strlen(LinkToken::hash($token)));
        Assert::true(LinkToken::hash($token) !== $token);
    },
];
