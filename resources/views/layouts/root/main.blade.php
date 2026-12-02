<!DOCTYPE html>
<html lang="id">

<head>
    @include('layouts.partials.head')
</head>

<body @isset($operationalNotch) class="has-operational-notch" data-active-origin="{{ $operationalNotch['origin']['id'] }}" @endisset data-user-id="{{ auth()->id() }}" @if(auth()->user()?->isTrial()) data-trial-account="{{ auth()->id() }}" @endif data-cleared-draft="{{ is_string(session('draft_cleared')) ? session('draft_cleared') : '' }}">
    @if ($trialFrame ?? false)
        @include('pages.trial.notch')
    @endif
    @isset($operationalNotch)
        @include('layouts.partials.operational-notch')
    @endisset
    <div class="app app-scale-90" id="app">
        @include('layouts.partials.nav')
        <button type="button" class="sidebar-backdrop" id="sidebarBackdrop"
            aria-label="Tutup menu navigasi"></button>

        <div class="app-main">
            @if (auth()->user()?->isTrial())
                @include('pages.trial.context')
            @else
                @include('layouts.partials.header')
            @endif

            <main class="app-content">
                @yield('main')
            </main>
        </div>

        <div class="modal fade app-confirm-modal" id="appConfirmModal" tabindex="-1"
            aria-labelledby="appConfirmTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <div class="app-confirm-heading">
                            <span class="app-confirm-icon"><i class="ti ti-alert-triangle"></i></span>
                            <div>
                                <h5 class="modal-title" id="appConfirmTitle">Konfirmasi tindakan</h5>
                                <small>Tindakan ini perlu dipastikan terlebih dahulu.</small>
                            </div>
                        </div>
                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <p class="app-confirm-message mb-0" id="appConfirmMessage"></p>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-light" type="button" data-bs-dismiss="modal">Batal</button>
                        <button class="btn btn-danger" type="button" id="appConfirmButton">Hapus</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/jquery-3.6.3.min.js') }}"></script>
    <script src="{{ asset('dist/libs/jquery-ui/dist/jquery-ui.min.js') }}"></script>
    <script src="{{ asset('dist/libs/jquery-repeater/jquery.repeater.min.js') }}"></script>
    <script src="{{ asset('dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('dist/js/repeater-init.js') }}"></script>
    <script src="{{ asset('js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('js/dataTables.bootstrap4.min.js') }}"></script>
    <script src="{{ asset('dist/libs/select2/dist/js/select2.full.min.js') }}"></script>
    <script src="{{ asset('js/bootstrap4-toggle.min.js') }}"></script>
    <script src="{{ asset('dist/js/moment.js') }}"></script>
    <script src="{{ asset('dist/js/daterangepicker.js') }}"></script>
    <script src="{{ asset('js/iziToast.min.js') }}"></script>
    @if ($trialFrame ?? false)
        <link rel="stylesheet" href="{{ asset('css/trial.css') }}?v={{ filemtime(public_path('css/trial.css')) }}">
        <script src="{{ asset('js/trial-frame.js') }}?v={{ filemtime(public_path('js/trial-frame.js')) }}"></script>
    @endif

    <script>
        (function() {
            window.appToast = function(status, message) {
                if (!message || typeof iziToast === 'undefined') return;

                const method = status === 'success' ? 'success' : (status === 'warning' ? 'warning' : 'error');
                iziToast[method]({
                    title: status === 'success' ? 'Berhasil' : (status === 'warning' ? 'Perhatian' : 'Gagal'),
                    message,
                    position: 'bottomRight'
                });
            };

            window.appSubmit = {
                start(button, label) {
                    if (!button || button.dataset.submitLoading === 'true') return;

                    const hasText = button.textContent.trim().length > 0;
                    button.dataset.submitHtml = button.innerHTML;
                    button.dataset.submitLoading = 'true';
                    button.disabled = true;
                    button.setAttribute('aria-busy', 'true');

                    const spinner = document.createElement('span');
                    spinner.className = 'spinner-border spinner-border-sm';
                    spinner.setAttribute('aria-hidden', 'true');
                    button.replaceChildren(spinner);

                    if (hasText) {
                        const text = document.createElement('span');
                        text.textContent = label || button.dataset.loadingLabel || 'Memproses...';
                        button.append(text);
                    }
                },
                stop(button) {
                    if (!button || button.dataset.submitLoading !== 'true') return;
                    button.innerHTML = button.dataset.submitHtml;
                    button.disabled = false;
                    button.removeAttribute('aria-busy');
                    delete button.dataset.submitHtml;
                    delete button.dataset.submitLoading;
                }
            };

            const modalElement = document.getElementById('appConfirmModal');
            const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
            const title = document.getElementById('appConfirmTitle');
            const message = document.getElementById('appConfirmMessage');
            const confirmButton = document.getElementById('appConfirmButton');
            let pending = null;

            document.addEventListener('submit', function(event) {
                const form = event.target;
                if (!(form instanceof HTMLFormElement)) return;

                if (form.dataset.confirm && form.dataset.confirmed !== 'true') {
                    event.preventDefault();
                    pending = { form, submitter: event.submitter };
                    title.textContent = form.dataset.confirmTitle || 'Konfirmasi tindakan';
                    message.textContent = form.dataset.confirm;
                    confirmButton.textContent = form.dataset.confirmButton || 'Lanjutkan';
                    modal.show();
                    return;
                }

                if (!event.defaultPrevented && form.method.toLowerCase() !== 'get') {
                    window.appSubmit.start(event.submitter || form.querySelector('[type="submit"]'));
                }
            });

            confirmButton.addEventListener('click', function() {
                if (!pending) return;

                const current = pending;
                pending = null;
                current.form.dataset.confirmed = 'true';
                modal.hide();
                current.form.requestSubmit(current.submitter || undefined);
                delete current.form.dataset.confirmed;
            });

            modalElement.addEventListener('hidden.bs.modal', function() {
                pending = null;
            });

            window.addEventListener('pageshow', function() {
                document.querySelectorAll('[data-submit-loading="true"]').forEach(window.appSubmit.stop);
            });

            const firstError = @json($errors->first() ?: session('error'));
            const warning = @json(session('warning'));
            const success = @json(session('success'));
            if (firstError) window.appToast('error', firstError);
            else if (warning) window.appToast('warning', warning);
            else if (success) window.appToast('success', success);
        })();
    </script>

    {{--
        Tidak lagi dimuat (milik template Modernize, sudah tidak ada markup-nya):
        app.min.js, app.horizontal.init.js, sidebarmenu.js, custom.js, dashboard.js,
        simplebar, toastr-init.
    --}}

    <script>
        /*
         * select2 dipasang sendiri, menggantikan dist/js/forms/select2.init.js
         * bawaan template — berkas itu isinya contoh untuk id yang tidak ada di
         * aplikasi ini (#select2-with-icons, #select2-language, dst) berikut
         * pemanggilan AJAX ke endpoint demo.
         *
         * dropdownParent penting: banyak select berada di dalam panel geser atau
         * modal yang memakai position:fixed + transform. Tanpa itu, dropdown
         * menempel ke <body> dan muncul terlepas dari kotaknya atau terpotong.
         */
        /*
         * Modal yang ditunda: isinya disimpan di <template> dan baru dipasang ke
         * DOM saat tombolnya diklik. Dipakai halaman Line (riwayat abnormality)
         * dan Dashboard (kartu bahan meeting pagi), jadi tinggal di layout —
         * bukan disalin di dua halaman.
         */
        window.pastikanModal = function(modalId) {
            var tpl = document.querySelector('template.modal-tunda[data-modal-id="' + modalId + '"]');
            if (!tpl) return; // sudah dipasang sebelumnya

            // disisipkan di posisi aslinya, bukan dipindah ke body, supaya tidak
            // ada aturan CSS yang bergantung pada induknya ikut berubah
            tpl.parentNode.insertBefore(tpl.content, tpl);
            tpl.remove();
        };

        window.openBsModal = function(modalId) {
            var el = document.getElementById(modalId);
            if (!el) return;
            bootstrap.Modal.getOrCreateInstance(el).show();
        };

        window.pasangSelect2 = function(lingkup) {
            if (!window.jQuery || !jQuery.fn.select2) return;

            jQuery(lingkup || document).find('select').addBack('select').each(function() {
                if (this.closest('#trialContext, #operationalNotch')) return;
                var $el = jQuery(this);
                if ($el.hasClass('select2-hidden-accessible') && $el.data('select2')) return;

                // Repeater dapat menyalin markup Select2 tanpa instance-nya.
                // Bersihkan jejak salinan itu sebelum dipasang kembali.
                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.next('.select2-container').remove();
                    $el.removeClass('select2-hidden-accessible')
                        .removeAttr('data-select2-id aria-hidden tabindex');
                    $el.find('[data-select2-id]').removeAttr('data-select2-id');
                }

                /*
                 * .line-lompat ikut di sini karena #app memakai zoom: 0.9.
                 * Dropdown yang menempel ke <body> berada DI LUAR zoom itu, jadi
                 * lebarnya dihitung 11% lebih besar dari kotaknya sendiri dan
                 * terlihat tidak sejajar. Ditempelkan ke pembungkus di dalam #app,
                 * ukurannya ikut.
                 */
                var $wadah = $el.closest('.drawer, .modal-content, .line-lompat, .history-filterbar, .attendance-history-select');
                var kosong = $el.find('option[value=""]').first();
                var tersembunyi = $el.is('[hidden]') || this.style.display === 'none';

                $el.select2({
                    width: '100%',
                    placeholder: $el.data('placeholder') || kosong.text() || 'Pilih...',
                    allowClear: !$el.prop('multiple') && kosong.length > 0,
                    dropdownParent: $wadah.length ? $wadah : jQuery(document.body)
                });

                if (tersembunyi) $el.next('.select2-container').hide();
            });
        };

        jQuery(function() {
            window.pasangSelect2();

            new MutationObserver(function(perubahan) {
                perubahan.forEach(function(item) {
                    item.addedNodes.forEach(function(node) {
                        if (node.nodeType === Node.ELEMENT_NODE) window.pasangSelect2(node);
                    });
                });
            }).observe(document.getElementById('app'), { childList: true, subtree: true });
        });
    </script>

    <script>
        (function() {
            var app = document.getElementById('app');
            var root = document.documentElement;

            /* --- Sidebar --- */
            var mobileSidebar = document.getElementById('sidebarToggle');
            var modeSidebar = document.getElementById('sidebarModeToggle');
            var desktopSidebar = matchMedia('(min-width: 1024px)');
            var nav = document.querySelector('.app-nav');
            var navPill = nav.querySelector('.app-nav-pill');
            var kurangiGerak = matchMedia('(prefers-reduced-motion: reduce)');
            var railCloseTimer;

            function sidebarRingkas() {
                return desktopSidebar.matches && root.getAttribute('data-sidebar') === 'ikon';
            }

            function posisikanNavPill(link, bergerak) {
                if (!link || sidebarRingkas() || !link.getClientRects().length) {
                    nav.classList.remove('has-nav-pill');
                    navPill.classList.remove('is-visible');
                    return;
                }

                var navRect = nav.getBoundingClientRect();
                var linkRect = link.getBoundingClientRect();
                var skalaX = navRect.width / nav.offsetWidth || 1;
                var skalaY = navRect.height / nav.offsetHeight || 1;

                navPill.classList.toggle('no-motion', !bergerak);
                navPill.style.width = linkRect.width / skalaX + 'px';
                navPill.style.height = linkRect.height / skalaY + 'px';
                navPill.style.transform = 'translate3d(' +
                    ((linkRect.left - navRect.left) / skalaX + nav.scrollLeft) + 'px,' +
                    ((linkRect.top - navRect.top) / skalaY + nav.scrollTop) + 'px,0)';
                nav.classList.add('has-nav-pill');
                navPill.classList.add('is-visible');

                if (!bergerak) requestAnimationFrame(function() {
                    navPill.classList.remove('no-motion');
                });
            }

            function segarkanNavPill() {
                posisikanNavPill(nav.querySelector('.app-nav-link.active'), false);
            }

            function pasangMenuMobile(terbuka) {
                app.classList.toggle('is-open', terbuka);
                mobileSidebar.setAttribute('aria-expanded', String(terbuka));
                mobileSidebar.setAttribute('aria-label', terbuka ? 'Tutup menu navigasi' : 'Buka menu navigasi');
                mobileSidebar.querySelector('i').className = 'ti ' + (terbuka ? 'ti-x' : 'ti-menu-2');
            }

            function tutupRail() {
                clearTimeout(railCloseTimer);
                document.querySelectorAll('.app-nav-section.is-rail-open').forEach(function(section) {
                    section.classList.remove('is-rail-open');
                    var sub = section.querySelector('.app-nav-sub');
                    sub.hidden = section.dataset.railWasHidden === 'true';
                    delete section.dataset.railWasHidden;
                    section.querySelector('.app-nav-group').setAttribute('aria-expanded', String(!sidebarRingkas() && !sub.hidden));
                });
            }

            function bukaRail(section) {
                if (!sidebarRingkas()) return;
                clearTimeout(railCloseTimer);
                if (section.classList.contains('is-rail-open')) return;
                tutupRail();
                var sub = section.querySelector('.app-nav-sub');
                section.dataset.railWasHidden = String(sub.hidden);
                sub.hidden = false;
                section.classList.add('is-rail-open');
                section.querySelector('.app-nav-group').setAttribute('aria-expanded', 'true');
            }

            function pasangModeSidebar(mode) {
                var ringkas = mode === 'ikon';
                tutupRail();
                root.setAttribute('data-sidebar', ringkas ? 'ikon' : 'penuh');
                localStorage.setItem('sidebar_mode', ringkas ? 'ikon' : 'penuh');
                modeSidebar.setAttribute('aria-expanded', String(!ringkas));
                modeSidebar.setAttribute('aria-label', ringkas ? 'Buka sidebar' : 'Minimalkan sidebar');
                modeSidebar.setAttribute('title', ringkas ? 'Buka sidebar' : 'Minimalkan sidebar');
                modeSidebar.querySelector('i').className = 'ti ' +
                    (ringkas ? 'ti-layout-sidebar-left-expand' : 'ti-layout-sidebar-left-collapse');
                document.querySelectorAll('.app-nav-section').forEach(function(section) {
                    section.classList.remove('is-rail-open');
                    var sub = section.querySelector('.app-nav-sub');
                    section.querySelector('.app-nav-group').setAttribute('aria-expanded', ringkas ? 'false' : String(!sub.hidden));
                });
                requestAnimationFrame(segarkanNavPill);
            }

            pasangModeSidebar(root.getAttribute('data-sidebar') || 'penuh');
            pasangMenuMobile(false);
            mobileSidebar.onclick = function() { pasangMenuMobile(!app.classList.contains('is-open')); };
            modeSidebar.onclick = function() {
                modeSidebar.blur();
                pasangModeSidebar(root.getAttribute('data-sidebar') === 'ikon' ? 'penuh' : 'ikon');
            };
            document.getElementById('sidebarBackdrop').onclick = function() { pasangMenuMobile(false); };

            // Grup menu. aria-expanded jadi sumber kebenaran: chevron ikut
            // berputar lewat CSS, jadi tidak ada dua tempat yang dijaga sama.
            document.querySelectorAll('.app-nav-group').forEach(function(g) {
                g.onclick = function() {
                    var section = g.closest('.app-nav-section');
                    if (sidebarRingkas()) {
                        bukaRail(section);
                        return;
                    }
                    var buka = g.getAttribute('aria-expanded') === 'true';
                    g.setAttribute('aria-expanded', String(!buka));
                    document.getElementById(g.dataset.group).hidden = buka;
                    requestAnimationFrame(segarkanNavPill);
                };
            });

            nav.addEventListener('click', function(e) {
                var link = e.target.closest('a.app-nav-link[href]');
                var aktif = nav.querySelector('.app-nav-link.active');
                if (link && document.body.hasAttribute('data-trial-account') && window.parent.trialHost) {
                    e.preventDefault();
                    posisikanNavPill(link, !kurangiGerak.matches);
                    setTimeout(function() { window.parent.trialHost.navigate(link.href); }, kurangiGerak.matches || sidebarRingkas() ? 0 : 260);
                    return;
                }
                if (!link || !aktif || link === aktif || sidebarRingkas() || kurangiGerak.matches ||
                    e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ||
                    link.origin !== location.origin || (link.target && link.target !== '_self') ||
                    !nav.classList.contains('has-nav-pill')) return;

                e.preventDefault();
                aktif.classList.add('is-leaving-active');
                link.classList.add('is-pending-active');
                posisikanNavPill(link, true);
                setTimeout(function() { location.assign(link.href); }, 260);
            });

            document.querySelectorAll('.app-nav-section').forEach(function(section) {
                section.addEventListener('pointerenter', function(e) {
                    if (e.pointerType !== 'touch') bukaRail(section);
                });
                section.addEventListener('pointerleave', function(e) {
                    if (e.pointerType === 'touch' || !sidebarRingkas() || !section.classList.contains('is-rail-open')) return;
                    clearTimeout(railCloseTimer);
                    railCloseTimer = setTimeout(function() {
                        if (!section.matches(':hover') && !section.querySelector(':focus-visible')) tutupRail();
                    }, 240);
                });
                section.querySelector('.app-nav-group').addEventListener('focus', function() { bukaRail(section); });
                section.addEventListener('focusout', function(e) {
                    if (sidebarRingkas() && !section.contains(e.relatedTarget)) tutupRail();
                });
            });

            document.addEventListener('click', function(e) {
                if (!e.target.closest('.app-nav-section')) tutupRail();
            });
            document.addEventListener('keydown', function(e) {
                if (e.key !== 'Escape') return;
                tutupRail();
                pasangMenuMobile(false);
            });
            desktopSidebar.addEventListener('change', function() {
                pasangMenuMobile(false);
                tutupRail();
                requestAnimationFrame(segarkanNavPill);
            });
            window.addEventListener('resize', segarkanNavPill);

            /* --- Tema --- */
            var tombolTema = document.getElementById('themeToggle');

            function pasangTema(t) {
                root.setAttribute('data-theme', t);
                localStorage.setItem('tema', t);
                tombolTema.querySelector('i').className = 'ti ' + (t === 'dark' ? 'ti-sun' : 'ti-moon');
            }
            pasangTema(root.getAttribute('data-theme') || 'light');
            tombolTema.onclick = function() {
                pasangTema(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
            };

            /* --- Layar penuh --- */
            /*
             * Papan andon di TV: yang dipandangi sepanjang shift harus muat
             * dalam satu layar tanpa digulir.
             *
             * Yang diukur hanya sampai ujung bawah .panel — itu "layar pertama".
             * Apa pun di bawahnya (bahan meeting pagi) sengaja TIDAK ikut
             * dihitung: tetap bisa digulir saat rapat pagi, tapi keberadaannya
             * tidak membuat papan andonnya ikut mengecil.
             */
            var isiUtama = document.querySelector('.app-content');
            var batasLayarPertama = isiUtama && isiUtama.querySelector('.panel');
            var kartuBawahLipatan = isiUtama && isiUtama.querySelector('.meeting-card');

            function paskanLayarPenuh() {
                if (!isiUtama || !batasLayarPertama) return;
                if (kartuBawahLipatan) kartuBawahLipatan.style.removeProperty('margin-top');
                if (!app.classList.contains('is-fullscreen')) {
                    isiUtama.style.removeProperty('--fs-skala');
                    return;
                }
                isiUtama.style.setProperty('--fs-skala', '1');

                var kotakIsi = isiUtama.getBoundingClientRect();
                var anak = isiUtama.firstElementChild;
                // jarak atas dipakai ulang sebagai jarak bawah; diukur dari rect
                // supaya satuannya sama-sama piksel tampilan, bukan CSS px
                var bantalan = anak ? anak.getBoundingClientRect().top - kotakIsi.top : 0;
                var tinggi = batasLayarPertama.getBoundingClientRect().bottom - kotakIsi.top + bantalan;
                if (tinggi <= 0) return;

                // dikurangi 4px dan dibulatkan ke BAWAH: zoom membulatkan ukuran
                // ke piksel perangkat, dan sisa 1-2px sudah cukup untuk
                // memunculkan batang gulir di layar pertama
                var skala = Math.min(1, (window.innerHeight - 4) / tinggi);
                isiUtama.style.setProperty('--fs-skala', (Math.floor(skala * 1000) / 1000).toString());

                if (!kartuBawahLipatan) return;
                // Didorong supaya mulai TEPAT di bawah lipatan: layar pertama
                // berisi papan andon saja, kartunya didapat dengan menggulir.
                // Diukur ulang karena ukurannya baru berubah oleh skala di atas.
                var kotakBatas = batasLayarPertama.getBoundingClientRect();
                // rect = piksel tampilan, offsetHeight = CSS px; rasionya zoom
                // yang sedang berlaku (0.9 dari #app dikali skala di atas)
                var zoomBerlaku = kotakBatas.height / batasLayarPertama.offsetHeight || 1;
                var sisa = window.innerHeight - kotakBatas.bottom;
                if (sisa > 0) {
                    kartuBawahLipatan.style.marginTop = Math.round(sisa / zoomBerlaku) + 'px';
                }
            }

            window.addEventListener('resize', paskanLayarPenuh);

            function pasangStatusLayarPenuh(aktif) {
                var berubah = app.classList.contains('is-fullscreen') !== aktif;
                app.classList.toggle('is-fullscreen', aktif);
                root.toggleAttribute('data-app-fullscreen', aktif);
                if (berubah) document.dispatchEvent(new CustomEvent('henkaten:fullscreenchange'));
                document.querySelectorAll('[data-fs]').forEach(function(tombol) {
                    tombol.setAttribute('aria-pressed', String(aktif));
                    tombol.innerHTML = '<i class="ti ' + (aktif ? 'ti-minimize' : 'ti-maximize') + '"></i> ' +
                        (aktif ? 'Keluar layar penuh' : 'Layar penuh');
                });
                // tunggu layout memakai aturan .is-fullscreen dulu, baru diukur
                requestAnimationFrame(paskanLayarPenuh);
            }
            function keluarLayarPenuh() {
                pasangStatusLayarPenuh(false);
                if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen();
            }
            document.addEventListener('click', function(e) {
                if (!e.target.closest('[data-fs]')) return;
                if (app.classList.contains('is-fullscreen')) return keluarLayarPenuh();
                pasangStatusLayarPenuh(true);
                // Boleh gagal (izin ditolak / di dalam iframe); tampilannya
                // tetap menjadi layar penuh.
                if (root.requestFullscreen) root.requestFullscreen().catch(function() {});
            });
            document.addEventListener('fullscreenchange', function() {
                if (!document.fullscreenElement) pasangStatusLayarPenuh(false);
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') keluarLayarPenuh();
            });

            /* --- Carousel: berjalan sendiri, berhenti saat disentuh --- */
            window.pasangCarousel = function(root) {
                (root || document).querySelectorAll('.carousel').forEach(function(car) {
                    if (car.dataset.carouselReady) return;
                    car.dataset.carouselReady = 'true';
                    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                    var tahan = false;
                    ['pointerenter', 'pointerdown', 'focusin'].forEach(function(ev) {
                        car.addEventListener(ev, function() {
                            tahan = true;
                        });
                    });
                    ['pointerleave', 'focusout'].forEach(function(ev) {
                        car.addEventListener(ev, function() {
                            tahan = false;
                        });
                    });
                    car._carouselTimer = setInterval(function() {
                        if (tahan || !car.offsetParent) return;
                        var sisa = car.scrollWidth - car.clientWidth;
                        var kartu = car.firstElementChild;
                        if (!kartu || sisa <= 0) return;
                        var langkah = kartu.getBoundingClientRect().width + 16;
                        car.scrollTo({
                            left: car.scrollLeft >= sisa - 4 ? 0 : car.scrollLeft + langkah,
                            behavior: 'smooth'
                        });
                    }, 3500);
                });
            };
            window.pasangCarousel(document);
            document.addEventListener('click', function(e) {
                var b = e.target.closest('[data-car]');
                if (!b) return;
                var car = b.closest('section, .card, .panel, body').querySelector('.carousel');
                if (car) car.scrollBy({
                    left: +b.dataset.car * car.clientWidth * 0.8,
                    behavior: 'smooth'
                });
            });
        })();

        /*
         * Tautan menu diarahkan ke origin yang sedang dipilih.
         * Dipertahankan dari layout lama — id="*-link" di nav.blade.php ada
         * khusus untuk ini.
         */
        $(document).ready(function() {
            if (document.body.hasAttribute('data-trial-account')) return;
            var storedOriginId = localStorage.getItem('origin_id');
            var allowedOrigins = @json(auth()->user()?->activeOriginIds() ?? []);
            var activeOriginId = document.body.dataset.activeOrigin;
            if (activeOriginId && allowedOrigins.includes(activeOriginId)) {
                storedOriginId = activeOriginId;
                localStorage.setItem('origin_id', activeOriginId);
            }
            if (storedOriginId && !allowedOrigins.includes(storedOriginId)) {
                localStorage.removeItem('origin_id');
                document.cookie = 'origin=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;';
                storedOriginId = null;
            }
            if (storedOriginId) {
                // Server tidak bisa membaca localStorage. Tanpa cookie ini,
                // halaman yang tidak mengirim $origin tidak tahu plant mana yang
                // sedang dipilih.
                document.cookie = 'origin=' + storedOriginId + ';path=/;max-age=' + (60 * 60 * 24 * 30) + ';SameSite=Lax';

                $('#dashboard-link').attr('href', '/dashboard/' + storedOriginId);
                $('#lineDashboard-link').attr('href', '/lineDashboard/' + storedOriginId);
                $('#employee-link').attr('href', '/employee/' + storedOriginId);
                $('#employee-master-link').attr('href', '/employee/' + storedOriginId);
                $('#active-employee-link').attr('href', '/employee/active/' + storedOriginId);
                $('#attendance-link').attr('href', '/attendance/' + storedOriginId);
                $('#history-link').attr('href', '/history/' + storedOriginId);
                $('.history-link').attr('href', '/history/' + storedOriginId);
                $('#planning-link').attr('href', '/employee/planning/' + storedOriginId);
                $('.planning-link').attr('href', '/employee/planning/' + storedOriginId);
                $('#skill-link').attr('href', '/skill/' + storedOriginId);
                $('#skillMinimum-link').attr('href', '/skill/minimum/' + storedOriginId);
                $('#addLine-link').attr('href', '/lines/' + storedOriginId);
                $('#machines-link').attr('href', '/machines/' + storedOriginId);
                $('#henkatenManagement-link').attr('href', '/henkatenManagement/' + storedOriginId);
                $('#safety-theme-link').attr('href', '/safetyThemeHistory/' + storedOriginId);
                $('#report-link').attr('href', '/dashboard/report/' + storedOriginId);
                $('#skillMatrix-link').attr('href', '/skillMatrix/' + storedOriginId);
                $('#standard-link').attr('href', '/standard/' + storedOriginId);
                $('#opl-link').attr('href', '/opl/' + storedOriginId);
                $('#settings-link').attr('href', '/settings/' + storedOriginId);
            }

            $('#logout').on('click', function() {
                localStorage.removeItem('origin_id');
                document.cookie = "origin=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;";
            });

            $(".daterange").daterangepicker();
            $(".datetime").daterangepicker({
                timePicker: true,
                timePickerIncrement: 30,
                locale: {
                    format: 'MM/DD/YYYY h:mm A'
                }
            });

            /*
             * Pemilih rentang tanggal pada modal henkaten.
             *
             * Pemasangannya ikut hilang waktu layout dirombak — hanya layout lama
             * yang memasangnya. Akibatnya kolom planned/unplanned jadi kotak teks
             * biasa, terkirim kosong, dan storeHenkaten gagal di
             * Carbon::createFromFormat.
             *
             * Formatnya WAJIB m/d/Y (bawaan daterangepicker) karena controller
             * membacanya dengan format itu.
             *
             * parentEl menunjuk ke modalnya: tanpa itu kalender menempel ke <body>
             * dan muncul di belakang modal.
             */
            $('.buttonClass').each(function() {
                var $kotak = $(this);
                var $modal = $kotak.closest('.modal');
                $kotak.daterangepicker({
                    // 'auto', bukan 'up' seperti layout lama: kolom ini berada di
                    // bagian atas modal, dan 'up' membuat kalendernya terpotong
                    // di luar layar
                    drops: 'auto',
                    buttonClasses: 'btn',
                    // memakai kelas tombol aplikasi ini, bukan btn-info/btn-danger
                    // bawaan contoh: biru dan merah tidak ada dalam palet temanya
                    applyClass: 'btn-primary',
                    cancelClass: 'btn-light',
                    minDate: moment().startOf('day'),
                    parentEl: $modal.length ? $modal : 'body'
                });
            });

            // Dua rentang tanggal saling meniadakan: mengisi salah satu
            // menonaktifkan yang lain. Dipertahankan dari layout lama.
            $(document).on('cancel.daterangepicker', '.buttonClass', function() {
                $(this).val('').trigger('change');
            });
        });

        /*
         * Muat ulang halaman tepat di pergantian shift (14:16, 22:16, 06:00),
         * supaya layar yang ditinggal menyala semalaman tidak menampilkan data
         * shift sebelumnya. Dipertahankan dari layout lama.
         */
        (function() {
            function sisaWaktu(jam, menit) {
                var sekarang = new Date();
                var target = new Date();
                target.setHours(jam, menit, 0, 0);
                if (target - sekarang <= 0) target.setDate(target.getDate() + 1);
                return target - sekarang;
            }

            var waktuGanti = [
                [14, 16],
                [22, 16],
                [6, 0]
            ];
            var terdekat = Math.min.apply(null, waktuGanti.map(function(w) {
                return sisaWaktu(w[0], w[1]);
            }));

            setTimeout(function() {
                location.reload(true);
            }, terdekat);
        })();
    </script>

    @include('layouts.partials.attachment-preview')
    <script src="{{ asset('js/henkaten-drafts.js') }}?v={{ filemtime(public_path('js/henkaten-drafts.js')) }}"></script>
    <script src="{{ asset('js/attachment-preview.js') }}?v={{ filemtime(public_path('js/attachment-preview.js')) }}"></script>
    @if (auth()->user()?->canInspectWhatsApp())
        <script src="{{ asset('js/whatsapp-delivery-status.js') }}?v={{ filemtime(public_path('js/whatsapp-delivery-status.js')) }}"></script>
    @endif
    @isset($operationalNotch)
        <script src="{{ asset('js/operational-notch.js') }}?v={{ filemtime(public_path('js/operational-notch.js')) }}"></script>
    @endisset
    @stack('scripts')
</body>

</html>
