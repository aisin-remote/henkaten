<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Troubleshoot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Modal per-baris abnormality ditunda sampai diklik.
 *
 * Tiap baris membawa tiga modal (Troubleshoot, Approve, Detail). Di line
 * tersibuk produksi — ASIP02 dengan 11 abnormality terbuka — itu 40 modal dan
 * 3.748 elemen DOM, padahal hampir semuanya tidak pernah dibuka.
 *
 * Yang ditunda BUKAN pengirimannya: isi <template> tetap ikut di HTML, dan
 * memang tidak perlu dihemat — setelah gzip halaman itu cuma 47 KB. Yang
 * dihemat pembangunan DOM-nya: 3.748 -> 1.381 elemen (-63%), terukur di
 * browser. Itu bagian yang terasa di tablet lantai produksi.
 */
class ModalDitundaTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;

    private Line $line;

    protected function setUp(): void
    {
        parent::setUp();

        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = Line::create([
            'name' => 'DCAA01',
            'origin_id' => $this->origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 6,
        ]);
    }

    /** @return array<int, string> id henkaten yang dibuat */
    private function buatAbnormality(int $jumlah): array
    {
        $id = [];

        foreach (range(1, $jumlah) as $i) {
            $henkaten = Henkaten::create([
                'line_id' => $this->line->id,
                '4M' => 'machine',
                'status' => 'henkaten',
                'abnormality' => 'Abnormality ' . $i,
                'date' => now()->subMinutes($i),
                'is_done' => '0',
            ]);
            Approval::create(['henkaten_id' => $henkaten->id, 'status' => 'Leader']);
            $id[] = $henkaten->id;
        }

        return $id;
    }

    private function halaman(): string
    {
        $user = User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'JP',
            'password' => bcrypt('rahasia'),
            'origin_id' => $this->origin->id,
        ]);

        return $this->actingAs($user)
            ->get('/line/' . $this->line->id . '/' . $this->origin->id)
            ->assertOk()
            ->getContent();
    }

    public function test_tiap_abnormality_membawa_tiga_modal_yang_ditunda(): void
    {
        $this->buatAbnormality(3);

        $html = $this->halaman();

        $this->assertSame(9, substr_count($html, 'class="modal-tunda"'), '3 baris x 3 modal');
    }

    public function test_modal_per_baris_berada_di_dalam_template_bukan_di_dokumen(): void
    {
        [$hid] = $this->buatAbnormality(1);

        $html = $this->halaman();

        foreach (['Troubleshoot', 'Approve', 'Detail'] as $jenis) {
            $modal = 'id="' . $hid . $jenis . '"';
            $this->assertStringContainsString($modal, $html, $jenis . ' tetap ada di halaman');

            $pembuka = '<template class="modal-tunda" data-modal-id="' . $hid . $jenis . '">';
            $this->assertStringContainsString($pembuka, $html, $jenis . ' harus dibungkus template');

            // modal harus muncul SESUDAH pembuka template-nya, bukan di luar
            $this->assertGreaterThan(
                strpos($html, $pembuka),
                strpos($html, $modal),
                $jenis . ' bocor keluar dari template'
            );
        }
    }

    public function test_modal_henkaten_per_4m_tidak_ikut_ditunda(): void
    {
        // keempat modal ini dibuka dari kartu status, bukan dari baris riwayat,
        // dan jumlahnya tetap empat berapa pun abnormality-nya
        $this->buatAbnormality(2);

        $html = $this->halaman();

        foreach (['manModal', 'methodModal', 'materialModal', 'machineModal'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $html);
            $this->assertStringNotContainsString('data-modal-id="' . $id . '"', $html);
        }
    }

    public function test_modal_detail_line_memiliki_timeline_status_abnormality(): void
    {
        [$henkatenId] = $this->buatAbnormality(1);

        $html = $this->halaman();

        $this->assertStringContainsString('data-bs-target="#' . $henkatenId . 'Timeline"', $html);
        $this->assertStringContainsString('Abnormality dicatat', $html);
        $this->assertStringContainsString('Menunggu troubleshoot', $html);
    }

    public function test_timeline_menampilkan_waktu_saat_approval_sudah_lengkap(): void
    {
        [$henkatenId] = $this->buatAbnormality(1);
        Approval::where('henkaten_id', $henkatenId)->update(['ldr' => 'Leader Timeline']);
        Troubleshoot::create([
            'henkaten_id' => $henkatenId,
            'troubleshoot' => 'Setel ulang mesin',
            'result_check' => 'ok',
            'inspection_report' => 'no need',
            'before_treatment' => 'ng',
            'after_treatment' => 'ok',
        ]);

        $html = $this->halaman();

        $this->assertStringContainsString('Penanganan dilakukan', $html);
        $this->assertStringContainsString('Approval selesai', $html);
        $this->assertStringContainsString('Disetujui oleh Leader Timeline.', $html);
    }

    public function test_handler_form_memakai_delegasi(): void
    {
        /*
         * Form troubleshoot & approval baru ada setelah modalnya dipasang dari
         * template, jadi binding langsung $('.henkatenTroubleshoot').on(...)
         * tidak akan pernah terpasang.
         */
        $this->buatAbnormality(1);

        $html = $this->halaman();

        foreach (['henkatenTroubleshoot', 'henkatenApproval'] as $kelas) {
            $this->assertStringContainsString("\$(document).on('submit', '." . $kelas . "'", $html, $kelas);
            $this->assertStringNotContainsString("\$('." . $kelas . "').on('submit'", $html, $kelas);
        }
    }
}
