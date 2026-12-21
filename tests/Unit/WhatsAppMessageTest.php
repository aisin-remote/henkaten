<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\Henkaten;
use App\Models\HenkatenManPeriod;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Shift;
use App\Models\Troubleshoot;
use App\Services\WhatsAppMessage;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

class WhatsAppMessageTest extends TestCase
{
    public function test_incident_message_uses_the_legacy_alert_format(): void
    {
        $incident = $this->incident();

        $message = WhatsAppMessage::incident($incident, 'MGR *Test*');

        $this->assertStringContainsString('AIIA HENKATEN ALERT', $message);
        $this->assertStringContainsString('LINE          : MA001', $message);
        $this->assertStringContainsString('LINE STATUS   : stop', $message);
        $this->assertStringContainsString('4M            : machine', $message);
        $this->assertStringContainsString('PIC           : MGR Test', $message);
        $this->assertSame(2, substr_count($message, '```'));
        $this->assertStringContainsString("```\nLINE          : MA001", $message);
        $this->assertStringContainsString('------ BY AISIN BISA ------', $message);
    }

    public function test_progress_message_uses_the_legacy_troubleshoot_format(): void
    {
        $incident = $this->incident();
        $incident->is_done = '1';
        $incident->line->status_machine = 'henkaten';
        $incident->setRelation('troubleshoot', (new Troubleshoot())->forceFill([
            'troubleshoot' => 'Reset sensor & cek kabel',
            'result_check' => 'ok',
            'done_by' => 'Teknisi A',
            'created_at' => Carbon::parse('2026-10-08 08:30:00'),
        ])->setRelation('employee', null));

        $message = WhatsAppMessage::progress($incident, 'Leader A');

        $this->assertStringContainsString('LINE STATUS   : henkaten', $message);
        $this->assertStringContainsString('TROUBLESHOOT       : Reset sensor & cek kabel', $message);
        $this->assertStringContainsString('RESULT CHECK       : ok', $message);
        $this->assertStringContainsString('DONE BY            : Teknisi A', $message);
        $this->assertSame(4, substr_count($message, '```'));
        $this->assertStringContainsString('------ BY AISIN BISA ------', $message);
        $this->assertStringNotContainsString('MP DIGANTI', $message);
    }

    public function test_all_alerts_include_the_canonical_case_link_outside_monospace_blocks(): void
    {
        config(['app.url' => 'https://henkaten.example.test/']);
        $incident = $this->incident();
        $url = 'https://henkaten.example.test/henkaten/'.$incident->id;
        $messages = [WhatsAppMessage::incident($incident, 'Leader'), WhatsAppMessage::progress($incident, 'Leader'),
            WhatsAppMessage::dailySummary('DC', Carbon::parse('2026-10-07'), 1, 0, 1,
                collect([['incident' => $incident, 'stage' => 'Waiting Troubleshoot', 'since' => Carbon::parse('2026-10-08')]]),
                Carbon::parse('2026-10-10 07:30'))];
        foreach ($messages as $message) {
            $this->assertStringContainsString("Lihat detail / Tangani:\n".$url, $message);
            foreach (explode('```', $message) as $index => $block) {
                if ($index % 2 === 1) $this->assertStringNotContainsString($url, $block);
            }
        }
    }

    public function test_man_progress_lists_every_replacement_with_names_npk_and_aligned_columns(): void
    {
        $incident = $this->incident();
        $incident->{'4M'} = 'man';
        $replacements = collect([
            $this->replacement('Rama *Eka*', '003067', 'Fajar', '002950'),
            $this->replacement('Agus', '002917', 'Jeri', '002854'),
        ]);
        $incident->setRelation('troubleshoot', $replacements->first());
        $incident->setRelation('troubleshoots', $replacements);

        $message = WhatsAppMessage::progress($incident, 'Leader');

        $this->assertStringContainsString("MP DIGANTI         : Rama Eka (NPK 003067)\nMP PENGGANTI       : Fajar (NPK 002950)", $message);
        $this->assertStringContainsString("MP DIGANTI         : Agus (NPK 002917)\nMP PENGGANTI       : Jeri (NPK 002854)", $message);
        $this->assertSame(2, substr_count($message, 'MP DIGANTI'));
        $this->assertSame(4, substr_count($message, '```'));
        $handlingBlock = explode('```', $message)[3];
        foreach (explode("\n", $handlingBlock) as $line) {
            if (str_contains($line, ':')) {
                $this->assertSame(19, strpos($line, ':'), $line);
            }
        }
    }

    public function test_man_progress_handles_missing_employee_data(): void
    {
        $incident = $this->incident();
        $incident->{'4M'} = 'man';
        $replacement = $this->replacement('Rama', '003067', 'Fajar', '002950');
        $replacement->setRelation('manBefore', null);
        $replacement->manAfter->npk = null;
        $incident->setRelation('troubleshoot', $replacement);
        $incident->setRelation('troubleshoots', collect([$replacement]));

        $message = WhatsAppMessage::progress($incident, 'Leader');

        $this->assertStringContainsString('MP DIGANTI         : Tidak tersedia', $message);
        $this->assertStringContainsString("MP PENGGANTI       : Fajar\n", $message);
    }

    public function test_man_progress_without_replacement_does_not_invent_employee_data(): void
    {
        $incident = $this->incident();
        $incident->{'4M'} = 'man';
        $unmapped = (new Troubleshoot)->setRelation('manBefore', null)->setRelation('manAfter', null)
            ->setRelation('picBefore', null)->setRelation('picAfter', null);
        $incident->setRelation('troubleshoots', collect([$unmapped]));

        $message = WhatsAppMessage::progress($incident, 'Leader');

        $this->assertStringNotContainsString('MP DIGANTI', $message);
        $this->assertStringNotContainsString('MP PENGGANTI', $message);
    }

    public function test_man_period_uses_compact_aligned_times_and_actual_duration(): void
    {
        $incident = $this->incident();
        $incident->{'4M'} = 'man';
        $incident->date = '2026-12-21 07:16:00';
        $incident->setRelation('manPeriod', new HenkatenManPeriod([
            'starts_at' => '2026-12-21 07:14:00',
            'expected_end_at' => '2026-12-21 18:16:00',
            'ended_at' => '2026-12-21 07:54:00',
        ]));
        $incident->setRelation('troubleshoot', new Troubleshoot(['created_at' => '2026-12-21 07:16:00']));
        $incident->setRelation('troubleshoots', collect());

        foreach ([WhatsAppMessage::incident($incident, 'JP'), WhatsAppMessage::progress($incident, 'Leader')] as $message) {
            $this->assertStringContainsString("DILAPORKAN    : 21-12-2026 07:16\nPERIODE       : 07:14 - 18:16\nSELESAI       : 07:54\nDURASI        : 40 menit", $message);
            $this->assertStringNotContainsString('AKHIR PERIODE', $message);
        }
        $this->assertStringContainsString('DITANGANI          : 21-12-2026 07:16', WhatsAppMessage::progress($incident, 'Leader'));
    }

    public function test_man_period_shows_dates_across_midnight_and_waits_for_actual_end(): void
    {
        $incident = $this->incident();
        $incident->{'4M'} = 'man';
        $incident->date = '2026-12-21 22:15:00';
        $period = new HenkatenManPeriod([
            'starts_at' => '2026-12-21 22:10:00',
            'expected_end_at' => '2026-12-22 06:00:00',
        ]);
        $incident->setRelation('manPeriod', $period);
        $this->assertStringContainsString("PERIODE       : 21-12-2026 22:10 - 22-12-2026 06:00\nSELESAI       : Belum selesai\nDURASI        : -",
            WhatsAppMessage::incident($incident, 'JP'));

        $period->ended_at = '2026-12-22 00:25:00';
        $this->assertStringContainsString("SELESAI       : 22-12-2026 00:25\nDURASI        : 2 jam 15 menit",
            WhatsAppMessage::incident($incident, 'JP'));
    }

    public function test_daily_summary_includes_totals_and_backlog(): void
    {
        $message = WhatsAppMessage::dailySummary(
            'MA ASSY',
            Carbon::parse('2026-10-07'),
            3,
            2,
            1,
            new Collection([[
                'incident' => $this->incident(),
                'stage' => 'Waiting Troubleshoot',
                'since' => Carbon::parse('2026-10-08 08:00:00'),
            ]]),
            Carbon::parse('2026-10-10 07:30:00')
        );

        $this->assertSame(4, substr_count($message, '```'));
        $this->assertStringContainsString(
            "```\nLINE GROUP     : MA ASSY\nTANGGAL REKAP  : 07-10-2026\nTOTAL HENKATEN : 3\nSOLVED         : 2\nUNSOLVED       : 1\n```",
            $message
        );
        $this->assertStringContainsString(
            "```\n- Line       : MA001\n  Description: Sensor error & mesin berhenti\n  Status     : Waiting Troubleshoot\n  Date       : 2026-10-08\n  Since      : 08-10-2026 08:00 WIB\n  Waiting    : 1 hari 23 jam 30 menit\n\n```",
            $message
        );
        $this->assertStringContainsString('MENUNGGU TROUBLESHOOT : 1', $message);
        $this->assertStringContainsString('Kasus yang sudah menunggu lebih dari 24 jam per 10-10-2026 pukul 07:30 WIB.', $message);
    }

    public function test_daily_summary_without_overdue_cases_omits_the_reminder(): void
    {
        $date = Carbon::parse('2026-10-19');
        $message = WhatsAppMessage::dailySummary('DC', $date, 2, 2, 0, collect(), $date->copy()->addDay());

        $this->assertStringContainsString('TANGGAL REKAP  : 19-10-2026', $message);
        $this->assertStringNotContainsString('PENGINGAT KASUS TERTUNDA', $message);
    }

    public function test_reminder_groups_have_aligned_columns_inside_monospace_blocks(): void
    {
        $message = WhatsAppMessage::dailySummary('DC', Carbon::parse('2026-10-19'), 2, 0, 2,
            collect([
                ['incident' => $this->incident(), 'stage' => 'Waiting Troubleshoot', 'since' => Carbon::parse('2026-10-17 07:30')],
                ['incident' => $this->incident(), 'stage' => 'Waiting Approval LDR', 'since' => Carbon::parse('2026-10-18 07:30')],
            ]), Carbon::parse('2026-10-20 07:30')
        );

        $this->assertSame(6, substr_count($message, '```'));
        $this->assertStringContainsString('MENUNGGU APPROVAL : 1', $message);
        foreach (explode("\n", $message) as $line) {
            if (preg_match('/^(?:- Line|  (?:Description|Status|Date|Since|Waiting))/', $line)) {
                $this->assertSame(13, strpos($line, ':'), $line);
            }
        }
    }

    private function replacement(string $beforeName, string $beforeNpk, string $afterName, string $afterNpk): Troubleshoot
    {
        $replacement = (new Troubleshoot)->forceFill([
            'employee_before_id' => 'before-'.$beforeNpk,
            'employee_after_id' => 'after-'.$afterNpk,
        ]);
        $replacement->setRelation('manBefore', (new Employee)->forceFill(['name' => $beforeName, 'npk' => $beforeNpk]));
        $replacement->setRelation('manAfter', (new Employee)->forceFill(['name' => $afterName, 'npk' => $afterNpk]));
        $replacement->setRelation('picBefore', null)->setRelation('picAfter', null);

        return $replacement;
    }

    private function incident(): Henkaten
    {
        $origin = (new Origin())->forceFill(['name' => 'MA ASSY']);
        $line = (new Line())->forceFill([
            'name' => 'MA001',
            'status_machine' => 'stop',
        ]);
        $line->setRelation('origin', $origin);

        $shift = (new Shift())->forceFill(['name' => 'Shift 1']);
        $incident = (new Henkaten())->forceFill([
            'id' => '9ac7fcde-8689-4bcc-9770-4847253355a2',
            'status' => 'stop',
            '4M' => 'machine',
            'category' => 'Productivity issue',
            'abnormality' => 'Sensor *error* & mesin berhenti',
            'date' => Carbon::parse('2026-10-08 08:00:00'),
            'is_done' => '0',
        ]);
        $incident->setRelation('line', $line);
        $incident->setRelation('shift', $shift);
        $incident->setRelation('troubleshoot', null);
        $incident->setRelation('manPeriod', null);

        return $incident;
    }
}
