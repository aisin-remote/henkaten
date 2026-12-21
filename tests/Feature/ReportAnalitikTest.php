<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Employee;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Troubleshoot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportAnalitikTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_menampilkan_pareto_kasus_berulang_dan_waktu_penyelesaian(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, 'DCAA01');
        $masalahSelesai = $this->lapor($line, 'machine', 'Productivity Issue', 'Leak berulang', '2026-10-01 08:00:00');
        $this->lapor($line, 'machine', 'Productivity Issue', 'Leak berulang', '2026-10-02 08:00:00');
        $this->lapor($line, 'man', 'Safety Issue', 'Training operator', '2026-10-03 08:00:00');

        Troubleshoot::create([
            'henkaten_id' => $masalahSelesai->id,
            'troubleshoot' => 'Setel ulang mesin',
            'result_check' => 'ok',
            'inspection_report' => 'no need',
            'before_treatment' => 'ng',
            'after_treatment' => 'ok',
            'created_at' => '2026-10-01 10:00:00',
        ]);
        Approval::create([
            'henkaten_id' => $masalahSelesai->id,
            'status' => 'Leader',
            'ldr' => 'Leader Test',
            'created_at' => '2026-10-01 08:00:00',
            'updated_at' => '2026-10-02 10:00:00',
        ]);

        $user = $this->buatUser($origin);
        $response = $this->actingAs($user)->get(route('dashboard.report', [
            'originId' => $origin->id,
            'month' => '2026-10',
        ]));

        $response
            ->assertOk()
            ->assertSeeText('Analitik Henkaten')
            ->assertSeeText('Pareto 4M')
            ->assertSeeText('Pareto per line')
            ->assertSeeText('Pareto kategori')
            ->assertSeeText('Masalah yang berulang')
            ->assertSeeText('26,0 jam')
            ->assertSeeText('2,0 jam')
            ->assertSeeText('24,0 jam')
            ->assertSeeText('Leak berulang')
            ->assertSee(route('history', ['originId' => $origin->id, 'month' => '2026-10', 'type' => 'machine']));
    }

    public function test_report_tidak_membuka_data_origin_di_luar_hak_user(): void
    {
        $authorizedOrigin = Origin::create(['name' => 'DC']);
        $otherOrigin = Origin::create(['name' => 'MA']);
        $authorizedLine = $this->buatLine($authorizedOrigin, 'DCAA01');
        $otherLine = $this->buatLine($otherOrigin, 'MA001');
        $this->lapor($authorizedLine, 'machine', 'Productivity Issue', 'Kasus DC', '2026-10-01 08:00:00');
        $this->lapor($otherLine, 'machine', 'Productivity Issue', 'Kasus MA rahasia', '2026-10-01 08:00:00');

        $response = $this->actingAs($this->buatUser($authorizedOrigin))
            ->get(route('dashboard.report', ['originId' => $otherOrigin->id, 'month' => '2026-10']));

        $response->assertOk()->assertSeeText('Kasus DC')->assertDontSeeText('Kasus MA rahasia');
    }

    public function test_pareto_menghitung_setiap_kategori_tanpa_menggandakan_total_kejadian(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, 'DCAA01');
        $multiple = $this->lapor($line, 'machine', 'Cost Issue', 'Dua kategori', '2026-11-23 08:00:00');
        $multiple->update(['categories' => ['Cost Issue', 'Quality Issue']]);
        $this->lapor($line, 'man', 'Cost Issue', 'Kategori lama', '2026-11-23 09:00:00');

        $this->actingAs($this->buatUser($origin))->get(route('dashboard.report', [
            'originId' => $origin->id, 'month' => '2026-11',
        ]))->assertOk()->assertViewHas('totalRecords', 2)
            ->assertViewHas('paretoCategories', fn ($rows) => $rows->pluck('total', 'label')->all() === ['Cost Issue' => 2, 'Quality Issue' => 1]);
    }

    public function test_report_links_open_history_for_the_selected_month_and_chart_filter(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, 'DCAA01');
        $other = $this->buatLine($origin, 'DCAA02');
        $first = $this->lapor($line, 'machine', 'Cost Issue', 'Mulai bulan', '2026-11-01 00:00:00');
        $last = $this->lapor($line, 'machine', 'Cost Issue', 'Akhir bulan', '2026-11-30 23:59:59');
        $last->update(['categories' => ['Cost Issue', 'Quality Issue']]);
        $this->lapor($other, 'man', 'Other', 'Cost Issue hanya di deskripsi', '2026-11-04 09:00:00');
        $this->lapor($line, 'machine', 'Cost Issue', 'Sebelum periode', '2026-10-31 23:59:59');
        $this->lapor($line, 'machine', 'Cost Issue', 'Setelah periode', '2026-12-01 00:00:00');

        $period = ['originId' => $origin->id, 'month' => '2026-11'];
        $report = $this->actingAs($this->buatUser($origin))->get(route('dashboard.report', $period))->assertOk();
        foreach ([['type' => 'machine'], ['line' => $line->id], ['category' => 'Cost Issue']] as $filter) {
            $url = route('history', $period + $filter);
            $report->assertSee($url);
            $history = $this->get($url)->assertOk()->assertViewHas('historyMonth', '2026-11')
                ->assertSee('name="month" value="2026-11"', false);
            $this->assertSame(2, $history->viewData('henkatenHistory')->total());
            $this->assertSame([$last->id, $first->id], $history->viewData('henkatenHistory')->pluck('id')->all());
            $this->assertStringContainsString('month=2026-11', $history->viewData('henkatenHistory')->url(2));
        }

        $url = route('history', $period + ['date' => '2026-11-30']);
        $report->assertSee($url);
        $this->get($url)->assertOk()->assertViewHas('henkatenHistory', fn ($rows) => $rows->sole()->id === $last->id);
    }

    public function test_durasi_dipisah_per_tahap_dan_mapping_man_tidak_menggandakan_rata_rata(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01 18:00:00'));
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, 'DCAA01');
        $closed = $this->lapor($line, 'man', 'Other', 'Dua MP diganti', '2026-10-01 08:00:00');
        $pending = $this->lapor($line, 'machine', 'Other', 'Menunggu SPV', '2026-10-01 09:00:00');
        $pending->update(['is_done' => '1']);
        $unhandled = $this->lapor($line, 'material', 'Other', 'Belum ditangani', '2026-10-01 07:00:00');
        foreach ([[$closed, '10:00'], [$closed, '11:00'], [$pending, '13:00']] as [$incident, $time]) {
            Troubleshoot::create([
                'henkaten_id' => $incident->id, 'troubleshoot' => 'Penanganan tercatat',
                'result_check' => 'ok', 'inspection_report' => 'no need',
                'before_treatment' => 'ng', 'after_treatment' => 'ok',
                'created_at' => '2026-10-01 '.$time.':00',
            ]);
        }
        Approval::create(['henkaten_id' => $closed->id, 'status' => 'Leader', 'ldr' => 'Leader', 'updated_at' => '2026-10-01 14:00:00']);
        Approval::create(['henkaten_id' => $pending->id, 'status' => 'Supervisor', 'ldr' => 'Leader', 'updated_at' => '2026-10-01 15:00:00']);
        $otherOrigin = Origin::create(['name' => 'MA']);
        $this->lapor($this->buatLine($otherOrigin, 'MA001'), 'machine', 'Other', 'Origin lain', '2026-10-01 08:00:00');
        $this->lapor($line, 'machine', 'Other', 'Bulan sebelumnya', '2026-09-30 08:00:00');

        $this->actingAs($this->buatUser($origin))->get(route('dashboard.report', [
            'originId' => $origin->id, 'month' => '2026-10',
        ]))->assertOk()->assertSeeText('Rata-rata hingga penanganan')
            ->assertSeeText('Rata-rata tunggu approval')->assertSeeText('masih menunggu')
            ->assertDontSeeText('Origin lain')->assertDontSeeText('Bulan sebelumnya')
            ->assertViewHas('totalRecords', 3)
            ->assertViewHas('resolvedRecords', fn ($rows) => $rows->count() === 1)
            ->assertViewHas('reportDurations', function ($result) use ($pending, $unhandled) {
                return $result['averages'] === [
                    'handling' => ['hours' => 3.0, 'count' => 2],
                    'approval' => ['hours' => 4.0, 'count' => 1],
                    'resolution' => ['hours' => 6.0, 'count' => 1],
                ] && $result['records'][$pending->id]['approval'] === 5 * 3600
                    && $result['records'][$pending->id]['approval_pending'] === true
                    && $result['records'][$unhandled->id]['handling'] === null;
            });
    }

    public function test_report_kosong_tetap_menampilkan_durasi_tanpa_angka_rekaan(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $this->actingAs($this->buatUser($origin))->get(route('dashboard.report', [
            'originId' => $origin->id, 'month' => '2026-10',
        ]))->assertOk()->assertSeeText('Belum ada data laporan pada periode ini.')
            ->assertViewHas('reportDurations', fn ($result) => collect($result['averages'])
                ->every(fn ($average) => $average === ['hours' => null, 'count' => 0]));
    }

    public function test_export_mencakup_hari_terakhir_dan_mengikuti_status_report(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, 'DCAA01');
        $first = $this->lapor($line, 'machine', 'Other', 'Belum ditangani', '2026-12-31 00:00:00');
        $waitingLeader = $this->lapor($line, 'machine', 'Other', 'Menunggu LDR', '2026-12-31 09:00:00');
        $waitingSupervisor = $this->lapor($line, 'machine', 'Other', 'Menunggu SPV', '2026-12-31 14:25:00');
        $waitingManager = $this->lapor($line, 'machine', 'Other', 'Menunggu MGR', '2026-12-31 16:00:00');
        $completed = $this->lapor($line, 'machine', 'Other', 'Selesai oleh LDR', '2026-12-31 23:59:59');
        $this->lapor($line, 'machine', 'Other', 'Di luar tanggal awal', '2026-12-30 23:59:59');
        $this->lapor($line, 'machine', 'Other', 'Di luar tanggal akhir', '2027-01-01 00:00:00');
        $otherLine = $this->buatLine(Origin::create(['name' => 'MA']), 'MA001');
        $this->lapor($otherLine, 'machine', 'Other', 'Origin lain', '2026-12-31 09:00:00');

        foreach ([$waitingLeader, $waitingSupervisor, $waitingManager, $completed] as $incident) {
            Troubleshoot::create([
                'henkaten_id' => $incident->id, 'troubleshoot' => 'Penanganan tercatat',
                'result_check' => 'ok', 'inspection_report' => 'no need',
                'before_treatment' => 'ng', 'after_treatment' => 'ok',
            ]);
        }
        foreach ([
            [$waitingSupervisor, 'Supervisor', 'Leader', null],
            [$waitingManager, 'Manager', 'Leader', 'Supervisor'],
            [$completed, 'Leader', 'Leader', null],
        ] as [$incident, $status, $ldr, $spv]) {
            Approval::create(['henkaten_id' => $incident->id, 'status' => $status, 'ldr' => $ldr, 'spv' => $spv]);
        }

        $this->actingAs($this->buatUser($origin))->get(route('dashboard.report', [
            'originId' => $origin->id, 'month' => '2026-12',
        ]))->assertOk()->assertSeeText('Menunggu approval')->assertSeeText('Menunggu troubleshoot');

        $response = $this->get(route('henkaten.export', [
            'origin_id' => $origin->id, 'start_date' => '2026-12-31', 'end_date' => '2026-12-31',
        ]))->assertOk()->assertDownload('henkaten.xlsx');
        $workbook = IOFactory::load($response->baseResponse->getFile()->getPathname());
        try {
            $sheet = $workbook->getActiveSheet();
            $this->assertSame('Status', $sheet->getCell('I1')->getValue());
            $this->assertSame(6, $sheet->getHighestDataRow());
            $statuses = array_column($sheet->rangeToArray('D2:I6'), 5, 0);
            $this->assertEquals([
                $first->abnormality => 'Menunggu troubleshoot',
                $waitingLeader->abnormality => 'Menunggu approval',
                $waitingSupervisor->abnormality => 'Menunggu approval',
                $waitingManager->abnormality => 'Menunggu approval',
                $completed->abnormality => 'Selesai',
            ], $statuses);
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    public function test_export_menolak_rentang_terbalik_atau_tidak_lengkap(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $this->actingAs($this->buatUser($origin));
        $url = route('henkaten.export', ['origin_id' => $origin->id, 'start_date' => '2026-12-31']);
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->getJson($url.'&end_date=2026-12-30')->assertUnprocessable()->assertJsonValidationErrors('end_date');
    }

    public function test_manpower_report_counts_actual_monthly_person_time_and_ignores_linked_duplicates(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:30:00'));
        $origin = Origin::create(['name' => 'MA']);
        $target = $this->buatLine($origin, 'MA001');
        $source = $this->buatLine($origin, 'MA004');
        $people = collect(['Nadia', 'Joko', 'Raka'])->map(fn ($name, $index) => Employee::create([
            'name' => $name, 'npk' => '00111'.$index, 'role' => 'Operator', 'status' => 'active',
            'origin_id' => $origin->id, 'photo' => '',
        ]));
        $first = $this->lapor($target, 'man', 'Other', 'Backup lintas bulan', '2026-11-30 23:00:00');
        $period = ['starts_at' => '2026-11-30 23:00:00', 'expected_end_at' => '2026-12-01 02:00:00', 'ended_at' => '2026-12-01 01:00:00'];
        $first->manPeriod()->create($period);
        $linked = $this->lapor($source, 'man', 'Other', 'Line asal', '2026-11-30 23:00:00');
        $linked->manPeriod()->create($period + ['parent_id' => $first->id]);
        $second = $this->lapor($target, 'man', 'Other', 'Backup berjalan', '2026-12-01 08:00:00');
        $second->manPeriod()->create(['starts_at' => '2026-12-01 08:00:00', 'expected_end_at' => '2026-12-01 10:00:00']);
        $future = $this->lapor($target, 'man', 'Other', 'Backup terjadwal', '2026-12-01 08:00:00');
        $future->manPeriod()->create(['starts_at' => '2026-12-01 09:00:00', 'expected_end_at' => '2026-12-01 10:00:00']);
        foreach ([[$first, 0, 1], [$first, 2, 1], [$linked, 0, null], [$second, 0, null], [$future, 2, null]] as [$case, $operator, $pic]) {
            Troubleshoot::create([
                'henkaten_id' => $case->id, 'troubleshoot' => 'Backup', 'employee_after_id' => $people[$operator]->id,
                'pic_after_id' => $pic === null ? null : $people[$pic]->id,
                'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok',
            ]);
        }
        $response = $this->actingAs($this->buatUser($origin))->get(route('dashboard.report', ['originId' => $origin->id, 'month' => '2026-12']))
            ->assertOk()->assertSeeText('Manpower Analytics')->assertSeeText('3 jam 30 menit');
        $report = $response->viewData('manpowerReport');
        $this->assertSame(2, $report['cases']);
        $this->assertSame(3, $report['people']);
        $this->assertSame(12600, $report['seconds']);
        $this->assertSame([['name' => 'MA001', 'count' => 2, 'seconds' => 12600]], $report['lines']->all());
        $this->assertSame(['Nadia', 'Joko', 'Raka'], $report['employees']->pluck('name')->all());
        $this->assertSame([2, 1, 1], $report['employees']->pluck('count')->all());
    }

    private function buatLine(Origin $origin, string $name): Line
    {
        return Line::create([
            'name' => $name,
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);
    }

    private function lapor(Line $line, string $type, string $category, string $abnormality, string $date): Henkaten
    {
        return Henkaten::create([
            'line_id' => $line->id,
            '4M' => $type,
            'status' => 'henkaten',
            'category' => $category,
            'abnormality' => $abnormality,
            'date' => Carbon::parse($date),
            'is_done' => '0',
        ]);
    }

    private function buatUser(Origin $origin): User
    {
        return User::create([
            'name' => 'Manager',
            'npk' => substr(uniqid(), -6),
            'role' => 'MGR',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);
    }
}
