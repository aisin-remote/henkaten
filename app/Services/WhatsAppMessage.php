<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Henkaten;
use App\Models\HenkatenManPeriod;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class WhatsAppMessage
{
    private const HEADER = '------ *AIIA HENKATEN ALERT* ------';

    private const FOOTER = '------ BY AISIN BISA ------';

    public static function incident(Henkaten $incident, string $reportedBy): string
    {
        $incident->loadMissing('line');

        return implode("\n", array_merge(
            [self::HEADER, '', '```'],
            self::incidentDetails($incident, $reportedBy),
            ['```', '', 'Lihat detail / Tangani:', self::caseUrl($incident), '', self::FOOTER]
        ));
    }

    public static function progress(Henkaten $incident, string $pic): string
    {
        $incident->loadMissing(['line.origin', 'troubleshoot', 'qualityInspection', 'approval']);
        $troubleshoot = $incident->troubleshoot;
        $quality = $incident->qualitySummary();
        $hasManPeriod = $incident->{'4M'} === 'man' && $incident->manPeriod;
        $lines = [self::HEADER, '', '```'];
        array_push($lines, ...self::incidentDetails($incident, $pic));
        array_push($lines, '```', '', 'TROUBLESHOOT', '', '```');

        self::append($lines, 'TROUBLESHOOT', $troubleshoot?->troubleshoot);
        self::append($lines, $hasManPeriod ? 'DITANGANI' : 'TIME', $troubleshoot?->created_at
            ? ($hasManPeriod ? $troubleshoot->created_at->copy()->timezone(config('app.timezone'))->format('d-m-Y H:i')
                : self::dateTime($troubleshoot->created_at))
            : null);
        self::append($lines, 'RESULT CHECK', $troubleshoot?->result_check);
        self::append($lines, 'PIC SAFETY', $troubleshoot?->pic_safety);
        self::append($lines, 'INSPECTION REPORT', $quality['inspection_report']);
        self::append($lines, 'PART', $quality['part']);
        self::append($lines, 'BEFORE TREATMENT', $quality['before_treatment']);
        self::append($lines, 'AFTER TREATMENT', $quality['after_treatment']);
        self::append($lines, 'PIC QUALITY', $quality['pic_quality']);
        if ($quality['state'] !== 'legacy') {
            self::append($lines, 'QUALITY SCOPE', $quality['badge_label']);
            if ($quality['approved_by']) {
                self::append($lines, 'QUALITY APPROVED', $quality['approved_by']);
            }
        }
        self::append($lines, 'DONE BY', $troubleshoot?->employee?->name ?? $troubleshoot?->done_by);

        if ($incident->{'4M'} === 'man') {
            // MAN stores one troubleshoot row for each operator replacement.
            $incident->loadMissing(['troubleshoots.manBefore', 'troubleshoots.manAfter', 'troubleshoots.picBefore', 'troubleshoots.picAfter']);
            foreach ($incident->troubleshoots as $replacement) {
                if ($replacement->employee_before_id || $replacement->employee_after_id) {
                    $lines[] = '';
                    self::append($lines, 'MP DIGANTI', self::employee($replacement->manBefore));
                    self::append($lines, 'MP PENGGANTI', self::employee($replacement->manAfter));
                }
                if ($replacement->pic_after_id) {
                    self::append($lines, 'JP DIGANTI', self::employee($replacement->picBefore));
                    self::append($lines, 'JP PENGGANTI', self::employee($replacement->picAfter));
                }
            }
        }

        $lines[] = '```';
        $lines[] = '';
        $lines[] = 'Lihat detail / Tangani:';
        $lines[] = self::caseUrl($incident);
        $lines[] = '';
        $lines[] = self::FOOTER;

        return implode("\n", $lines);
    }

    public static function managerEscalation(Henkaten $incident, string $approvedBy): string
    {
        $incident->loadMissing(['line.origin', 'troubleshoot']);
        $originName = mb_strtoupper(trim((string) ($incident->line?->origin?->name ?: 'PLANT')));

        return implode("\n", array_merge(
            [
                '------ *ESKALASI MANAGER — BELUM APPROVE QUALITY* ------',
                '',
                '```',
                'STATUS SCOPE  : INTERNAL '.$originName.' ONLY (HOLD CROSS-PLANT)',
                'APPROVED (JP) : '.self::clean($approvedBy),
            ],
            self::incidentDetails($incident, $approvedBy),
            [
                '```',
                '',
                'Kasus ini telah di-approve oleh JP tanpa menunggu Manager/Quality Approval.',
                'Judgement OK/NG dibatasi hanya di internal plant '.$originName.' sampai Quality menyetujui.',
                '',
                'Lihat detail / Konfirmasi Mengetahui:',
                self::caseUrl($incident),
                '',
                self::FOOTER,
            ]
        ));
    }

    public static function dailySummary(
        string $plant,
        Carbon $date,
        int $total,
        int $solved,
        int $unsolved,
        Collection $pending,
        Carbon $asOf
    ): string {
        $lines = [
            self::HEADER,
            '',
            '```',
            'LINE GROUP     : '.self::clean($plant),
            'TANGGAL REKAP  : '.self::clean($date->format('d-m-Y')),
            'TOTAL HENKATEN : '.self::clean((string) $total),
            'SOLVED         : '.self::clean((string) $solved),
            'UNSOLVED       : '.self::clean((string) $unsolved),
            '```',
        ];

        if ($pending->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'PENGINGAT KASUS TERTUNDA';
            $lines[] = 'Kasus yang sudah menunggu lebih dari 24 jam per '.$asOf->format('d-m-Y').' pukul '.$asOf->format('H:i').' WIB.';
        }

        foreach ($pending->groupBy(fn ($item) => $item['stage'] === 'Waiting Troubleshoot'
            ? 'MENUNGGU TROUBLESHOOT' : 'MENUNGGU APPROVAL') as $heading => $items) {
            $lines[] = '';
            $lines[] = $heading.' : '.$items->count();

            foreach ($items as $item) {
                $incident = $item['incident'];
                $minutes = $item['since']->diffInMinutes($asOf);
                $days = intdiv($minutes, 1440);
                $hours = intdiv($minutes % 1440, 60);

                $lines[] = '```';
                $lines[] = '- Line       : '.self::clean($incident->line?->name);
                if ($incident->case_number) $lines[] = '  No. kasus  : '.self::clean($incident->case_number);
                if ($incident->machine_label) $lines[] = '  Mesin      : '.self::clean($incident->machine_label);
                $lines[] = '  Description: '.self::clean($incident->abnormality);
                $lines[] = '  Status     : '.self::clean($item['stage']);
                $lines[] = '  Date       : '.self::clean(self::eventDate($incident->date ?? $incident->created_at));
                $lines[] = '  Since      : '.$item['since']->format('d-m-Y H:i').' WIB';
                $lines[] = '  Waiting    : '.$days.' hari '.$hours.' jam '.($minutes % 60).' menit';
                $lines[] = '';
                $lines[] = '```';
                $lines[] = 'Lihat detail / Tangani:';
                $lines[] = self::caseUrl($incident);
                $lines[] = '';
            }
        }

        $lines[] = '';
        $lines[] = self::FOOTER;

        return implode("\n", $lines);
    }

    private static function caseUrl(Henkaten $incident): string
    {
        // Use the public application URL for messages, including those built by cron.
        return rtrim(config('app.url'), '/').route('henkaten.show', ['henkaten' => $incident->id], false);
    }

    private static function incidentDetails(Henkaten $incident, string $pic): array
    {
        $status = $incident->line?->getAttribute('status_'.$incident->{'4M'}) ?: $incident->status;
        $tableNumbers = $incident->table_numbers;
        $period = $incident->{'4M'} === 'man' ? $incident->manPeriod : null;

        return [
            ...($incident->case_number ? ['NO KASUS      : '.self::clean($incident->case_number)] : []),
            'LINE          : '.self::clean($incident->line?->name),
            'LINE STATUS   : '.self::clean($status),
            '4M            : '.self::clean($incident->{'4M'}),
            ...($incident->machine_label ? ['MESIN         : '.self::clean($incident->machine_label)] : []),
            'Category      : '.self::clean($incident->category),
            ...($tableNumbers !== '' ? ['TABLE NO      : '.self::clean($tableNumbers)] : []),
            'ABNORMALITY   : '.self::clean($incident->abnormality),
            ...($period ? self::manPeriodDetails($period, $incident->date) : [
                'TIME          : '.self::dateTime($incident->date),
            ]),
            'PIC           : '.self::clean($pic),
        ];
    }

    private static function manPeriodDetails(HenkatenManPeriod $period, mixed $reportedAt): array
    {
        $timezone = config('app.timezone');
        $reported = Carbon::parse($reportedAt)->timezone($timezone);
        $start = $period->starts_at->copy()->timezone($timezone);
        $expected = $period->expected_end_at->copy()->timezone($timezone);
        $finished = $period->ended_at?->copy()->timezone($timezone);
        $short = $start->isSameDay($reported) && $start->isSameDay($expected);
        $rangeFormat = $short ? 'H:i' : 'd-m-Y H:i';
        $finishFormat = $short && $finished?->isSameDay($start) ? 'H:i' : 'd-m-Y H:i';
        $duration = '-';
        if ($finished) {
            $minutes = max(0, $start->diffInMinutes($finished, false));
            $hours = intdiv($minutes, 60);
            $remainder = $minutes % 60;
            $duration = trim(($hours ? $hours.' jam' : '').($remainder ? ' '.$remainder.' menit' : '')) ?: '0 menit';
        }

        return [
            'DILAPORKAN    : '.$reported->format('d-m-Y H:i'),
            'PERIODE       : '.$start->format($rangeFormat).' - '.$expected->format($rangeFormat),
            'SELESAI       : '.($finished?->format($finishFormat) ?? 'Belum selesai'),
            'DURASI        : '.$duration,
        ];
    }

    private static function append(array &$lines, string $label, mixed $value): void
    {
        $value = self::clean($value);

        if ($value !== '' && $value !== '-') {
            $lines[] = str_pad($label, 18).' : '.$value;
        }
    }

    private static function employee(?Employee $employee): string
    {
        if (! $employee) {
            return 'Tidak tersedia';
        }

        return $employee->name.(filled($employee->npk) ? ' (NPK '.$employee->npk.')' : '');
    }

    private static function clean(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['*', '`'], '', (string) $value)));
    }

    private static function dateTime(mixed $value): string
    {
        return Carbon::parse($value)
            ->timezone(config('app.timezone'))
            ->locale('en')
            ->translatedFormat('j F Y, g:i A');
    }

    private static function eventDate(mixed $value): string
    {
        return Carbon::parse($value)
            ->timezone(config('app.timezone'))
            ->format('Y-m-d');
    }
}
