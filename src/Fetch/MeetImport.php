<?php

declare(strict_types=1);

namespace DropTime\Fetch;

use DropTime\Db\Database;
use DropTime\Import\ImportException;
use DropTime\Import\ImportRepository;
use DropTime\Import\ImportService;
use DropTime\Import\UploadValidator;

/**
 * 自動の取得で集めたページ（1 つの HTML にまとめたもの）を、取り込み → 投入まで進める。
 * 速報サイトの取得（LatestRecordsFetcher）と、主催クラブの大会ページの取得（HostMeetPages）が使う。
 *
 * 手でアップロードしたときは確認画面を経て人が投入するが、ここでは確認画面を通さずに投入する。
 * 既に投入済みの大会（大会名と開始日が同じ）なら、管理者が確認画面で直した値（会場・主催など）を残す。
 */
final class MeetImport
{
    /**
     * @return array{meet_id: int, meet_name: string, import_id: int, is_new: bool, events: int, entries: int, results: int}
     */
    public static function commit(Database $db, string $html, string $label, string $sourceUrl): array
    {
        $temporary = tempnam(sys_get_temp_dir(), 'hytek');

        if ($temporary === false || file_put_contents($temporary, $html) === false) {
            throw new ImportException('一時ファイルを作れませんでした。');
        }

        try {
            $uploaded = (new UploadValidator())->inspect($temporary, $label . '.html');
            $service = ImportService::create($db);
            $id = $service->receive($uploaded);
        } finally {
            @unlink($temporary);
        }

        $repository = new ImportRepository($db);
        $repository->mergeSummary($id, ['source_url' => $sourceUrl, 'fetched_automatically' => true]);
        $row = $repository->find($id);
        $summary = $row === null ? [] : ImportRepository::summaryOf($row);

        if (($row['status'] ?? '') !== 'parsed') {
            throw new ImportException('パースに失敗しました: ' . ($summary['error'] ?? '不明') . "（取り込み #{$id}）");
        }

        if ((int) ($summary['counts']['results'] ?? 0) === 0 && (int) ($summary['counts']['entries'] ?? 0) === 0) {
            $service->discard($id);

            throw new ImportException("結果もエントリーも 1 件も読み取れませんでした（取り込み #{$id} は破棄）");
        }

        $meet = is_array($summary['meet'] ?? null) ? $summary['meet'] : [];
        $meet = array_map(static fn (mixed $v): ?string => $v === null ? null : (string) $v, $meet);

        $existing = $db->selectOne(
            'SELECT id, name, start_date, end_date, course, host, venue FROM meets WHERE name = :name AND start_date = :start',
            ['name' => (string) ($meet['name'] ?? ''), 'start' => (string) ($meet['start_date'] ?? '')]
        );

        if ($existing !== null) {
            $meet = [
                'name' => (string) $existing['name'],
                'start_date' => (string) $existing['start_date'],
                'end_date' => $existing['end_date'] === null ? null : (string) $existing['end_date'],
                'course' => (string) $existing['course'],
                'host' => $existing['host'] === null ? null : (string) $existing['host'],
                'venue' => $existing['venue'] === null ? null : (string) $existing['venue'],
            ];
        }

        $stats = $service->commit($id, $meet + ['name' => '', 'start_date' => '', 'course' => '']);

        return [
            'meet_id' => $stats['meet_id'],
            'meet_name' => (string) $meet['name'],
            'import_id' => $id,
            'is_new' => $existing === null,
            'events' => $stats['events'],
            'entries' => $stats['entries'],
            'results' => $stats['results'],
        ];
    }
}
