{{--
    Peta area versi 3D.

    Yang bisa dan tidak bisa dibuat dari data yang ada:
    denah line tersimpan sebagai FOTO ditambah koordinat 2D tiap pos
    (positions.top/left/size). Tidak ada tinggi, tidak ada bentuk mesin, tidak
    ada model gedung — jadi ruangan tiga dimensinya tidak bisa direkonstruksi.
    Yang dibuat di sini: fotonya dipakai sebagai lantai, lalu operator berdiri
    di atasnya pada koordinat yang persis sama dengan pin 2D. Kameranya bebas
    diputar. Jadi ini "diorama", bukan model pabrik.

    Perhitungan posisi sengaja TIDAK diulang di sini — dikirim dari line.blade.php
    memakai rumus yang sama dengan pin 2D, supaya kedua tampilan tidak pernah
    berbeda letak.

    Butuh: $peta3d (array pekerja), $peta3dGambar, $peta3dRasio
--}}
<div class="line-map-3d" id="peta3d" data-peta="{{ json_encode($peta3d) }}" data-gambar="{{ $peta3dGambar }}"
    data-rasio="{{ $peta3dRasio }}"
    data-three="{{ asset('js/three.min.js') }}" data-orbit="{{ asset('js/three-orbitcontrols.js') }}"
    style="--rasio:{{ $peta3dRasio }}" hidden>
    <div class="line-map-3d-kanvas"></div>
    <div class="line-map-3d-tip" hidden></div>
    <div class="line-map-3d-status">Memuat peta 3D…</div>
    <div class="line-map-3d-bantuan">Seret untuk memutar · scroll untuk zoom</div>
</div>

@once
    @push('scripts')
        <script>
            (function() {
                const kotak = document.getElementById('peta3d');
                if (!kotak) return;

                const kanvas = kotak.querySelector('.line-map-3d-kanvas');
                const tip = kotak.querySelector('.line-map-3d-tip');
                const status = kotak.querySelector('.line-map-3d-status');

                const pekerjaData = JSON.parse(kotak.dataset.peta || '[]');
                const rasio = parseFloat(kotak.dataset.rasio) || 1.5;

                const diam = matchMedia('(prefers-reduced-motion: reduce)').matches;

                // Lebar lantai dipatok 10 satuan; sisanya ikut rasio foto.
                const LEBAR = 10,
                    PANJANG = 10 / rasio;

                /*
                 * Skala orang terhadap pin.
                 *
                 * Tidak ada satuan dunia nyata yang tersimpan di database —
                 * positions.size hanya ukuran pin di foto. Angka ini yang
                 * menerjemahkannya jadi tinggi orang, dan memang perlu disetel
                 * per pabrik kalau fotonya diambil dari ketinggian berbeda.
                 */
                const TINGGI_PER_PIN = 3.4;

                const WARNA = {
                    running: 0x16a34a,
                    henkaten: 0xf59e0b,
                    stop: 0xdc2626,
                    off: 0x94a3b8,
                };

                let siap = false,
                    jalan = false,
                    sedangMuat = false;
                let renderer, scene, camera, controls, raycaster, jam;
                const pekerja = [];
                const sasaran = [];

                function muatSkrip(src) {
                    return new Promise((res, rej) => {
                        if (document.querySelector('script[src="' + src + '"]')) return res();
                        const s = document.createElement('script');
                        s.src = src;
                        s.onload = res;
                        s.onerror = () => rej(new Error(src));
                        document.head.appendChild(s);
                    });
                }

                /** Label angka pos — digambar ke canvas, dipakai sebagai sprite. */
                function labelPos(teks, warna) {
                    const c = document.createElement('canvas');
                    c.width = c.height = 128;
                    const g = c.getContext('2d');
                    g.fillStyle = '#' + warna.toString(16).padStart(6, '0');
                    g.beginPath();
                    g.arc(64, 64, 54, 0, Math.PI * 2);
                    g.fill();
                    g.strokeStyle = '#fff';
                    g.lineWidth = 8;
                    g.stroke();
                    g.fillStyle = '#fff';
                    g.font = 'bold 60px system-ui, sans-serif';
                    g.textAlign = 'center';
                    g.textBaseline = 'middle';
                    g.fillText(String(teks).slice(0, 3), 64, 68);

                    const t = new THREE.CanvasTexture(c);
                    t.encoding = THREE.sRGBEncoding;
                    return t;
                }

                /** Satu operator: badan, kepala, dua lengan, bayangan kontak. */
                function buatPekerja(w, tinggi) {
                    const grup = new THREE.Group();
                    const warna = WARNA[w.status] || WARNA.off;
                    const kulit = new THREE.MeshStandardMaterial({
                        color: 0xe8c9a8,
                        roughness: .9
                    });
                    const baju = new THREE.MeshStandardMaterial({
                        color: warna,
                        roughness: .75,
                        // operator yang belum scan ditampilkan tembus pandang,
                        // bukan disembunyikan — posnya tetap kelihatan terisi
                        transparent: !w.hadir,
                        opacity: w.hadir ? 1 : .35,
                    });

                    const tBadan = tinggi * .42,
                        rBadan = tinggi * .13;
                    const badan = new THREE.Mesh(new THREE.CapsuleGeometry(rBadan, tBadan, 4, 12), baju);
                    badan.position.y = tinggi * .45;
                    grup.add(badan);

                    const kepala = new THREE.Mesh(new THREE.SphereGeometry(tinggi * .115, 16, 12), kulit);
                    kepala.position.y = tinggi * .82;
                    grup.add(kepala);

                    // helm, supaya terbaca sebagai orang pabrik dari jauh
                    const helm = new THREE.Mesh(
                        new THREE.SphereGeometry(tinggi * .125, 16, 10, 0, Math.PI * 2, 0, Math.PI / 2),
                        new THREE.MeshStandardMaterial({
                            color: 0xfbbf24,
                            roughness: .5
                        }));
                    helm.position.y = tinggi * .845;
                    grup.add(helm);

                    const lengan = [];
                    for (const sisi of [-1, 1]) {
                        const pivot = new THREE.Group();
                        pivot.position.set(sisi * rBadan * 1.15, tinggi * .62, 0);
                        const l = new THREE.Mesh(
                            new THREE.CapsuleGeometry(tinggi * .042, tinggi * .26, 3, 8), baju);
                        l.position.y = -tinggi * .16;
                        pivot.add(l);
                        grup.add(pivot);
                        lengan.push(pivot);
                    }

                    const bayang = new THREE.Mesh(
                        new THREE.CircleGeometry(rBadan * 1.6, 20),
                        new THREE.MeshBasicMaterial({
                            color: 0x000000,
                            transparent: true,
                            opacity: .22,
                            depthWrite: false
                        }));
                    bayang.rotation.x = -Math.PI / 2;
                    bayang.position.y = .012;
                    grup.add(bayang);

                    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({
                        map: labelPos(w.pos, warna),
                        depthTest: false,
                        transparent: true,
                    }));
                    sprite.scale.setScalar(tinggi * .42);
                    sprite.position.y = tinggi * 1.15;
                    grup.add(sprite);

                    grup.position.set(w.wx, 0, w.wz);
                    grup.userData.pekerja = w;
                    badan.userData.induk = grup;
                    kepala.userData.induk = grup;

                    sasaran.push(badan, kepala);
                    return {
                        grup,
                        lengan,
                        badan,
                        dasarY: 0,
                        // fase dibuat dari nomor pos, bukan acak: gerakannya tidak
                        // berubah tiap kali halaman dimuat ulang
                        fase: (parseInt(w.pos, 10) || 0) * 1.7 % (Math.PI * 2),
                    };
                }

                /*
                 * Membaca denah dari fotonya sendiri.
                 *
                 * Database tidak menyimpan bentuk mesin — hanya foto denah. Tapi foto
                 * denah di project ini bukan foto kamera: gambar vektor warna rata
                 * (mesin oranye, alat merah, rak tosca, conveyor abu-abu). Jadi
                 * bendanya bisa dibaca balik dari warna: piksel sewarna yang
                 * bersambung dikumpulkan jadi satu gumpalan, tiap gumpalan
                 * ditegakkan jadi satu benda 3D di tempat yang sama persis.
                 *
                 * Ini tafsiran warna, bukan data. Kalau denah baru memakai warna lain,
                 * yang disetel cuma jenisWarna() dan TINGGI di bawah — satu tempat.
                 */
                // 480 bukan angka bebas: garis rak di denah tebalnya ~10 piksel dari
                // 2600, di grid yang lebih kasar garisnya putus dan kantong rak bocor
                // ke latar belakang
                const LEBAR_PINDAI = 480;
                const TINGGI = {
                    mesin: 1,
                    alat: .55,
                    rak: .45,
                    conveyor: .18,
                    garis: .3,  // sekat rak
                    kosong: .16 // kantong rak
                };
                const sabuk = [];

                /** Warna satu piksel jadi jenis benda. null = lantai kosong / garis, dilewati. */
                function jenisWarna(r, g, b) {
                    const maks = Math.max(r, g, b),
                        beda = maks - Math.min(r, g, b);
                    // tak berwarna: abu-abu conveyor, hitam sekat rak, putih bisa
                    // lantai kosong bisa juga kantong rak — dibedakan belakangan dari
                    // apa yang mengelilinginya
                    if (beda < 28) return maks > 242 ? 'kosong' : maks > 150 ? 'conveyor' : 'garis';
                    const h = (maks === r ? ((g - b) / beda + 6) % 6 :
                        maks === g ? (b - r) / beda + 2 : (r - g) / beda + 4) * 60;
                    if (h >= 20 && h < 75) return 'mesin'; // oranye/kuning
                    if (h < 20 || h >= 320) return 'alat'; // merah/salmon
                    if (h >= 120 && h < 200) return 'rak'; // tosca
                    return 'mesin';
                }

                /** Foto jadi daftar gumpalan sewarna yang bersambung. */
                function pindaiDenah(img) {
                    const W = LEBAR_PINDAI,
                        H = Math.max(1, Math.round(W * img.height / img.width));
                    const c = document.createElement('canvas');
                    c.width = W;
                    c.height = H;
                    const g = c.getContext('2d', {
                        willReadFrequently: true
                    });
                    // jangan dihaluskan: pengecilan harus mempertahankan warna asli,
                    // kalau dicampur, garis hitam tipis berubah jadi abu-abu alias
                    // conveyor palsu
                    g.imageSmoothingEnabled = false;
                    g.drawImage(img, 0, 0, W, H);
                    const px = g.getImageData(0, 0, W, H).data;

                    const jenis = new Array(W * H).fill(null);
                    for (let i = 0; i < jenis.length; i++) {
                        if (px[i * 4 + 3] > 128) jenis[i] = jenisWarna(px[i * 4], px[i * 4 + 1], px[i * 4 + 2]);
                    }

                    const label = new Int32Array(W * H).fill(-1);
                    const gumpal = [],
                        tumpuk = [];
                    for (let s = 0; s < jenis.length; s++) {
                        if (jenis[s] === null || label[s] >= 0) continue;
                        const id = gumpal.length;
                        const k = {
                            id,
                            jenis: jenis[s],
                            x0: 1e9,
                            x1: -1,
                            y0: 1e9,
                            y1: -1,
                            n: 0,
                            r: 0,
                            g: 0,
                            b: 0,
                            tepi: false,
                            // apa saja yang menempel di pinggir gumpalan ini; dipakai
                            // untuk membedakan kantong rak dari lantai kosong
                            tetangga: {}
                        };
                        const cek = (q) => {
                            if (jenis[q] !== k.jenis) {
                                k.tetangga[jenis[q]] = (k.tetangga[jenis[q]] || 0) + 1;
                                return;
                            }
                            if (label[q] < 0) {
                                label[q] = id;
                                tumpuk.push(q);
                            }
                        };
                        label[s] = id;
                        tumpuk.push(s);
                        while (tumpuk.length) {
                            const p = tumpuk.pop(),
                                x = p % W,
                                y = (p / W) | 0;
                            k.n++;
                            k.r += px[p * 4];
                            k.g += px[p * 4 + 1];
                            k.b += px[p * 4 + 2];
                            if (x < k.x0) k.x0 = x;
                            if (x > k.x1) k.x1 = x;
                            if (y < k.y0) k.y0 = y;
                            if (y > k.y1) k.y1 = y;
                            if (x === 0 || y === 0 || x === W - 1 || y === H - 1) k.tepi = true;
                            if (x > 0) cek(p - 1);
                            if (x < W - 1) cek(p + 1);
                            if (y > 0) cek(p - W);
                            if (y < H - 1) cek(p + W);
                        }
                        gumpal.push(k);
                    }
                    return {
                        gumpal,
                        label,
                        W,
                        H
                    };
                }

                /*
                 * Gumpalan jadi beberapa persegi panjang.
                 *
                 * Perlu karena conveyor bentuknya cincin atau U — kotak pembatasnya
                 * akan menutup seluruh lubang di tengah. Baris yang lebarnya sama
                 * digabung ke bawah, jadi satu cincin keluar sebagai empat batang.
                 */
                const MAKS_BARIS = 9; // tinggi maksimum satu anak tangga di tikungan

                function pecahKotak(label, id, W, b) {
                    const hasil = [];
                    let buka = [];
                    for (let y = b.y0; y <= b.y1; y++) {
                        const baris = [];
                        for (let x = b.x0; x <= b.x1; x++) {
                            if (label[y * W + x] !== id) continue;
                            const mulai = x;
                            while (x <= b.x1 && label[y * W + x] === id) x++;
                            baris.push([mulai, x - 1]);
                        }
                        const lanjut = [];
                        for (const [x0, x1] of baris) {
                            /*
                             * Baris yang persis sama disambung tanpa batas — bagian
                             * lurus conveyor keluar utuh sebagai satu batang.
                             *
                             * Baris yang cuma bergeser sedikit (tikungan) ikut
                             * disambung memakai gabungan lebarnya, tapi dibatasi
                             * MAKS_BARIS. Tanpa toleransi ini tiap baris tikungan
                             * jadi kepingan satu piksel; tanpa batasnya, kepingan
                             * itu malah melebar menutup lubang di tengah.
                             */
                            let pilih = -1,
                                terbaik = 0;
                            for (let i = 0; i < buka.length; i++) {
                                const o = buka[i];
                                const tindih = Math.min(o.x1, x1) - Math.max(o.x0, x0) + 1;
                                if (tindih <= 0) continue;
                                const rasio = tindih / Math.max(o.x1 - o.x0, x1 - x0, 1);
                                const sama = o.x0 === x0 && o.x1 === x1;
                                if (!sama && (rasio < .6 || o.y1 - o.y0 + 1 >= MAKS_BARIS)) continue;
                                if (rasio > terbaik) {
                                    terbaik = rasio;
                                    pilih = i;
                                }
                            }
                            if (pilih >= 0) {
                                const o = buka.splice(pilih, 1)[0];
                                o.x0 = Math.min(o.x0, x0);
                                o.x1 = Math.max(o.x1, x1);
                                o.y1 = y;
                                lanjut.push(o);
                            } else lanjut.push({
                                x0,
                                x1,
                                y0: y,
                                y1: y
                            });
                        }
                        hasil.push(...buka);
                        buka = lanjut;
                    }
                    hasil.push(...buka);
                    return hasil.filter((o) => o.x1 - o.x0 >= 1 && o.y1 - o.y0 >= 1);
                }

                /** Garis sabuk; dibuat dua arah supaya tidak perlu memutar UV. */
                const simpanSabuk = new Map();

                function teksturSabuk(tegak, ulang) {
                    const kunci = tegak + '|' + ulang;
                    if (simpanSabuk.has(kunci)) return simpanSabuk.get(kunci);
                    const c = document.createElement('canvas');
                    c.width = tegak ? 8 : 64;
                    c.height = tegak ? 64 : 8;
                    const g = c.getContext('2d');
                    g.fillStyle = '#4b5563';
                    g.fillRect(0, 0, c.width, c.height);
                    g.fillStyle = '#9ca3af';
                    tegak ? g.fillRect(0, 0, 8, 22) : g.fillRect(0, 0, 22, 8);
                    const t = new THREE.CanvasTexture(c);
                    t.wrapS = t.wrapT = THREE.RepeatWrapping;
                    t.repeat.set(tegak ? 1 : ulang, tegak ? ulang : 1);
                    simpanSabuk.set(kunci, t);
                    sabuk.push({
                        t,
                        tegak
                    });
                    return t;
                }

                /*
                 * Bentuk benda dirakit dari balok dasar, bukan dari model 3D unduhan.
                 *
                 * Model gratis (Kenney, Quaternius, Poly Pizza) ukurannya tetap,
                 * sedangkan tiap kotak di denah punya panjang-lebar sendiri-sendiri —
                 * modelnya harus dipaksa melar dan justru jadi aneh, plus menambah
                 * berkas berat dan GLTFLoader. Rakitan di bawah menyesuaikan sendiri
                 * ke ukuran kotak apa pun dan tidak menambah satu berkas pun.
                 *
                 * Semua yang dikembalikan berdiri di y = 0.
                 */
                function bahanGelap() {
                    return new THREE.MeshStandardMaterial({
                        color: 0x454b55,
                        roughness: .75
                    });
                }

                /** Mesin: alas, badan, tutup bernama, lalu panel dan menara andon. */
                function buatMesin(lx, ty, lz, sisi, atas, rinci) {
                    const g = new THREE.Group();
                    const gelap = bahanGelap();

                    const alas = new THREE.Mesh(new THREE.BoxGeometry(lx, ty * .12, lz), gelap);
                    alas.position.y = ty * .06;
                    g.add(alas);

                    const bw = lx * .9,
                        bd = lz * .9,
                        bh = ty * .74;
                    const badan = new THREE.Mesh(new THREE.BoxGeometry(bw, bh, bd), sisi);
                    badan.position.y = ty * .12 + bh / 2;
                    g.add(badan);

                    // tutupnya memakai potongan foto denah, jadi nama mesin tetap
                    // terbaca dari atas persis seperti di tampilan 2D
                    const th = ty * .14;
                    const tutup = new THREE.Mesh(new THREE.BoxGeometry(bw * .98, th, bd * .98),
                        [gelap, gelap, atas, gelap, gelap, gelap]);
                    tutup.position.y = ty * .12 + bh + th / 2;
                    g.add(tutup);

                    if (!rinci || Math.min(lx, lz) < .45) return g;

                    const panel = new THREE.Mesh(new THREE.BoxGeometry(bw * .34, ty * .3, ty * .07), gelap);
                    panel.position.set(0, ty * .5, bd / 2 + ty * .035);
                    g.add(panel);
                    const layar = new THREE.Mesh(new THREE.PlaneGeometry(bw * .24, ty * .16),
                        new THREE.MeshBasicMaterial({
                            color: 0x38bdf8
                        }));
                    layar.position.set(0, ty * .52, bd / 2 + ty * .076);
                    g.add(layar);

                    /*
                     * Menara andon — HIASAN, bukan status.
                     *
                     * Status per mesin tidak ada di database (yang ada status 4M per
                     * line). Lampunya sengaja dibuat redup semua supaya tidak ada
                     * yang membacanya sebagai andon sungguhan di layar lantai
                     * produksi. Kalau nanti statusnya ada, di sini tempat
                     * menyalakannya.
                     */
                    const tiang = new THREE.Mesh(
                        new THREE.CylinderGeometry(ty * .022, ty * .022, ty * .34, 8),
                        new THREE.MeshStandardMaterial({
                            color: 0x8b929b,
                            roughness: .5,
                            metalness: .3
                        }));
                    tiang.position.set(-bw * .36, ty + ty * .17, -bd * .34);
                    g.add(tiang);
                    let y = ty + ty * .3;
                    for (const c of [0x7f3030, 0x7f6a2a, 0x2f6b43]) {
                        const lampu = new THREE.Mesh(new THREE.SphereGeometry(ty * .042, 10, 8),
                            new THREE.MeshStandardMaterial({
                                color: c,
                                roughness: .45
                            }));
                        lampu.position.set(tiang.position.x, y, tiang.position.z);
                        g.add(lampu);
                        y -= ty * .095;
                    }
                    return g;
                }

                /** Sekat rak: balok tipis, berdiri di y = 0 seperti yang lain. */
                function buatDinding(lx, ty, lz) {
                    const g = new THREE.Group();
                    const d = new THREE.Mesh(new THREE.BoxGeometry(lx, ty, lz), bahanGelap());
                    d.position.y = ty / 2;
                    g.add(d);
                    return g;
                }

                /** Conveyor: rangka baja rendah, sabuk bergaris di atasnya. */
                function buatSabuk(lx, ty, lz, rangka, atas) {
                    const g = new THREE.Group();
                    const bawah = new THREE.Mesh(new THREE.BoxGeometry(lx, ty * .62, lz), rangka);
                    bawah.position.y = ty * .31;
                    g.add(bawah);
                    const tegak = lz > lx;
                    const sabukMesh = new THREE.Mesh(
                        new THREE.BoxGeometry(tegak ? lx * .74 : lx, ty * .38, tegak ? lz : lz * .74),
                        [rangka, rangka, atas, rangka, rangka, rangka]);
                    sabukMesh.position.y = ty * .81;
                    g.add(sabukMesh);
                    return g;
                }

                /** Gumpalan bulat jadi meja putar: kaki mengecil, piringan di atas. */
                function buatMejaPutar(lx, ty, sisi, atas) {
                    const g = new THREE.Group();
                    const kaki = new THREE.Mesh(
                        new THREE.CylinderGeometry(lx * .17, lx * .26, ty * .55, 16), bahanGelap());
                    kaki.position.y = ty * .275;
                    g.add(kaki);
                    const piring = new THREE.Mesh(
                        new THREE.CylinderGeometry(lx / 2, lx / 2, ty * .45, 32), [sisi, atas, sisi]);
                    piring.position.y = ty * .775;
                    g.add(piring);
                    return g;
                }

                /**
                 * Satu kotak di denah jadi satu benda berdiri. Sisi atasnya memakai
                 * potongan foto yang sama, jadi tulisan nama mesin ikut terbawa ke
                 * permukaan atas dan tetap terbaca dari kamera.
                 */
                function buatBenda(k, bagian, peta, foto) {
                    const W = peta.W,
                        H = peta.H;
                    const u0 = bagian.x0 / W,
                        u1 = (bagian.x1 + 1) / W;
                    const v0 = bagian.y0 / H,
                        v1 = (bagian.y1 + 1) / H;
                    const lx = (u1 - u0) * LEBAR,
                        lz = (v1 - v0) * PANJANG;
                    // conveyor dipatok tingginya: potongan di tikungan ukurannya
                    // beda-beda, kalau tinggi ikut ukuran sambungannya bergerigi
                    const ty = k.jenis === 'conveyor' ? TINGGI.conveyor :
                        Math.min(TINGGI[k.jenis], Math.min(lx, lz) * .9);
                    // conveyor diwarnai baja, bukan rata-rata abu-abu mudanya:
                    // kalau tidak, sabuknya hilang ditelan lantai yang juga terang
                    const warna = k.jenis === 'conveyor' ? new THREE.Color(0x737b85) :
                        new THREE.Color(k.r / k.n / 255, k.g / k.n / 255, k.b / k.n / 255);

                    const sisi = new THREE.MeshStandardMaterial({
                        color: warna,
                        roughness: .8
                    });

                    let atas;
                    if (k.jenis === 'conveyor') {
                        const tegak = lz > lx;
                        atas = new THREE.MeshStandardMaterial({
                            map: teksturSabuk(tegak, Math.max(2, Math.round((tegak ? lz : lx) / .45))),
                            roughness: .85
                        });
                    } else {
                        const t = foto.clone();
                        t.needsUpdate = true;
                        t.offset.set(u0, 1 - v1);
                        t.repeat.set(u1 - u0, v1 - v0);
                        atas = new THREE.MeshStandardMaterial({
                            map: t,
                            roughness: .7
                        });
                    }

                    // bulat (meja putar) dikenali dari gumpalan yang hanya mengisi
                    // sekitar 78% kotaknya sementara sisinya hampir sama panjang
                    const isi = k.n / ((k.x1 - k.x0 + 1) * (k.y1 - k.y0 + 1));
                    const bulat = (k.jenis === 'mesin' || k.jenis === 'alat') &&
                        isi > .6 && isi < .88 && lx / lz > .82 && lx / lz < 1.22;

                    const m = k.jenis === 'conveyor' ? buatSabuk(lx, ty, lz, sisi, atas) :
                        k.jenis === 'garis' ? buatDinding(lx, ty, lz) :
                        bulat ? buatMejaPutar(lx, ty, sisi, atas) :
                        buatMesin(lx, ty, lz, sisi, atas, k.jenis === 'mesin');
                    m.position.set((u0 + u1) / 2 * LEBAR - LEBAR / 2, 0,
                        (v0 + v1) / 2 * PANJANG - PANJANG / 2);
                    return m;
                }

                /** Tetangga terbanyak di pinggir gumpalan. */
                function dikelilingi(k) {
                    let menang = null;
                    for (const j in k.tetangga) {
                        if (menang === null || k.tetangga[j] > k.tetangga[menang]) menang = j;
                    }
                    return menang;
                }

                function bangunDenah(foto) {
                    const peta = pindaiDenah(foto.image);
                    for (const k of peta.gumpal) {
                        // gumpalan kecil = sisa anti-alias atau huruf, bukan benda
                        if (k.n < 100 || k.x1 - k.x0 < 4 || k.y1 - k.y0 < 4) continue;

                        /*
                         * Putih ada dua arti. Latar denah juga putih, jadi yang
                         * dibangun hanya kantong putih yang TERKURUNG garis hitam —
                         * itu rak. Lantai kosong selalu menyentuh tepi gambar, dan
                         * lubang di tengah conveyor dikelilingi abu-abu, bukan hitam.
                         */
                        if (k.jenis === 'kosong' && (k.tepi || dikelilingi(k) !== 'garis')) continue;
                        // garis tipis sisa huruf atau bingkai gambar, bukan sekat
                        if (k.jenis === 'garis' && k.n < 400) continue;

                        const berlubang = k.jenis === 'conveyor' || k.jenis === 'garis';
                        const bagian = berlubang ? pecahKotak(peta.label, k.id, peta.W, k) : [k];
                        for (const b of bagian) scene.add(buatBenda(k, b, peta, foto));
                    }
                }

                function init() {
                    scene = new THREE.Scene();
                    jam = new THREE.Clock();
                    raycaster = new THREE.Raycaster();

                    renderer = new THREE.WebGLRenderer({
                        antialias: true,
                        alpha: true
                    });
                    renderer.setPixelRatio(Math.min(devicePixelRatio, 2));
                    renderer.outputEncoding = THREE.sRGBEncoding;
                    kanvas.appendChild(renderer.domElement);

                    camera = new THREE.PerspectiveCamera(42, 1, .1, 200);
                    camera.position.set(0, PANJANG * .95, PANJANG * 1.15);

                    controls = new THREE.OrbitControls(camera, renderer.domElement);
                    controls.enableDamping = true;
                    controls.dampingFactor = .08;
                    // dibatasi supaya kamera tidak pernah masuk ke bawah lantai
                    controls.maxPolarAngle = 1.45;
                    controls.minDistance = 2;
                    controls.maxDistance = PANJANG * 3;

                    scene.add(new THREE.HemisphereLight(0xffffff, 0x9aa3ad, 1.05));
                    const matahari = new THREE.DirectionalLight(0xffffff, .65);
                    matahari.position.set(LEBAR * .5, PANJANG * 1.2, PANJANG * .4);
                    scene.add(matahari);

                    const lantai = new THREE.Mesh(
                        new THREE.PlaneGeometry(LEBAR, PANJANG),
                        new THREE.MeshBasicMaterial({
                            color: 0xdddddd
                        }));
                    lantai.rotation.x = -Math.PI / 2;
                    scene.add(lantai);

                    new THREE.TextureLoader().load(kotak.dataset.gambar, (t) => {
                        t.encoding = THREE.sRGBEncoding;
                        t.anisotropy = renderer.capabilities.getMaxAnisotropy();
                        lantai.material.map = t;
                        lantai.material.color.set(0xffffff);
                        lantai.material.needsUpdate = true;
                        bangunDenah(t);
                    });

                    for (const w of pekerjaData) {
                        const tinggi = Math.min(Math.max(w.d * LEBAR * TINGGI_PER_PIN, .35), 1.6);
                        pekerja.push(buatPekerja(w, tinggi));
                        scene.add(pekerja[pekerja.length - 1].grup);
                    }

                    ukur();
                    new ResizeObserver(ukur).observe(kanvas);
                    renderer.domElement.addEventListener('pointermove', sorot);
                    renderer.domElement.addEventListener('pointerleave', () => tip.hidden = true);
                    siap = true;
                }

                function ukur() {
                    const l = kanvas.clientWidth,
                        t = kanvas.clientHeight;
                    if (!l || !t) return;
                    camera.aspect = l / t;
                    camera.updateProjectionMatrix();
                    // ukuran CSS harus ikut diset: tanpa itu kanvas melar sebesar
                    // piksel fisik (layar Windows 125%/150%) dan jebol dari kartunya
                    renderer.setSize(l, t);
                }

                function sorot(e) {
                    const r = renderer.domElement.getBoundingClientRect();
                    raycaster.setFromCamera(new THREE.Vector2(
                        (e.clientX - r.left) / r.width * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1
                    ), camera);

                    const kena = raycaster.intersectObjects(sasaran, false)[0];
                    if (!kena) {
                        tip.hidden = true;
                        renderer.domElement.style.cursor = '';
                        return;
                    }
                    const w = kena.object.userData.induk.userData.pekerja;
                    tip.innerHTML = '<b>' + w.nama + '</b><span>Pos ' + w.pos +
                        (w.npk ? ' · ' + w.npk : '') + (w.hadir ? '' : ' · belum scan') + '</span>';
                    tip.hidden = false;
                    tip.style.left = (e.clientX - r.left) + 'px';
                    tip.style.top = (e.clientY - r.top) + 'px';
                    renderer.domElement.style.cursor = 'pointer';
                }

                function gambarUlang() {
                    if (!jalan) return;
                    requestAnimationFrame(gambarUlang);

                    const t = jam.getElapsedTime();
                    if (!diam) {
                        for (const p of pekerja) {
                            // badan naik-turun pelan, lengan berayun bergantian:
                            // cukup untuk terbaca "sedang bekerja" tanpa rig
                            p.grup.position.y = Math.sin(t * 1.6 + p.fase) * .018;
                            p.grup.rotation.y = Math.sin(t * .5 + p.fase) * .12;
                            p.lengan[0].rotation.x = -.55 + Math.sin(t * 2.4 + p.fase) * .45;
                            p.lengan[1].rotation.x = -.55 + Math.sin(t * 2.4 + p.fase + Math.PI) * .45;
                        }
                    }
                    if (!diam) {
                        for (const s of sabuk) {
                            // garis sabuk berjalan; arah aliran tidak tersimpan di mana
                            // pun, jadi dipilih satu arah tetap — yang perlu terbaca
                            // cuma "conveyor ini sedang jalan"
                            const o = (t * .22) % 1;
                            s.tegak ? (s.t.offset.y = -o) : (s.t.offset.x = -o);
                        }
                    }
                    controls.update();
                    renderer.render(scene, camera);
                }

                function mulai() {
                    if (jalan) return;
                    jalan = true;
                    jam.start();
                    gambarUlang();
                }

                function berhenti() {
                    jalan = false;
                }

                /** Dipanggil tombol 2D/3D di header kartu. */
                kotak.aktifkan = function() {
                    kotak.hidden = false;
                    if (siap) {
                        ukur();
                        mulai();
                        return;
                    }
                    if (sedangMuat) return;
                    sedangMuat = true;

                    muatSkrip(kotak.dataset.three)
                        .then(() => muatSkrip(kotak.dataset.orbit))
                        .then(() => {
                            if (!window.WebGLRenderingContext) throw new Error('tanpa webgl');
                            init();
                            status.hidden = true;
                            mulai();
                        })
                        .catch(() => {
                            status.textContent =
                                'Peta 3D tidak bisa ditampilkan di perangkat ini. Gunakan tampilan 2D.';
                            sedangMuat = false;
                        });
                };

                kotak.matikan = function() {
                    kotak.hidden = true;
                    berhenti();
                };

                const dua = document.querySelector('.line-map');
                kotak.closest('.card').querySelectorAll('[data-map-view]').forEach((b) => {
                    b.addEventListener('click', () => {
                        const tigaD = b.dataset.mapView === '3d';
                        b.parentElement.querySelectorAll('button')
                            .forEach((x) => x.classList.toggle('is-on', x === b));
                        if (dua) dua.hidden = tigaD;
                        tigaD ? kotak.aktifkan() : kotak.matikan();
                    });
                });

                // 3D adalah tampilan awal, jadi three.js ikut diunduh tiap halaman
                // Line dibuka — bukan lagi saat tombol ditekan. Tombol 2D tetap ada
                // untuk perangkat yang berat atau tanpa WebGL.
                kotak.aktifkan();

                // Jangan membakar GPU saat tab ditinggal — halaman ini biasa
                // dibiarkan terbuka seharian di layar lantai produksi.
                document.addEventListener('visibilitychange', () => {
                    if (document.hidden) berhenti();
                    else if (!kotak.hidden && siap) mulai();
                });
            })();
        </script>
    @endpush
@endonce
