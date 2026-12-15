<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Employee;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Troubleshoot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Before/After Treatment dan Result Check: segmented OK/NG, bukan select.
 *
 * Perubahan tampilan ini menyentuh sisi server juga. Select-nya dulu punya
 * <option value="0"> sebagai "belum dipilih", jadi kolom yang tidak diisi tetap
 * TERKIRIM berisi "0" dan tertangkap aturan in:ok,ng. Radio yang tidak dipilih
 * tidak terkirim sama sekali — yang menangkap jadi required, dan pesannya ikut
 * berbeda.
 */
class TroubleshootOkNgTest extends TestCase
{
    use RefreshDatabase;

    private Henkaten $henkaten;

    private User $user;

    private Employee $petugas;

    protected function setUp(): void
    {
        parent::setUp();

        $origin = Origin::create(['name' => 'DC']);
        $line = Line::create([
            'name' => 'DCAA01',
            'origin_id' => $origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);
        $this->henkaten = Henkaten::create([
            'line_id' => $line->id,
            '4M' => 'machine',
            'status' => 'henkaten',
            'date' => now(),
            'is_done' => '0',
            'abnormality' => 'Die flashing',
        ]);
        Approval::create(['henkaten_id' => $this->henkaten->id, 'status' => 'Leader']);

        // done_by itu FK ke employees.id, jadi harus id — bukan nama
        $this->petugas = Employee::create([
            'name' => 'Saiful',
            'npk' => substr(uniqid(), -6),
            'role' => 'JP',
            'status' => 'active',
            'photo' => 'x.png',
            'origin_id' => $origin->id,
        ]);

        $this->user = User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'JP',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);
    }

    private function kirim(array $ubah = [])
    {
        return $this->actingAs($this->user)->post('/dashboard/troubleshootHenkaten', array_merge([
            'henkaten_id' => $this->henkaten->id,
            'line' => $this->henkaten->line_id,
            '4M' => 'machine',
            'status' => 'henkaten',
            'troubleshoot' => 'Poles dies, cek dimensi',
            'part' => 'Dies A',
            'inspection' => 'need',
            'beforeTreatment' => 'ng',
            'afterTreatment' => 'ok',
            'resultCheck' => 'ok',
            'picQuality' => 'saiful',
            'picSafety' => 'budi',
            'doneBy' => $this->petugas->id,
        ], $ubah));
    }

    public function test_nilai_ok_dan_ng_tersimpan(): void
    {
        $this->kirim(['_draft_key' => 'hk-draft:test:handling'])->assertRedirect()->assertSessionMissing('error')
            ->assertSessionHas('draft_cleared', 'hk-draft:test:handling');

        $t = Troubleshoot::where('henkaten_id', $this->henkaten->id)->sole();
        $this->assertSame('ng', $t->before_treatment);
        $this->assertSame('ok', $t->after_treatment);
        $this->assertSame('ok', $t->result_check);
        $this->assertSame('need', $t->inspection_report);
    }

    public function test_problem_lama_bisa_ditangani_dari_history(): void
    {
        $this->henkaten->update(['date' => now()->subYear()]);
        $this->henkaten->approval()->delete();
        $historyUrl = route('history', ['originId' => $this->user->origin_id, 'status' => 'belum']);

        $html = $this->actingAs($this->user)->get($historyUrl)->assertOk()->getContent();

        $this->assertStringContainsString('/js/henkaten-photo-upload.js?', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="history-photo-'.preg_quote($this->henkaten->id, '/').'"[^>]*name="photo"[^>]*data-henkaten-photo/', $html);
        $this->assertStringContainsString('data-bs-target="#historyTroubleshoot-' . $this->henkaten->id . '"', $html);
        $this->assertStringContainsString('name="history_henkaten_id" value="' . $this->henkaten->id . '"', $html);
        $this->assertStringNotContainsString('>Menunggu Troubleshoot</span>', $html);

        $this->from($historyUrl);
        $this->kirim()->assertRedirect($historyUrl)->assertSessionMissing('error');
        $this->assertDatabaseHas('troubleshoots', [
            'henkaten_id' => $this->henkaten->id,
            'troubleshoot' => 'Poles dies, cek dimensi',
        ]);
        $this->assertDatabaseHas('approvals', [
            'henkaten_id' => $this->henkaten->id,
            'status' => 'Leader',
        ]);
    }

    public function test_problem_yang_sudah_ditangani_tidak_menampilkan_aksi_tangani(): void
    {
        Troubleshoot::create([
            'henkaten_id' => $this->henkaten->id,
            'troubleshoot' => 'Sudah diperbaiki',
            'part' => 'Dies A',
            'pic_quality' => 'Saiful',
            'pic_safety' => 'Budi',
            'done_by' => $this->petugas->id,
            'result_check' => 'ok',
            'inspection_report' => 'no need',
            'before_treatment' => 'ng',
            'after_treatment' => 'ok',
        ]);

        $html = $this->actingAs($this->user)
            ->get(route('history', ['originId' => $this->user->origin_id]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('historyTroubleshoot-' . $this->henkaten->id, $html);
    }

    /**
     * @dataProvider kolomWajib
     */
    public function test_kolom_tidak_dipilih_ditolak_dengan_pesan_indonesia(string $kolom, string $pesan): void
    {
        // radio yang tidak dipilih tidak terkirim sama sekali, bukan terkirim "0"
        $this->kirim([$kolom => null])->assertSessionHasErrors([$kolom => $pesan]);
    }

    public static function kolomWajib(): array
    {
        return [
            ['beforeTreatment', 'Belum memilih status Before Treatment!'],
            ['afterTreatment', 'Belum memilih status After Treatment!'],
            ['resultCheck', 'Belum memilih status Result Check!'],
            ['inspection', 'Belum memilih Inspection Report!'],
        ];
    }

    public function test_nilai_selain_ok_ng_tetap_ditolak(): void
    {
        // value radio datang dari halaman, tapi POST bisa dikarang siapa saja
        $this->kirim(['resultCheck' => '0', '_draft_key' => 'hk-draft:test:handling'])
            ->assertSessionHasErrors(['resultCheck' => 'Belum memilih status Result Check!'])
            ->assertSessionMissing('draft_cleared');
    }

    public function test_part_dan_pic_memakai_datalist_dari_riwayat_line_ini(): void
    {
        /*
         * Part diketik bebas: di produksi jadi 495 nilai unik dengan ejaan
         * berbeda untuk barang yang sama. Datalist-nya diisi dari apa yang
         * sudah pernah dipakai di line ini, bukan daftar palsu berisi satu nama.
         */
        Troubleshoot::create([
            'henkaten_id' => $this->henkaten->id,
            'troubleshoot' => 'lama',
            'part' => 'OPN D72F',
            'pic_quality' => 'Rudi',
            'pic_safety' => 'Agus',
            'result_check' => 'ok',
            'inspection_report' => 'no need',
            'before_treatment' => 'ng',
            'after_treatment' => 'ok',
        ]);

        $html = $this->actingAs($this->user)
            ->get('/line/' . $this->henkaten->line_id . '/' . $this->user->origin_id)
            ->assertOk()->getContent();

        $this->assertStringContainsString('<input type="text" class="form-control" list="part_list"', $html);
        $this->assertStringContainsString('<option value="OPN D72F">', $html);
        $this->assertStringContainsString('<option value="Rudi">', $html);
        $this->assertStringContainsString('<option value="Agus">', $html);

        // daftar palsu lama sudah tidak ada
        $this->assertStringNotContainsString('<option value="saiful">', $html);

        // satu set datalist untuk seluruh halaman, bukan satu per modal:
        // id yang sama muncul dua kali itu HTML tidak sah
        $this->assertSame(1, substr_count($html, 'id="part_list"'));
        $this->assertSame(1, substr_count($html, 'id="pic_quality_list"'));
    }

    public function test_foto_baru_dan_troubleshoot_di_line_memakai_kompresi(): void
    {
        $html = $this->actingAs($this->user)
            ->get(route('dashboard.line', ['lineId' => $this->henkaten->line_id, 'originId' => $this->user->origin_id]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('/js/henkaten-photo-upload.js?', $html);
        foreach (['storeHenkaten', 'troubleshootHenkaten'] as $action) {
            $url = preg_quote(route('dashboard.'.$action), '~');
            $this->assertMatchesRegularExpression('~<form[^>]*action="'.$url.'"[^>]*>(?:(?!</form>).)*name="photo" data-henkaten-photo~s', $html);
        }
    }

    public function test_halaman_line_tidak_lagi_memakai_select_untuk_ok_ng(): void
    {
        $html = $this->actingAs($this->user)
            ->get('/line/' . $this->henkaten->line_id . '/' . $this->user->origin_id)
            ->assertOk()->getContent();

        foreach (['beforeTreatment', 'afterTreatment', 'resultCheck'] as $nama) {
            $this->assertMatchesRegularExpression(
                '/<input type="radio" name="' . $nama . '" value="ok"/',
                $html,
                $nama
            );
            $this->assertDoesNotMatchRegularExpression(
                '/<select[^>]*name="' . $nama . '"/',
                $html,
                $nama
            );
        }

        // select2 untuk select yang sudah tidak ada ikut dibuang
        $this->assertStringNotContainsString('BeforeTreatment`', $html);
    }
}
