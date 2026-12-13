<?php

declare(strict_types=1);

namespace DropTime\Fetch;

use DateTimeImmutable;
use DateTimeZone;
use DropTime\Db\Database;
use DropTime\Import\PdfColumnText;
use DropTime\Parser\HyTek\HyTekMeetProgramParser;
use Throwable;

/**
 * 主催クラブが自分のサイトに公開する大会ページから、組分け表（Hy-Tek の Meet Program・PDF）を取り込む。
 *
 * 速報サイト（results.swimmeets.ca）に載らない大会がある（主催クラブが自分のサイトにだけ載せる）。
 * そういう大会も、組分け表は主催クラブの大会ページに大会の数日前から公開される。組分け表には
 * 全選手の組・レーン・申告タイムと、組ごとの開始予定時刻が書かれている。
 *
 *   1. config の fetch.host_pages（主催クラブの「大会の一覧」ページ。例: GoMotion の meets--events）を読み、
 *      同じサイトの中の大会ページへのリンクを集める
 *   2. 大会ページの PDF へのリンクを集め、まだ見ていない PDF だけをダウンロードして、組分け表かどうか判定する
 *      （PDF の URL は版ごとに変わるので、1 つの URL は 1 回だけ読む）
 *   3. 組分け表の顔ぶれが前回から変わった大会だけ、PDF を 2 段組みから起こして 1 つにまとめ、取り込んで投入する
 *      - 終わった大会・クラブ（fetch.club_code）の選手が出ていない大会は入れない
 *      - 既に結果が入っている大会には入れない（結果を組分け表で置き換えて消さないため）
 *   4. 投入した大会は、PDF の原本を var/manual/sources/host-<ページ名> に残し、出典の証拠を撮る
 *
 * 状態は var/fetch/host-pages.json。
 */
final class HostMeetPages
{
    /** @var array{pdfs: array<string, array<string, mixed>>, meets: array<string, array<string, mixed>>} */
    private array $state = ['pdfs' => [], 'meets' => []];

    /** @var callable(string): void */
    private $log;

    /**
     * @param list<string>     $listPages 主催クラブの「大会の一覧」ページの URL
     * @param callable(string): void $log
     */
    public function __construct(
        private readonly Database $db,
        private readonly PortalClient $client,
        private readonly array $listPages,
        private readonly string $stateFile,
        private readonly string $sourcesDir,
        private readonly string $clubCode,
        callable $log,
        private readonly ?\Closure $afterCommit = null,
        private readonly ?PdfColumnText $pdf = null,
        private readonly string $pdftotext = '/usr/bin/pdftotext',
    ) {
        $this->log = $log;
    }

    /**
     * @return array{checked: int, unchanged: int, imported: list<array<string, mixed>>,
     *               skipped: list<array<string, string>>, failed: list<array<string, string>>}
     */
    public function run(): array
    {
        $this->loadState();
        $summary = ['checked' => 0, 'unchanged' => 0, 'imported' => [], 'skipped' => [], 'failed' => []];

        foreach ($this->listPages as $listUrl) {
            try {
                $list = $this->client->get($listUrl);
            } catch (Throwable $e) {
                $summary['failed'][] = ['folder' => $listUrl, 'note' => $e->getMessage()];

                continue;
            }

            if ($list['status'] !== 200) {
                $summary['failed'][] = ['folder' => $listUrl, 'note' => "大会の一覧を読めませんでした（HTTP {$list['status']}）"];

                continue;
            }

            $pages = self::meetPageLinks($list['body'], $listUrl);
            ($this->log)(sprintf('主催クラブの大会ページ: %d 件（%s）', count($pages), $listUrl));

            foreach ($pages as $pageUrl) {
                $summary['checked']++;

                try {
                    $result = $this->process($pageUrl);
                } catch (Throwable $e) {
                    $result = ['status' => 'failed', 'note' => $e->getMessage()];
                }

                $this->state['meets'][$pageUrl] = array_merge($this->state['meets'][$pageUrl] ?? [], $result['state'] ?? [], [
                    'status' => $result['status'],
                    'note' => $result['note'] ?? '',
                    'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
                ]);
                $this->saveState();

                $label = self::label($pageUrl);

                match ($result['status']) {
                    'imported' => $summary['imported'][] = ['folder' => $label] + $result['import'],
                    'failed' => $summary['failed'][] = ['folder' => $label, 'note' => (string) ($result['note'] ?? '')],
                    'unchanged' => $summary['unchanged']++,
                    default => $summary['skipped'][] = ['folder' => $label, 'status' => $result['status'], 'note' => (string) ($result['note'] ?? '')],
                };

                ($this->log)(sprintf('  → %s: %s %s', $label, $result['status'], $result['note'] ?? ''));
            }
        }

        return $summary;
    }

    /**
     * 「大会の一覧」ページから、同じサイト・同じクラブの大会ページへのリンクを集める。
     *
     * @return list<string>
     */
    public static function meetPageLinks(string $html, string $listUrl): array
    {
        $parts = parse_url($listUrl);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
        $path = (string) ($parts['path'] ?? '');

        // GoMotion: /team/<クラブ>/page/meets--events/<大会>
        if (preg_match('#^(/team/[^/]+/page/[^/]+)/#', $path, $m) !== 1) {
            return [];
        }

        $section = $m[1];
        $links = [];

        foreach (self::hrefs($html) as $href) {
            $url = self::absolute($href, $origin);

            if ($url === null || !str_starts_with($url, $origin . $section . '/')) {
                continue;
            }

            $url = strtok($url, '#?') ?: $url;

            if ($url === $origin . $path || substr_count(substr($url, strlen($origin . $section . '/')), '/') > 0) {
                continue;
            }

            $links[$url] = true;
        }

        return array_keys($links);
    }

    /**
     * 大会ページから、別のサイトに置かれた速報（Hy-Tek の「<フォルダ>/index.htm」か「evtindex.htm」）へのリンクを集める。
     *
     * @return list<string>
     */
    public static function liveResultLinks(string $html, string $pageUrl): array
    {
        $host = strtolower((string) parse_url($pageUrl, PHP_URL_HOST));
        $links = [];

        foreach (self::hrefs($html) as $href) {
            $parts = parse_url(trim($href));

            if (!in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
                || strtolower((string) ($parts['host'] ?? '')) === $host
                || preg_match('#^/[^/]+/(?:evt)?index\.html?$#i', (string) ($parts['path'] ?? '')) !== 1) {
                continue;
            }

            $links[$parts['scheme'] . '://' . $parts['host'] . $parts['path']] = true;
        }

        return array_keys($links);
    }

    /**
     * 状態ファイルから、今読むべき速報の置き場（まだ終わっていない・終わって間もない大会）を返す。
     *
     * @param list<string> $skipHosts 別の仕組みで読んでいるサイト（速報サイトなど）
     * @return list<array{base: string, folder: string, page: string, meet_id: ?int}> meet_id は取り込んだ大会（まだなら null）
     */
    public static function liveFolders(string $stateFile, string $today, array $skipHosts = []): array
    {
        $state = is_file($stateFile) ? json_decode((string) file_get_contents($stateFile), true) : null;
        $skip = array_map('strtolower', $skipHosts);
        $found = [];

        foreach ((array) ($state['meets'] ?? []) as $page => $meet) {
            if (!is_array($meet) || in_array($meet['status'] ?? '', ['no_club', 'finished'], true)) {
                continue;
            }

            $start = (string) ($meet['meet_start'] ?? '');
            $end = (string) ($meet['meet_end'] ?? $start);

            // 結果の差し替えに備え、終わった翌日までは読む。
            if ($start === '' || $start > $today || date('Y-m-d', (int) strtotime($end . ' +1 day')) < $today) {
                continue;
            }

            foreach ((array) ($meet['live'] ?? []) as $link) {
                if (preg_match('#^(https?://([^/]+)/)([^/]+)/[^/]+$#i', (string) $link, $m) !== 1 || in_array(strtolower($m[2]), $skip, true)) {
                    continue;
                }

                $found[$m[1] . $m[3]] = [
                    'base' => $m[1],
                    'folder' => $m[3],
                    'page' => (string) $page,
                    'meet_id' => isset($meet['meet_id']) ? (int) $meet['meet_id'] : null,
                ];
            }
        }

        return array_values($found);
    }

    /**
     * 大会ページの PDF へのリンク（同じサイトのもの）。
     *
     * @return list<string>
     */
    public static function pdfLinks(string $html, string $pageUrl): array
    {
        $parts = parse_url($pageUrl);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
        $links = [];

        foreach (self::hrefs($html) as $href) {
            $url = self::absolute($href, $origin);

            if ($url !== null && str_starts_with($url, $origin . '/') && preg_match('/\.pdf$/i', strtok($url, '#?') ?: $url) === 1) {
                $links[$url] = true;
            }
        }

        return array_keys($links);
    }

    /**
     * @return array{status: string, note?: string, state?: array<string, mixed>, import?: array<string, mixed>}
     */
    private function process(string $pageUrl): array
    {
        ($this->log)('確認中: ' . self::label($pageUrl));
        $page = $this->client->get($pageUrl);

        if ($page['status'] !== 200) {
            return ['status' => 'failed', 'note' => "大会ページを読めませんでした（HTTP {$page['status']}）"];
        }

        // 大会中の速報（Hy-Tek の目次）へのリンク。主催クラブが別の置き場に出すことがある。
        $this->state['meets'][$pageUrl]['live'] = self::liveResultLinks($page['body'], $pageUrl);

        $programs = [];

        foreach (self::pdfLinks($page['body'], $pageUrl) as $pdfUrl) {
            $known = $this->state['pdfs'][$pdfUrl] ?? null;

            if ($known === null) {
                $known = $this->inspectPdf($pdfUrl);
                $this->state['pdfs'][$pdfUrl] = $known;
                $this->saveState();
            }

            if (($known['program'] ?? false) === true && is_file((string) $known['file'])) {
                $programs[$pdfUrl] = (string) $known['file'];
            }
        }

        if ($programs === []) {
            return ['status' => 'not_results', 'note' => '組分け表（Meet Program）がまだありません'];
        }

        ksort($programs);
        $signature = hash('sha256', implode("\n", array_keys($programs)));
        $previous = $this->state['meets'][$pageUrl] ?? null;

        if ($previous !== null && ($previous['signature'] ?? null) === $signature) {
            return ['status' => 'unchanged', 'note' => '前回から変化なし', 'state' => ['signature' => $signature]];
        }

        $state = ['signature' => $signature];
        $extractor = $this->pdf ?? PdfColumnText::fromConfig();
        $text = '';

        foreach ($programs as $pdfUrl => $file) {
            $text .= HyTekMeetProgramParser::FILE_MARKER . ' ' . basename((string) parse_url($pdfUrl, PHP_URL_PATH)) . "\n";
            $text .= $extractor->extract($file) . "\n";
        }

        $parsed = (new HyTekMeetProgramParser())->parse($text);
        $meet = $parsed->meet();

        if ($meet === null || $meet->name === '' || $meet->startDate === '') {
            return ['status' => 'failed', 'note' => '組分け表から大会名と日付を読めませんでした', 'state' => $state];
        }

        $state += ['meet_name' => $meet->name, 'meet_start' => $meet->startDate, 'meet_end' => $meet->endDate];
        ($this->log)(sprintf('  %s（%s〜%s）組分け表 %d 本', $meet->name, $meet->startDate, $meet->endDate ?? $meet->startDate, count($programs)));

        if (($meet->endDate ?? $meet->startDate) < $this->today()) {
            return ['status' => 'finished', 'note' => '終わった大会（組分け表は入れない）', 'state' => $state];
        }

        $clubFound = false;

        foreach ($parsed->events() as $event) {
            foreach ($event->entries() as $entry) {
                if (strcasecmp((string) $entry->teamCode, $this->clubCode) === 0) {
                    $clubFound = true;

                    break 2;
                }
            }
        }

        if (!$clubFound) {
            return ['status' => 'no_club', 'note' => "{$this->clubCode} の選手が出ていない大会", 'state' => $state];
        }

        $results = (int) $this->db->selectValue(
            'SELECT COUNT(*) FROM results r JOIN events e ON e.id = r.event_id JOIN meets m ON m.id = e.meet_id'
            . ' WHERE m.name = :name AND m.start_date = :start',
            ['name' => $meet->name, 'start' => $meet->startDate]
        );

        if ($results > 0) {
            return ['status' => 'has_results', 'note' => '結果が入っている大会（組分け表で置き換えない）', 'state' => $state];
        }

        // 原本を残す（出典の証拠・再パース用）。
        $final = rtrim($this->sourcesDir, '/') . '/host-' . self::label($pageUrl);
        self::removeDir($final);
        @mkdir($final, 0775, true);

        foreach ($programs as $pdfUrl => $file) {
            copy($file, $final . '/' . basename((string) parse_url($pdfUrl, PHP_URL_PATH)));
        }

        file_put_contents($final . '/meet-page.html', $page['body']);

        $html = "<!-- DropTime: HostMeetPages が結合した組分け表 -->\n<html><body>\n<pre>\n"
            . htmlspecialchars(str_replace("\f", "\n", $text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . "\n</pre>\n</body></html>\n";
        $import = MeetImport::commit($this->db, $html, 'host-' . self::label($pageUrl), $pageUrl);

        if ($this->afterCommit !== null) {
            ($this->afterCommit)($import['meet_id'], $pageUrl, $final);
        }

        return [
            'status' => 'imported',
            'note' => $import['meet_name'] . '（組分け表）',
            'state' => $state + ['meet_id' => $import['meet_id']],
            'import' => $import + ['pages' => count($programs)],
        ];
    }

    /**
     * PDF をダウンロードし、組分け表かどうかを最初の数ページで判定する。組分け表だけ手元に残す。
     *
     * @return array{program: bool, file: ?string, checked_at: string, note?: string}
     */
    private function inspectPdf(string $pdfUrl): array
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $response = $this->client->get($pdfUrl);

        if ($response['status'] !== 200 || !str_starts_with($response['body'], '%PDF-')) {
            return ['program' => false, 'file' => null, 'checked_at' => $now, 'note' => "PDF を読めませんでした（HTTP {$response['status']}）"];
        }

        $dir = dirname($this->stateFile) . '/host-pdfs';
        @mkdir($dir, 0775, true);
        $file = $dir . '/' . substr(hash('sha256', $pdfUrl), 0, 16) . '.pdf';
        file_put_contents($file, $response['body']);

        $head = (string) shell_exec(sprintf(
            '%s -layout -enc UTF-8 -l 3 %s - 2>/dev/null',
            escapeshellarg($this->pdftotext),
            escapeshellarg($file)
        ));

        $isProgram = preg_match('/^\s*Meet Program\b/m', $head) === 1
            && preg_match('/Starts at\s+\d{1,2}:\d{2}\s*[AP]M/i', $head) === 1;

        if (!$isProgram) {
            @unlink($file);

            return ['program' => false, 'file' => null, 'checked_at' => $now];
        }

        return ['program' => true, 'file' => $file, 'checked_at' => $now];
    }

    /** @return list<string> */
    private static function hrefs(string $html): array
    {
        preg_match_all('/href\s*=\s*"([^"]+)"/i', $html, $m);

        return array_map(static fn (string $h): string => html_entity_decode($h, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[1]);
    }

    private static function absolute(string $href, string $origin): ?string
    {
        if (preg_match('#^https?://#i', $href) === 1) {
            return $href;
        }

        if (str_starts_with($href, '//')) {
            return 'https:' . $href;
        }

        if (str_starts_with($href, '/')) {
            return $origin . $href;
        }

        return null;
    }

    /** 大会ページの URL の最後の部分（"jingle-bell"）。 */
    public static function label(string $pageUrl): string
    {
        $path = trim((string) parse_url($pageUrl, PHP_URL_PATH), '/');
        $last = substr($path, (int) strrpos('/' . $path, '/'));

        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $last) ?: 'page';
    }

    private function today(): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone('America/Toronto')))->format('Y-m-d');
    }

    private function loadState(): void
    {
        if (!is_file($this->stateFile)) {
            return;
        }

        $decoded = json_decode((string) file_get_contents($this->stateFile), true);

        if (is_array($decoded)) {
            $this->state = [
                'pdfs' => is_array($decoded['pdfs'] ?? null) ? $decoded['pdfs'] : [],
                'meets' => is_array($decoded['meets'] ?? null) ? $decoded['meets'] : [],
            ];
        }
    }

    private function saveState(): void
    {
        @mkdir(dirname($this->stateFile), 0775, true);
        $temporary = $this->stateFile . '.tmp';
        file_put_contents($temporary, json_encode($this->state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($temporary, $this->stateFile);
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (glob($dir . '/{,.}[!.,!..]*', GLOB_BRACE) ?: [] as $path) {
            is_dir($path) ? self::removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
