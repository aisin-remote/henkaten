<?php

namespace App\Services;

use App\Models\Henkaten;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class WhatsAppMessage
{
    public static function incident(Henkaten $incident, string $reportedBy): string
    {
        $incident->loadMissing(['line.origin', 'shift']);

        return implode("\n", [
            '🚨 *HENKATEN BARU*',
            '',
            '*'.self::clean($incident->line?->origin?->name).' · '.self::clean($incident->line?->name).'*',
            'Shift produksi : '.self::clean($incident->shift?->name),
            'Status          : '.self::statusIcon($incident->status).' '.strtoupper(self::clean($incident->status)),
            '4M              : '.strtoupper(self::clean($incident->{'4M'})),
            'Kategori        : '.self::clean($incident->category),
            '',
            '*Abnormality*',
            self::clean($incident->abnormality),
            '',
            'Waktu           : '.self::dateTime($incident->date),
            'Dilaporkan oleh : '.self::clean($reportedBy),
            'ID kejadian     : '.self::reference($incident),
        ]);
    }

    public static function progress(
        Henkaten $incident,
        string $verifiedBy,
        string $title,
        string $nextApproval
    ): string {
        $incident->loadMissing(['line.origin', 'shift', 'troubleshoot']);
        $troubleshoot = $incident->troubleshoot;
        $originalStatus = strtoupper(self::clean($incident->status));
        $currentStatus = strtoupper(self::clean(
            $incident->line?->getAttribute('status_'.$incident->{'4M'}) ?: $incident->status
        ));
        $lineStatus = $originalStatus === $currentStatus
            ? $currentStatus
            : $originalStatus.' → '.$currentStatus;
        $lines = [
            '✅ *'.strtoupper(self::clean($title)).'*',
            '',
            '*'.self::clean($incident->line?->origin?->name).' · '.self::clean($incident->line?->name).'*',
            'Status kejadian : '.($incident->is_done ? 'SELESAI' : 'DALAM PENANGANAN'),
            'Status line     : '.$lineStatus,
            '4M              : '.strtoupper(self::clean($incident->{'4M'})),
            '',
            '*Troubleshoot*',
            self::clean($troubleshoot?->troubleshoot),
        ];

        self::append($lines, 'Hasil pengecekan', $troubleshoot?->result_check);
        self::append($lines, 'Inspeksi', $troubleshoot?->inspection_report);
        self::append($lines, 'Part', $troubleshoot?->part);
        self::append($lines, 'Sebelum treatment', $troubleshoot?->before_treatment);
        self::append($lines, 'Sesudah treatment', $troubleshoot?->after_treatment);
        self::append($lines, 'PIC Safety', $troubleshoot?->pic_safety);
        self::append($lines, 'PIC Quality', $troubleshoot?->pic_quality);
        self::append($lines, 'Dikerjakan oleh', $troubleshoot?->done_by);

        $lines[] = 'Diverifikasi oleh: '.self::clean($verifiedBy);
        $lines[] = 'Waktu selesai   : '.self::dateTime($troubleshoot?->created_at ?? now());
        $lines[] = '';
        $lines[] = 'Approval berikutnya: '.self::clean($nextApproval);
        $lines[] = 'ID kejadian       : '.self::reference($incident);

        return implode("\n", $lines);
    }

    public static function dailySummary(
        string $plant,
        Carbon $date,
        int $total,
        int $solved,
        int $unsolved,
        Collection $pending
    ): string {
        $lines = [
            '📊 *RINGKASAN HARIAN HENKATEN*',
            '',
            'Plant           : '.self::clean($plant),
            'Periode         : '.self::date($date),
            'Total kejadian  : '.$total,
            'Selesai         : '.$solved,
            'Belum selesai   : '.$unsolved,
            'Total backlog   : '.$pending->count(),
            '',
            '*Backlog aktif*',
        ];

        if ($pending->isEmpty()) {
            $lines[] = 'Tidak ada backlog aktif.';
        }

        foreach ($pending as $index => $incident) {
            $waiting = $incident->troubleshoot ? 'Menunggu approval' : 'Menunggu troubleshoot';
            $lines[] = ($index + 1).'. '.self::clean($incident->line?->name).' · '.strtoupper(self::clean($incident->status));
            $lines[] = '   '.self::clean($incident->abnormality);
            $lines[] = '   '.$waiting.' · '.self::dateTime($incident->date ?? $incident->created_at);
        }

        return implode("\n", $lines);
    }

    private static function append(array &$lines, string $label, mixed $value): void
    {
        $value = self::clean($value);

        if ($value !== '' && $value !== '-') {
            $lines[] = str_pad($label, 18).' : '.$value;
        }
    }

    private static function clean(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['*', '`'], '', (string) $value)));
    }

    private static function statusIcon(?string $status): string
    {
        return $status === 'stop' ? '🔴' : '🟡';
    }

    private static function reference(Henkaten $incident): string
    {
        return 'HKT-'.strtoupper(substr(str_replace('-', '', (string) $incident->id), 0, 8));
    }

    private static function dateTime(mixed $value): string
    {
        return Carbon::parse($value)
            ->timezone(config('app.timezone'))
            ->locale('id')
            ->translatedFormat('j M Y · H:i').' WIB';
    }

    private static function date(Carbon $value): string
    {
        return $value->copy()->locale('id')->translatedFormat('j M Y');
    }
}
