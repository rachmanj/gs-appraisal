<?php

namespace App\Support;

use App\Models\ChangeLog;

class ChangeLogPresenter
{
    private const FIELDS = [
        'plan_activity' => 'Plan Activity',
        'satuan' => 'Satuan',
        'indikator' => 'Indikator',
        'target' => 'Target',
        'sort' => 'Urutan',
    ];

    /**
     * Human-readable diff rows for a `master` change log.
     *
     * @return list<array{label: string, from: string, to: string}>
     */
    public static function rows(ChangeLog $log): array
    {
        if ($log->field !== 'master') {
            return [];
        }

        $old = self::decodeSnapshot($log->old_value);
        $new = self::decodeSnapshot($log->new_value);

        if ($old === null || $new === null) {
            return [];
        }

        return self::diffSnapshots($old, $new);
    }

    /**
     * Human-readable diff between a `before` and `after` master snapshot.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<array{label: string, from: string, to: string}>
     */
    public static function masterDiff(array $before, array $after): array
    {
        return self::diffSnapshots($before, $after);
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return list<array{label: string, from: string, to: string}>
     */
    private static function diffSnapshots(array $old, array $new): array
    {
        $rows = [];

        foreach (self::FIELDS as $key => $label) {
            if ($key === 'target') {
                $from = self::formatTarget($old);
                $to = self::formatTarget($new);
            } else {
                $from = self::formatValue($old[$key] ?? null);
                $to = self::formatValue($new[$key] ?? null);
            }

            if ($from === $to) {
                continue;
            }

            $rows[] = ['label' => $label, 'from' => $from, 'to' => $to];
        }

        if ($rows === []) {
            $rows[] = ['label' => 'Tanpa perubahan', 'from' => '', 'to' => ''];
        }

        return $rows;
    }

    /**
     * Whether the log should fall back to the raw rendering (not a recognised
     * `master` snapshot).
     */
    public static function isRaw(ChangeLog $log): bool
    {
        return self::decodeSnapshot($log->old_value) === null
            || self::decodeSnapshot($log->new_value) === null;
    }

    private static function decodeSnapshot(?string $json): ?array
    {
        if ($json === null || trim($json) === '') {
            return null;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function formatValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return (string) $value;
    }

    private static function formatTarget(array $snapshot): string
    {
        $month = $snapshot['target_month'] ?? null;
        $number = $snapshot['target_number'] ?? null;

        if ($month !== null && $month !== '') {
            return IndonesianMonth::numberToName((int) $month);
        }

        if ($number !== null && $number !== '') {
            $trimmed = NumberFormat::trim((string) $number);

            return $trimmed === '' ? '—' : $trimmed;
        }

        return '—';
    }
}
