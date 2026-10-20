<?php

namespace Tests\Unit;

use App\Models\Henkaten;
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
        ]));

        $message = WhatsAppMessage::progress($incident, 'Leader A');

        $this->assertStringContainsString('LINE STATUS   : henkaten', $message);
        $this->assertStringContainsString('TROUBLESHOOT       : Reset sensor & cek kabel', $message);
        $this->assertStringContainsString('RESULT CHECK       : ok', $message);
        $this->assertStringContainsString('DONE BY            : Teknisi A', $message);
        $this->assertSame(4, substr_count($message, '```'));
        $this->assertStringContainsString('------ BY AISIN BISA ------', $message);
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
            "```\nLINE GROUP     : MA ASSY\nDATE           : 07-10-2026\nTOTAL HENKATEN : 3\nSOLVED         : 2\nUNSOLVED       : 1\n```",
            $message
        );
        $this->assertStringContainsString(
            "```\n- Line       : MA001\n  Description: Sensor error & mesin berhenti\n  Status     : Waiting Troubleshoot\n  Date       : 2026-10-08\n  Since      : 08-10-2026 08:00 WIB\n  Waiting    : 1 hari 23 jam 30 menit\n\n```",
            $message
        );
        $this->assertStringContainsString('MENUNGGU TROUBLESHOOT : 1', $message);
        $this->assertStringContainsString('Per 10-10-2026 07:30 WIB', $message);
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

        return $incident;
    }
}
