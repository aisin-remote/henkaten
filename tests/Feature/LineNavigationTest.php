<?php

namespace Tests\Feature;

use App\Models\Line;
use App\Models\Approval;
use App\Models\Henkaten;
use App\Models\Origin;
use App\Models\Troubleshoot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Tombol pindah ke line tetangga di halaman detail.
 *
 * Urutan dan perilaku ujungnya diuji tanpa database di LineTetanggaTest; yang
 * diuji di sini justru sambungannya — apakah hasil hitungan itu benar-benar
 * sampai ke halamannya, dan apakah halaman detail line masih terbuka sama
 * sekali dengan data seadanya.
 */
class LineNavigationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, Line> */
    private function buatLine(Origin $origin, array $nama): array
    {
        $hasil = [];
        foreach ($nama as $n) {
            $hasil[$n] = Line::create([
                'name' => $n,
                'origin_id' => $origin->id,
                'status_man' => 'running',
                'status_method' => 'running',
                'status_machine' => 'running',
                'status_material' => 'running',
                'photo' => 'AS1.png',
                'total_emp' => 6,
            ]);
        }

        return $hasil;
    }

    private function buatUser(Origin $origin): User
    {
        return User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => $origin->id,
        ]);
    }

    public function test_line_tengah_punya_tombol_ke_dua_arah(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, ['DCAA01', 'DCAA02', 'DCAA10']);

        $r = $this->actingAs($this->buatUser($origin))
            ->get('/line/' . $line['DCAA02']->id . '/' . $origin->id);

        $r->assertOk();
        // DCAA10 sesudah DCAA02, bukan sebelumnya: urutannya natural
        $r->assertSee('Line sebelumnya: DCAA01', false);
        $r->assertSee('Line berikutnya: DCAA10', false);
    }

    public function test_line_pertama_tidak_punya_tombol_mundur(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, ['DCAA01', 'DCAA02']);

        $r = $this->actingAs($this->buatUser($origin))
            ->get('/line/' . $line['DCAA01']->id . '/' . $origin->id);

        $r->assertOk();
        $r->assertDontSee('Line sebelumnya', false);
        $r->assertSee('Line berikutnya: DCAA02', false);
    }

    public function test_sidebar_memuat_daftar_line_origin_ini(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $tetangga = Origin::create(['name' => 'MA']);
        $line = $this->buatLine($origin, ['DCAA01', 'DCAA02']);
        $this->buatLine($tetangga, ['MA001']);

        $r = $this->actingAs($this->buatUser($origin))
            ->get('/line/' . $line['DCAA01']->id . '/' . $origin->id);

        $r->assertOk();
        $r->assertSee('app-nav-anak', false);
        foreach ($line as $satu) {
            $r->assertSee('/line/' . $satu->id . '/' . $origin->id, false);
        }
        $r->assertDontSee('MA001', false);

        // submenu terbuka sendiri karena halaman yang dibuka salah satu line-nya;
        // dicocokkan dengan regex, bukan teks persis, supaya spasi dari Blade
        // tidak bikin tes ini rapuh
        $this->assertMatchesRegularExpression(
            '/<details class="app-nav-nest"\s+open\s*>/',
            $r->getContent()
        );
    }

    public function test_kotak_lompat_memuat_semua_line_dan_menandai_yang_sekarang(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, ['DCAA01', 'DCAA02', 'DCAA03']);

        $r = $this->actingAs($this->buatUser($origin))
            ->get('/line/' . $line['DCAA02']->id . '/' . $origin->id);

        $r->assertOk();
        $r->assertSee('id="lompatLine"', false);
        foreach ($line as $satu) {
            $r->assertSee('/line/' . $satu->id . '/' . $origin->id, false);
        }

        // yang sedang dibuka harus jadi isi kotaknya, bukan line pertama
        $this->assertMatchesRegularExpression(
            '/<option value="[^"]*' . preg_quote($line['DCAA02']->id, '/') . '[^"]*"[^>]*selected/',
            $r->getContent()
        );
    }

    public function test_line_dari_origin_lain_tidak_ikut_jadi_tetangga(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $tetangga = Origin::create(['name' => 'MA']);
        $line = $this->buatLine($origin, ['DCAA01']);
        $this->buatLine($tetangga, ['MA001']);

        $r = $this->actingAs($this->buatUser($origin))
            ->get('/line/' . $line['DCAA01']->id . '/' . $origin->id);

        $r->assertOk();
        $r->assertDontSee('Line berikutnya', false);
        $r->assertDontSee('MA001', false);
        // origin ini cuma punya satu line, jadi kotak lompat tidak ada gunanya
        $r->assertDontSee('id="lompatLine"', false);
    }

    public function test_tautan_semua_abnormality_membuka_history_line_tanpa_batas_tanggal_atau_status(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $lines = $this->buatLine($origin, ['DCAA01', 'DCAA02']);
        $line = $lines['DCAA01'];
        $this->actingAs($this->buatUser($origin));
        $url = route('history', ['originId' => $origin->id, 'line' => $line->id]);

        // Tautan tetap tersedia meskipun tabel hari ini kosong.
        $this->get('/line/' . $line->id . '/' . $origin->id)
            ->assertOk()
            ->assertSee('Lihat semua abnormality')
            ->assertSee('href="' . $url . '#history-list"', false);

        $old = $this->buatProblemMenu($line, false, null);
        $today = $this->buatProblemMenu($line, false, null);
        $today->update(['date' => now()]);
        $solved = $this->buatProblemMenu($line, true, ['ldr' => 'Leader', 'spv' => 'Supervisor', 'mgr' => 'Manager']);
        $this->buatProblemMenu($lines['DCAA02'], false, null);

        $history = $this->get($url)->assertOk()->viewData('henkatenHistory');
        $this->assertSame(3, $history->total());
        $this->assertEqualsCanonicalizing(
            [$old->id, $today->id, $solved->id],
            $history->pluck('id')->all()
        );
    }

    public function test_halaman_line_tidak_memanggil_pustaka_yang_tidak_dimuat(): void
    {
        /*
         * Layout memuat iziToast, bukan toastr. Selama halaman ini masih
         * memanggil toastr, tiap flash session melempar ReferenceError di baris
         * pertama $(document).ready dan mematikan seluruh sisa blok itu —
         * tombol Troubleshoot ikut mati sampai halaman di-refresh.
         */
        $origin = Origin::create(['name' => 'DC']);
        $line = $this->buatLine($origin, ['DCAA01'])['DCAA01'];

        $html = $this->actingAs($this->buatUser($origin))
            ->get('/line/' . $line->id . '/' . $origin->id)
            ->assertOk()
            ->getContent();

        // 'toastr.' yang dicari, bukan kata 'toastr': komentar yang menjelaskan
        // kenapa pustaka itu ditinggalkan justru berguna untuk tetap ada
        $this->assertStringNotContainsString('toastr.', $html);
        $this->assertStringContainsString('iziToast', $html);
    }

    public function test_induk_menu_line_menandai_kalau_ada_yang_terbuka(): void
    {
        /*
         * Saat submenu tertutup, isinya tidak kelihatan sama sekali. Tanpa
         * penanda di induknya, orang harus membuka dulu untuk tahu ada line
         * yang perlu ditangani.
         */
        $origin = Origin::create(['name' => 'DC']);
        $lines = $this->buatLine($origin, ['DCAA01', 'DCAA02', 'DCAA03']);
        $this->buatProblemMenu($lines['DCAA01'], false, null);
        $this->buatProblemMenu($lines['DCAA02'], false, null);
        $this->actingAs($this->buatUser($origin));

        $html = view('layouts.partials.nav')->render();

        // kelasnya sama persis dengan badge angka di anaknya — itu yang
        // menjamin warnanya tidak bisa menyimpang
        $this->assertStringContainsString(
            'class="badge bg-light-warning line-problem-count nav-nest-seru"',
            $html
        );
        // dua line bermasalah dari tiga, bukan jumlah problem-nya
        $this->assertStringContainsString('title="2 line punya problem terbuka bulan ini"', $html);
    }

    public function test_induk_menu_line_bersih_kalau_tidak_ada_yang_terbuka(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $lines = $this->buatLine($origin, ['DCAA01', 'DCAA02']);
        // sudah ditangani DAN approval lengkap untuk levelnya
        $this->buatProblemMenu($lines['DCAA01'], true, ['status' => 'Leader', 'ldr' => 'A']);
        $this->actingAs($this->buatUser($origin));

        $html = view('layouts.partials.nav')->render();

        $this->assertStringNotContainsString('nav-nest-seru', $html);
    }

    public function test_badge_sidebar_menghitung_problem_sampai_semua_approval_lengkap(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        /*
         * Approval bertingkat: kolom status menentukan sampai level mana tanda
         * tangan diperlukan. Menuntut ketiganya pada semua baris membuat hampir
         * seluruh riwayat terhitung sebagai belum selesai.
         */
        $cases = [
            'DCAA01' => [false, null, 1],                                                           // belum ditangani
            'DCAA02' => [true, null, 1],                                                            // ditangani, approval belum ada
            /*
             * Kasus "status kosong" (54 baris di produksi, termasuk yang dibuat
             * hari ini) tidak bisa dibuat di sini: MySQL menyimpan '' diam-diam
             * untuk nilai enum yang tidak sah, sqlite menolaknya lewat CHECK.
             * Perilakunya tetap terjaga oleh struktur scope-nya — hanya tiga
             * level yang disebut eksplisit yang dianggap lengkap.
             */
            'DCAA04' => [true, ['status' => 'Leader'], 1],                                          // level Leader, ldr kosong
            'DCAA05' => [true, ['status' => 'Leader', 'ldr' => 'A'], 0],                            // level Leader, cukup ldr
            'DCAA06' => [true, ['status' => 'Supervisor', 'ldr' => 'A'], 1],                        // masih kurang spv
            'DCAA07' => [true, ['status' => 'Supervisor', 'ldr' => 'A', 'spv' => 'B'], 0],
            'DCAA08' => [true, ['status' => 'Manager', 'ldr' => 'A', 'spv' => 'B'], 1],             // masih kurang mgr
            'DCAA09' => [true, ['status' => 'Manager', 'ldr' => 'A', 'spv' => 'B', 'mgr' => 'C'], 0],
            'DCAA10' => [true, ['status' => 'Manager', 'ldr' => 'A', 'spv' => 'B', 'mgr' => ''], 1], // kosong bukan terisi
            'DCAA11' => [false, ['status' => 'Leader', 'ldr' => 'A'], 1],                           // approval beres tapi belum ditangani
        ];
        $lines = $this->buatLine($origin, array_keys($cases));
        foreach ($cases as $name => [$troubleshoot, $approval]) {
            $this->buatProblemMenu($lines[$name], $troubleshoot, $approval);
        }
        $this->actingAs($this->buatUser($origin));

        $html = view('layouts.partials.nav')->render();

        foreach ($cases as $name => [, , $expected]) {
            $this->assertBadgeMenu($html, $lines[$name], $expected);
        }
    }

    public function test_badge_sidebar_menghitung_per_kejadian_dalam_satu_query_dan_hilang_setelah_approval(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $lines = $this->buatLine($origin, ['DCAA01', 'DCAA02']);
        $first = $this->buatProblemMenu($lines['DCAA01'], false, null);
        // level Supervisor tapi baru ldr yang mengisi -> masih terhitung
        $second = $this->buatProblemMenu($lines['DCAA01'], true, ['status' => 'Supervisor', 'ldr' => 'Leader']);
        $this->buatProblemMenu($lines['DCAA01'], true, ['status' => 'Manager', 'ldr' => 'Leader', 'spv' => 'Supervisor', 'mgr' => 'Manager']);
        $this->actingAs($this->buatUser($origin));
        // Operational requests load origin availability before the sidebar is rendered.
        Origin::inactiveIds();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $html = view('layouts.partials.nav')->render();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
        $this->assertBadgeMenu($html, $lines['DCAA01'], 2);
        $this->assertBadgeMenu($html, $lines['DCAA02'], 0);

        Troubleshoot::create(['henkaten_id' => $first->id, 'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        foreach ([$first, $second] as $problem) {
            Approval::updateOrCreate(['henkaten_id' => $problem->id], ['ldr' => 'Leader', 'spv' => 'Supervisor', 'mgr' => 'Manager', 'status' => 'Manager']);
        }
        $this->assertBadgeMenu(view('layouts.partials.nav')->render(), $lines['DCAA01'], 0);
    }

    public function test_badge_sidebar_hanya_menghitung_bulan_berjalan(): void
    {
        $origin = Origin::create(['name' => 'DC']);
        $lines = $this->buatLine($origin, ['DCAA01', 'DCAA02']);
        // sama-sama belum ditangani; yang membedakan hanya tanggalnya
        $this->buatProblemMenu($lines['DCAA01'], false, null, now()->startOfMonth());
        $this->buatProblemMenu($lines['DCAA02'], false, null, now()->startOfMonth()->subSecond());
        $this->actingAs($this->buatUser($origin));

        $html = view('layouts.partials.nav')->render();

        $this->assertBadgeMenu($html, $lines['DCAA01'], 1);
        $this->assertBadgeMenu($html, $lines['DCAA02'], 0);
    }

    public function test_badge_sidebar_mengikuti_plant_terpilih_untuk_user_multi_origin(): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $ma = Origin::create(['name' => 'MA']);
        $dcLine = $this->buatLine($dc, ['DCAA01'])['DCAA01'];
        $maLine = $this->buatLine($ma, ['MA001'])['MA001'];
        $this->buatProblemMenu($dcLine, false, null);
        $this->buatProblemMenu($maLine, false, null);
        $user = $this->buatUser($dc);
        $user->update(['origin_id' => json_encode([$dc->id, $ma->id])]);
        Route::get('/_test-sidebar/{originId?}', fn () => view('layouts.partials.nav'))->middleware('web');

        $response = $this->actingAs($user)->get('/_test-sidebar/' . $ma->id)->assertOk();
        $this->assertBadgeMenu($response->getContent(), $maLine, 1);
        $response->assertDontSee('/line/' . $dcLine->id, false);

        $response = $this->withCookie('origin', $ma->id)->get('/_test-sidebar/' . $dc->id)->assertOk();
        $this->assertBadgeMenu($response->getContent(), $dcLine, 1);
        $response->assertDontSee('/line/' . $maLine->id, false);

        $response = $this->withCookie('origin', $ma->id)->get('/_test-sidebar')->assertOk();
        $this->assertBadgeMenu($response->getContent(), $maLine, 1);
        $response->assertDontSee('/line/' . $dcLine->id, false);
    }

    private function buatProblemMenu(Line $line, bool $troubleshoot, ?array $approval, $kapan = null): Henkaten
    {
        $problem = Henkaten::create([
            'line_id' => $line->id,
            '4M' => 'machine',
            'status' => 'henkaten',
            'date' => $kapan ?: now(),
            'is_done' => empty($approval['ldr']) ? '0' : '1',
        ]);
        if ($troubleshoot) {
            Troubleshoot::create(['henkaten_id' => $problem->id, 'result_check' => 'ok', 'inspection_report' => 'no need', 'before_treatment' => 'ng', 'after_treatment' => 'ok']);
        }
        if ($approval !== null) {
            Approval::create(array_merge(['henkaten_id' => $problem->id, 'status' => 'Leader'], $approval));
        }

        return $problem;
    }

    private function assertBadgeMenu(string $html, Line $line, int $expected): void
    {
        $href = preg_quote('/line/' . $line->id . '/' . $line->origin_id, '#');
        $this->assertSame(1, preg_match('#<a[^>]+href="' . $href . '"[^>]*>(.*?)</a>#s', $html, $link));
        $hasBadge = preg_match('/class="[^"]*line-problem-count[^"]*"[^>]*>\s*(\d+)/', $link[1], $badge);
        $this->assertSame($expected > 0 ? 1 : 0, $hasBadge, $line->name);
        if ($expected > 0) {
            $this->assertSame($expected, (int) $badge[1], $line->name);
        }
    }
}
