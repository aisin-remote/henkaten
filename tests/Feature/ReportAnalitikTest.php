<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Troubleshoot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee(route('history', ['originId' => $origin->id, 'type' => 'machine']));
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
