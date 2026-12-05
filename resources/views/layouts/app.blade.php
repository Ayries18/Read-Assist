<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
@include('partials.seo', ['seo' => $seo ?? []])
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/favicon.png">
    <link rel="manifest" href="/manifest.json">
    <link rel="preconnect" href="https://images.pexels.com" crossorigin>
    @stack('head')
    <script>
        // Tema (Terang/Gelap/System) + dominasi kontras tinggi — dijalankan sebelum paint
        (function () {
            try {
                var highContrast = localStorage.getItem('acc_contrast') === 'true';
                var theme = localStorage.getItem('read_assist_theme') || 'system';
                var isDark = false;
                if (theme === 'dark') {
                    isDark = true;
                } else if (theme === 'system') {
                    isDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                }
                // Mode kontras tinggi MENDOMINASI: jangan terapkan gelap saat aktif
                if (isDark && !highContrast) {
                    document.documentElement.classList.add('dark-mode');
                    document.documentElement.setAttribute('data-theme', 'dark');
                }
            } catch (e) {}
        })();
        window.__readAssistTheme = (function () {
            try { return localStorage.getItem('read_assist_theme') || 'system'; } catch (e) { return 'system'; }
        })();
    </script>
    <script>
        // Reveal-on-scroll: class `.ra-js` diaktifkan SEBELUM paint pertama
        // supaya elemen tidak berkedip (flash) lalu menghilang. Tanpa class ini
        // konten tetap tampil normal — penting untuk SEO dan pengguna yang
        // mematikan JavaScript.
        (function () {
            try {
                if (!('IntersectionObserver' in window)) return;
                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                document.documentElement.classList.add('ra-js');
                // Jaring pengaman: bila bundel JS gagal dimuat, semua konten
                // tetap dibuka maksimal 4 detik setelah halaman selesai dimuat.
                window.setTimeout(function () {
                    var n = document.querySelectorAll('[data-ra-reveal]:not(.is-revealed)');
                    for (var i = 0; i < n.length; i++) n[i].classList.add('is-revealed');
                }, 4000);
            } catch (e) {}
        })();
    </script>
    <script>
        // Pemilih suara Bahasa Indonesia (default: perempuan jika tersedia).
        // Dipakai pemutar buku, mini player, dan Suara Pendamping agar suara
        // tidak berbeda-beda antar perangkat.
        (function () {
            const PREF_KEY = 'read_assist_tts_voice';
            const FEMALE_HINTS = [
                'female', 'perempuan', 'wanita', 'putri', 'sari', 'ayu', 'dewi',
                'gadis', 'damayanti', 'nadia', 'sinta', 'wulan', 'citra', 'maya',
                'laras', 'gita', 'google indonesia', 'google bahasa indonesia',
                'indonesian female', 'aria', 'zira', 'jenny', 'samantha',
                'victoria', 'fiona', 'serena'
            ];
            const MALE_HINTS = [
                'male', 'laki', 'andika', 'ardi', 'rizky', 'dimas', 'budi',
                'agung', 'arif', 'david', 'mark', 'fred', 'alex'
            ];

            function get() {
                try { return localStorage.getItem(PREF_KEY) || ''; } catch (e) { return ''; }
            }

            function set(uri) {
                try {
                    if (uri) localStorage.setItem(PREF_KEY, uri);
                    else localStorage.removeItem(PREF_KEY);
                } catch (e) {}
                // Hentikan ucapan berjalan supaya kalimat berikutnya memakai voice baru.
                if ('speechSynthesis' in window) window.speechSynthesis.cancel();
            }

            function isIndonesian(voice) {
                return !!voice && /^id(?:[-_]|$)/i.test(voice.lang || '');
            }

            function isFemale(voice) {
                if (!voice) return false;
                if (voice.gender) return String(voice.gender).toLowerCase() === 'female';
                const haystack = `${voice.name || ''} ${voice.voiceURI || ''}`.toLowerCase();
                if (MALE_HINTS.some((hint) => haystack.includes(hint))) return false;
                return FEMALE_HINTS.some((hint) => haystack.includes(hint));
            }

            function available() {
                if (!('speechSynthesis' in window)) return [];
                return (window.speechSynthesis.getVoices() || []).filter(isIndonesian);
            }

            function voiceId(voice) {
                return voice ? (voice.voiceURI || voice.name || '') : '';
            }

            function bestFemale() {
                return available().find(isFemale) || null;
            }

            // Muat daftar voice sedini mungkin. Di Chrome/Edge daftar voice
            // (terutama voice online seperti "Google Bahasa Indonesia") bisa
            // baru muncul setelah event voiceschanged.
            function prime() {
                if (!('speechSynthesis' in window)) return;
                try { window.speechSynthesis.getVoices(); } catch (e) {}
            }

            // Buang preferensi lama yang laki-laki supaya suara kembali perempuan
            // tanpa pengguna harus memilih ulang.
            function sanitizeSaved() {
                const saved = get();
                if (!saved) return;
                const voices = available();
                if (!voices.length) return;
                const match = voices.find((voice) => voiceId(voice) === saved);
                if (!match || !isFemale(match)) {
                    try { localStorage.removeItem(PREF_KEY); } catch (e) {}
                }
            }

            function pick() {
                const voices = available();
                if (!voices.length) return null;

                sanitizeSaved();

                const saved = get();
                if (saved) {
                    const match = voices.find((voice) => voiceId(voice) === saved);
                    if (match && isFemale(match)) return match;
                }

                // Selalu utamakan voice perempuan. Voice laki-laki hanya dipakai
                // kalau perangkat benar-benar tidak punya voice perempuan id-ID.
                return bestFemale() || voices.find((voice) => {
                    const haystack = `${voice.name || ''} ${voice.voiceURI || ''}`.toLowerCase();
                    return !MALE_HINTS.some((hint) => haystack.includes(hint));
                }) || null;
            }

            // Jalankan callback setelah daftar voice siap (maks. 2 detik),
            // sehingga kalimat pertama tidak jatuh ke voice bawaan yang laki-laki.
            function whenReady(callback, timeoutMs) {
                if (available().length) {
                    callback(pick());
                    return;
                }
                let done = false;
                const finish = function () {
                    if (done) return;
                    done = true;
                    callback(pick());
                };
                window.addEventListener('readassist:voiceschanged', finish, { once: true });
                window.setTimeout(finish, timeoutMs || 2000);
            }

            function describe(voice) {
                if (!voice) return 'Tidak tersedia';
                const gender = isFemale(voice) ? ' · Perempuan' : '';
                return `${voice.name || voice.voiceURI || 'Voice'} (${voice.lang || 'id'})${gender}`;
            }

            function notify() {
                prime();
                sanitizeSaved();
                window.dispatchEvent(new Event('readassist:voiceschanged'));
            }

            window.ReadAssistVoice = {
                PREF_KEY: PREF_KEY,
                get: get,
                set: set,
                clear: function () { set(''); },
                isIndonesian: isIndonesian,
                isFemale: isFemale,
                available: available,
                bestFemale: bestFemale,
                pick: pick,
                whenReady: whenReady,
                describe: describe,
                prime: prime,
                refresh: notify
            };

            prime();
            sanitizeSaved();

            if ('speechSynthesis' in window) {
                if (typeof window.speechSynthesis.addEventListener === 'function') {
                    window.speechSynthesis.addEventListener('voiceschanged', notify);
                } else if ('onvoiceschanged' in window.speechSynthesis) {
                    window.speechSynthesis.onvoiceschanged = notify;
                }
            }
            window.addEventListener('load', prime);
        })();
    </script>
    @php
        $hasBuild = file_exists(public_path('build/manifest.json'));
        $hasHot = file_exists(public_path('hot'));
        // Manifest dibaca sekali lalu di-cache. Cache key memakai hash isi
        // manifest, jadi setiap `npm run build` otomatis memakai entri baru
        // tanpa perlu cache:clear. Key statis pernah membuat halaman menunjuk
        // ke nama aset lama yang sudah tidak ada (CSS 404, tampilan rusak).
        $manifestPath = public_path('build/manifest.json');
        $manifest = $hasBuild
            ? (\Illuminate\Support\Facades\Cache::rememberForever(
                'build_manifest_'.(md5_file($manifestPath) ?: 'static'),
                fn () => json_decode((string) file_get_contents($manifestPath), true) ?: []
            ))
            : [];
        $isMobile = (bool) preg_match('/(android|iphone|ipad|mobile|phone)/i', request()->header('User-Agent', ''));
        
        // If accessed externally (not via localhost/127.0.0.1) or from a mobile device,
        // we bypass the local Vite HMR server and directly load the compiled assets from the build directory.
        $isLocalHost = in_array(request()->getHost(), ['localhost', '127.0.0.1', '::1'], true);
        $useBuild = $hasBuild && (!$hasHot || !$isLocalHost || $isMobile);

        // Hash aset dibaca dari manifest. Fallback hash lama DIHAPUS: kalau
        // manifest gagal dibaca, hash yang dipatok di sini pasti sudah basi dan
        // hanya menghasilkan request 404 yang sia-sia.
        $cssEntry = $manifest['resources/css/app.css']['file'] ?? null;
        $jsEntry = $manifest['resources/js/app.js']['file'] ?? null;

        // Jangan pernah membuat request Vite untuk bundle yang isinya nol byte.
        // resources/js/app.js masih kosong, sehingga emit tag <script> hanya
        // menambah satu request yang selalu 0 byte.
        $jsPath = $jsEntry ? public_path('build/'.$jsEntry) : null;
        $jsHasContent = $jsPath !== null && is_file($jsPath) && filesize($jsPath) > 0;
    @endphp
    @if ($useBuild)
        @if ($cssEntry)
            <link rel="stylesheet" href="{{ asset('build/'.$cssEntry) }}">
        @endif
        @if ($jsHasContent)
            <script type="module" src="{{ asset('build/'.$jsEntry) }}"></script>
        @endif
    @elseif ($hasHot)
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        {{-- Neither build/manifest.json nor public/hot exists. @vite MUST NOT be
             called here: it throws ViteManifestNotFoundException, which turns every
             page into HTTP 500. A slightly unstyled page is far better than a dead
             site, so degrade quietly and fix it at the deploy step with
             `npm ci && npm run build`. --}}
    @endif
</head>
<body>
    <a href="#main-content" class="skip-link">Lewati ke konten utama</a>
    <nav aria-label="Navigasi utama" class="navbar sticky top-0 z-[1000] min-h-[72px] h-[72px] px-6 lg:px-8 bg-white/95 dark:bg-[#121212]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.08] shadow-sm flex items-center justify-between">
        <div class="navbar-start flex shrink-0 items-center gap-4">
            <!-- Hamburger Button (Visible on both Desktop and Mobile) -->
            <button class="nav-icon-btn shrink-0" id="mobile-drawer-trigger" onclick="toggleMobileDrawer()" title="Menu Navigasi" aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="mobile-drawer">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <a href="/" class="logo-navbar flex shrink-0 items-center no-underline transition-all duration-200 ease-out hover:scale-[1.02] active:scale-95" aria-label="Beranda Read-Assist">
                <img
                    src="{{ asset('logo-horizontal.svg') }}"
                    alt="ReadAssist Logo"
                    class="h-10 max-w-[150px] w-auto shrink-0 object-contain"
                    width="180"
                    height="40"
                    loading="eager"
                    decoding="async"
                >
            </a>
        </div>

        @if (!$isMobile)
        <div class="navbar-center hidden min-w-0 flex-1 items-center justify-center overflow-hidden xl:flex">
            <ul class="menu menu-horizontal flex flex-nowrap items-center gap-1 whitespace-nowrap p-0 lg:gap-2">
                <li>
                    <a href="/" class="nav-btn {{ request()->is('/') ? 'active' : '' }}" aria-current="{{ request()->is('/') ? 'page' : '' }}">
                        <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/></svg>
                        <span class="nav-btn-text">Beranda</span>
                    </a>
                </li>
                <li>
                    <a href="/katalog-audio" class="nav-btn {{ request()->is('katalog-audio') ? 'active' : '' }}" aria-current="{{ request()->is('katalog-audio') ? 'page' : '' }}">
                        <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
                        <span class="nav-btn-text">Katalog Buku</span>
                    </a>
                </li>
                @if (session('auth_role') === 'admin')
                    <li>
                        <a href="/katalog-audio/tambah" class="nav-btn {{ request()->is('katalog-audio/tambah') ? 'active' : '' }}" aria-current="{{ request()->is('katalog-audio/tambah') ? 'page' : '' }}">
                            <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                            <span class="nav-btn-text">Tambah Buku</span>
                        </a>
                    </li>
                    <li>
                        <a href="/admin/dashboard" class="nav-btn {{ request()->is('admin/dashboard') ? 'active' : '' }}" aria-current="{{ request()->is('admin/dashboard') ? 'page' : '' }}">
                            <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z"/></svg>
                            <span class="nav-btn-text">Dashboard Admin</span>
                        </a>
                    </li>
                @elseif (session('auth_role') === 'user')
                    <li>
                        <a href="/user/tambah-buku" class="nav-btn {{ request()->is('user/tambah-buku') ? 'active' : '' }}" aria-current="{{ request()->is('user/tambah-buku') ? 'page' : '' }}">
                            <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                            <span class="nav-btn-text">Tambah Buku Saya</span>
                        </a>
                    </li>
                    <li>
                        <a href="/user/dashboard" class="nav-btn {{ request()->is('user/dashboard') ? 'active' : '' }}" aria-current="{{ request()->is('user/dashboard') ? 'page' : '' }}">
                            <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z"/></svg>
                            <span class="nav-btn-text">Dashboard User</span>
                        </a>
                    </li>
                @endif
                <li>
                    <a href="/read-assist" class="nav-btn {{ request()->is('read-assist') || request()->is('read-assist*') ? 'active' : '' }}" aria-current="{{ request()->is('read-assist') || request()->is('read-assist*') ? 'page' : '' }}">
                        <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 0 0-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 0 0 1.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                        <span class="nav-btn-text">Read Assist</span>
                    </a>
                </li>
            </ul>
        </div>
        @endif

        <div class="navbar-end flex shrink-0 items-center justify-end gap-3">
            @if (!$isMobile)
                <div class="nav-end-group nav-end-group--icons flex items-center gap-2">
                <!-- Accessibility options (Desktop) -->
                <div class="nav-accessibility-wrapper accessibility-nav-wrapper">
                    <button class="nav-icon-btn accessibility-nav-trigger" onclick="toggleAccessibilityDropdown(event)" title="Opsi Aksesibilitas" aria-label="Buka opsi aksesibilitas" aria-controls="accessibility-dropdown" aria-expanded="false">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="16" cy="7" r="4"/><path d="M6 21v-2a4 4 0 0 1 4-4h2"/><circle cx="9" cy="7" r="4"/><path d="M1 21v-2a4 4 0 0 1 4-4"/></svg>
                    </button>
                    <div id="accessibility-dropdown" class="nav-dropdown accessibility-panel accessibility-panel--nav" style="display: none;">
                        <div class="accessibility-panel-header">
                            <div>
                                <span class="accessibility-kicker">Read-Assist</span>
                                <h2 class="accessibility-title">Aksesibilitas</h2>
                            </div>
                        </div>

                        <div class="accessibility-control-row">
                            <div>
                                <span class="accessibility-control-title">Kontras Tinggi</span>
                                <span class="accessibility-control-desc">Warna lebih tegas</span>
                            </div>
                            <button id="nav-btn-contrast" class="accessibility-toggle-btn" type="button">Aktifkan</button>
                        </div>

                        <div class="accessibility-control-group">
                            <div class="accessibility-control-row accessibility-control-row--stacked">
                                <div>
                                    <span class="accessibility-control-title">Ukuran Teks</span>
                                    <span class="accessibility-control-desc">Status: <strong id="nav-text-size-lbl">Normal</strong></span>
                                </div>
                            </div>
                            <div class="accessibility-size-options" role="group" aria-label="Pilih ukuran teks">
                                <button onclick="changeTextSize('normal')" class="accessibility-size-btn" data-text-size="normal" type="button">A</button>
                                <button onclick="changeTextSize('large')" class="accessibility-size-btn accessibility-size-btn--large" data-text-size="large" type="button">A+</button>
                                <button onclick="changeTextSize('xlarge')" class="accessibility-size-btn accessibility-size-btn--xlarge" data-text-size="xlarge" type="button">A++</button>
                            </div>
                        </div>

                        <div class="accessibility-control-row">
                            <div>
                                <span class="accessibility-control-title">Suara Pendamping</span>
                                <span class="accessibility-control-desc">Baca panduan elemen</span>
                            </div>
                            <button id="nav-btn-speech" class="accessibility-toggle-btn" type="button">Aktifkan</button>
                        </div>

                        <div class="accessibility-control-group">
                            <div class="accessibility-control-row accessibility-control-row--stacked">
                                <div>
                                    <span class="accessibility-control-title">Suara Bacaan</span>
                                    <span class="accessibility-control-desc">Status: <strong id="nav-voice-lbl">Otomatis (perempuan)</strong></span>
                                </div>
                            </div>
                            <p id="nav-voice-hint" class="accessibility-help-text" style="display: none;">Perangkat ini belum punya voice perempuan Bahasa Indonesia. Suara perempuan otomatis dipakai saat MP3 hasil generate tersedia.</p>
                        </div>

                        <p class="accessibility-help-text">
                            Jika Anda memakai pembaca layar (TalkBack/Braille) di HP, jangan aktifkan "Suara Pendamping" di sini agar suara tidak dobel. Semua pilihan tersimpan otomatis di perangkat ini.
                        </p>
                    </div>
                </div>

                @if (session('auth_role'))
                    <!-- Notifications (Desktop) -->
                    <div class="nav-notification-wrapper" style="position: relative;">
                        <button class="nav-icon-btn" onclick="toggleNotificationDropdown(event)" onkeydown="handleDropdownKey(event, 'notification-dropdown', null)" title="Notifikasi" aria-label="Buka menu notifikasi" aria-haspopup="true" aria-controls="notification-dropdown" aria-expanded="false">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                        </button>
                        <div id="notification-dropdown" class="nav-dropdown nav-notification-menu" style="display: none;">
                            <div class="dropdown-header">Notifikasi Sistem</div>
                            <a href="{{ session('auth_role') === 'admin' ? '/admin/dashboard' : '/user/dashboard' }}" class="dropdown-item">
                                <span class="dot active"></span>
                                <div>
                                    <p class="dropdown-text">Sistem TTS berjalan optimal via API lokal.</p>
                                    <span class="dropdown-time">Baru saja</span>
                                </div>
                            </a>
                            <a href="/katalog-audio" class="dropdown-item">
                                <span class="dot"></span>
                                <div>
                                    <p class="dropdown-text">Buku audio baru ditambahkan ke katalog.</p>
                                    <span class="dropdown-time">10 menit yang lalu</span>
                                </div>
                            </a>
                        </div>
                    </div>
                    @endif
                </div>

                    @if (session('auth_role'))
                    <!-- User Profile (Desktop) -->
                    <div class="avatar-dropdown-wrapper" style="position: relative;">
                        <button class="avatar-btn" onclick="toggleAvatarDropdown(event)" onkeydown="handleDropdownKey(event, 'avatar-dropdown', null)" aria-haspopup="true" aria-controls="avatar-dropdown" aria-expanded="false" aria-label="Buka menu profil">
                            <div class="user-avatar user-avatar--nav">
                                {{ strtoupper(substr(session('auth_name'), 0, 1)) }}
                            </div>
                            <span class="nav-user-name-text">{{ session('auth_name') }}</span>
                            <span class="avatar-chevron">▼</span>
                        </button>
                        <div id="avatar-dropdown" class="nav-dropdown nav-avatar-menu" style="display: none;">
                            <div class="dropdown-header dropdown-header--avatar">
                                <div class="dropdown-username">{{ session('auth_name') }}</div>
                                <div class="dropdown-kicker">{{ session('auth_role') }}</div>
                            </div>
                            
                            @if (session('auth_role') === 'admin')
                                <a class="dropdown-item-link" href="/admin/dashboard">Dashboard Admin</a>
                            @elseif (session('auth_role') === 'user')
                                <a class="dropdown-item-link" href="/user/dashboard">Dashboard User</a>
                            @endif
                            <a class="dropdown-item-link" href="/katalog-audio">Katalog Buku</a>
                            <a class="dropdown-item-link" href="/profile">Profil Saya</a>
                            
                            <hr class="dropdown-divider">
                            
                            <form method="POST" action="/logout" style="margin: 0;">
                                @csrf
                                <button type="submit" class="dropdown-item-link dropdown-logout-btn nav-dropdown-logout">
                                    Keluar (Logout)
                                </button>
                            </form>
                        </div>
                    </div>
                @else
                    <!-- Login/Daftar (Desktop) -->
                    <a href="/login" class="nav-btn {{ request()->is('login') ? 'active' : '' }}" aria-current="{{ request()->is('login') ? 'page' : '' }}">
                        <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9"/></svg>
                        <span class="nav-btn-text">Login</span>
                    </a>
                    <a href="/register" class="btn btn-primary btn-sm rounded-xl px-4 py-2 min-h-[40px] text-sm font-semibold shadow-md shadow-[#b8860b]/20 hover:shadow-[#b8860b]/30 transition-all duration-200 ease-out hover:scale-[1.02] active:scale-95 flex items-center gap-1.5">
                        <svg class="nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="width: 18px; height: 18px;"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg> Daftar
                    </a>
                @endif
            @endif

            <!-- Tema (Terang/Gelap/System) -->
            <div class="nav-theme-wrapper flex items-center gap-1" style="position: relative;">
                <button class="nav-icon-btn" id="theme-toggle-btn" title="Ganti terang / gelap" aria-label="Sakelar mode gelap terang">
                    <svg id="theme-icon-sun" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                    <svg id="theme-icon-moon" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none;"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                </button>
                <button class="nav-icon-btn theme-caret-btn" id="theme-caret-btn" title="Pilihan tema" aria-label="Buka pilihan tema: terang, gelap, atau ikuti sistem" aria-haspopup="true" aria-controls="theme-menu" aria-expanded="false" onkeydown="handleThemeMenuKey(event)">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                <div id="theme-menu" class="nav-dropdown nav-theme-menu" style="display: none;">
                    <div class="dropdown-header dropdown-header--panel">Tema Tampilan</div>
                    <button class="dropdown-item-link theme-option dropdown-row" data-theme-option="light" type="button">Terang</button>
                    <button class="dropdown-item-link theme-option dropdown-row" data-theme-option="dark" type="button">Gelap</button>
                    <button class="dropdown-item-link theme-option dropdown-row" data-theme-option="system" type="button">Ikuti Sistem</button>
                </div>
            </div>
        </div>
    </nav>

    <!-- Mobile Drawer -->
    <div id="mobile-drawer-overlay" class="mobile-drawer-overlay" onclick="toggleMobileDrawer()"></div>
    {{-- Drawer starts CLOSED and stays out of the a11y tree + tab order until
         JS opens it. Without `inert`, the 6 links inside stay focusable while the
         drawer is parked at `left:-300px`, so keyboard users tab into links they
         cannot see (WCAG 2.4.3). `inert` also covers the pre-JS first paint. --}}
    <div id="mobile-drawer" class="mobile-drawer" inert aria-hidden="true">
        <button class="mobile-drawer-close" onclick="toggleMobileDrawer()" aria-label="Tutup menu">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>

        @if (session('auth_role'))
            <div style="display:flex; align-items:center; gap:0.75rem; padding:0.5rem 1rem; margin-bottom:0.5rem;">
                <div class="user-avatar user-avatar--drawer">
                    {{ strtoupper(substr(session('auth_name'), 0, 1)) }}
                </div>
                <div style="overflow:hidden;">
                    <div style="font-weight:700;color:#000;font-size:0.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ session('auth_name') }}</div>
                    <div style="font-size:0.7rem;color:var(--accent-primary);font-weight:bold;text-transform:uppercase;">{{ session('auth_role') }}</div>
                </div>
            </div>
            <hr class="mobile-drawer-divider">
        @endif

        <a href="/" class="mobile-nav-btn {{ request()->is('/') ? 'active' : '' }}" aria-current="{{ request()->is('/') ? 'page' : '' }}">
            <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/></svg>
            Beranda
        </a>
        <a href="/katalog-audio" class="mobile-nav-btn {{ request()->is('katalog-audio') ? 'active' : '' }}" aria-current="{{ request()->is('katalog-audio') ? 'page' : '' }}">
            <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
            Katalog Buku
        </a>
        @if (session('auth_role') === 'admin')
            <a href="/katalog-audio/tambah" class="mobile-nav-btn {{ request()->is('katalog-audio/tambah') ? 'active' : '' }}" aria-current="{{ request()->is('katalog-audio/tambah') ? 'page' : '' }}">
                <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Tambah Buku
            </a>
            <a href="/admin/dashboard" class="mobile-nav-btn {{ request()->is('admin/dashboard') ? 'active' : '' }}" aria-current="{{ request()->is('admin/dashboard') ? 'page' : '' }}">
                <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z"/></svg>
                Dashboard Admin
            </a>
        @elseif (session('auth_role') === 'user')
            <a href="/user/tambah-buku" class="mobile-nav-btn {{ request()->is('user/tambah-buku') ? 'active' : '' }}" aria-current="{{ request()->is('user/tambah-buku') ? 'page' : '' }}">
                <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Tambah Buku
            </a>
            <a href="/user/dashboard" class="mobile-nav-btn {{ request()->is('user/dashboard') ? 'active' : '' }}" aria-current="{{ request()->is('user/dashboard') ? 'page' : '' }}">
                <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6Zm0 9.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z"/></svg>
                Dashboard User
            </a>
        @endif
        <a href="/read-assist" class="mobile-nav-btn {{ request()->is('read-assist') || request()->is('read-assist*') ? 'active' : '' }}" aria-current="{{ request()->is('read-assist') || request()->is('read-assist*') ? 'page' : '' }}">
            <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 0 0-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 0 0 1.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
            Read Assist
        </a>

        @if (!session('auth_role'))
            <hr class="mobile-drawer-divider">
            <a href="/login" class="mobile-nav-btn mobile-nav-btn--brand">
                <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9"/></svg>
                Login
            </a>
            <a href="/register" class="mobile-nav-btn mobile-nav-btn--brand">
                <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                Daftar
            </a>
        @else
            <hr class="mobile-drawer-divider">
            <a href="/profile" class="mobile-nav-btn {{ request()->is('profile') ? 'active' : '' }}" aria-current="{{ request()->is('profile') ? 'page' : '' }}">
                <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"/></svg>
                Profil Saya
            </a>
            <form method="POST" action="/logout" style="margin:0;">
                @csrf
                <button type="submit" class="mobile-nav-btn mobile-logout-btn">
                    <svg class="mobile-nav-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 9V5.25A2.25 2.25 0 0 1 10.5 3h6a2.25 2.25 0 0 1 2.25 2.25v13.5A2.25 2.25 0 0 1 16.5 21h-6a2.25 2.25 0 0 1-2.25-2.25V15m-3 0-3-3m0 0 3-3m-3 3H15"/></svg>
                    Keluar (Logout)
                </button>
            </form>
        @endif
    </div>

    <main id="main-content" tabindex="-1" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10">
        @if (session('success'))
            <div class="alert alert-success">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->has('audio'))
            <div class="alert alert-danger">
                {{ $errors->first('audio') }}
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="site-footer">
        <p>&copy; {{ date('Y') }} Read Assist. Sistem Pendukung Belajar Mandiri untuk Penyandang Disabilitas Netra.</p>
    </footer>

    <div id="accessibility-widget" class="accessibility-widget">
        <button id="accessibility-toggle-btn" class="accessibility-floating-btn" type="button" title="Menu Aksesibilitas" aria-label="Buka menu aksesibilitas" aria-controls="accessibility-menu" aria-expanded="false">
            <span aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="16" cy="7" r="4"/><path d="M6 21v-2a4 4 0 0 1 4-4h2"/><circle cx="9" cy="7" r="4"/><path d="M1 21v-2a4 4 0 0 1 4-4"/></svg>
                    </span>
        </button>
        <div id="accessibility-menu" class="accessibility-panel accessibility-panel--floating" style="display: none;" role="dialog" aria-label="Menu aksesibilitas">
            <div class="accessibility-panel-header">
                <div>
                    <span class="accessibility-kicker">Read-Assist</span>
                    <h2 class="accessibility-title">Opsi Aksesibilitas</h2>
                </div>
            </div>

            <div class="accessibility-control-row">
                <div>
                    <span class="accessibility-control-title">Kontras Tinggi</span>
                    <span class="accessibility-control-desc">Mode hitam-putih-kuning</span>
                </div>
                <button id="btn-contrast-toggle" class="accessibility-toggle-btn" type="button">Aktifkan</button>
            </div>

            <div class="accessibility-control-group">
                <div class="accessibility-control-row accessibility-control-row--stacked">
                    <div>
                        <span class="accessibility-control-title">Ukuran Teks</span>
                        <span class="accessibility-control-desc">Status: <strong id="text-size-label">Normal</strong></span>
                    </div>
                </div>
                <div class="accessibility-size-options" role="group" aria-label="Pilih ukuran teks">
                    <button onclick="changeTextSize('normal')" class="accessibility-size-btn" data-text-size="normal" type="button">A</button>
                    <button onclick="changeTextSize('large')" class="accessibility-size-btn accessibility-size-btn--large" data-text-size="large" type="button">A+</button>
                    <button onclick="changeTextSize('xlarge')" class="accessibility-size-btn accessibility-size-btn--xlarge" data-text-size="xlarge" type="button">A++</button>
                </div>
            </div>

            <div class="accessibility-control-row">
                <div>
                    <span class="accessibility-control-title">Suara Pendamping</span>
                    <span class="accessibility-control-desc">Membacakan elemen saat fokus</span>
                </div>
                <button id="btn-speech-toggle" class="accessibility-toggle-btn" type="button">Aktifkan</button>
            </div>

            <div class="accessibility-control-group">
                <div class="accessibility-control-row accessibility-control-row--stacked">
                    <div>
                        <span class="accessibility-control-title">Suara Bacaan</span>
                        <span class="accessibility-control-desc">Status: <strong id="voice-lbl">Otomatis (perempuan)</strong></span>
                    </div>
                </div>
                <p id="voice-hint" class="accessibility-help-text" style="display: none;">Perangkat ini belum punya voice perempuan Bahasa Indonesia. Suara perempuan otomatis dipakai saat MP3 hasil generate tersedia.</p>
            </div>

            <p class="accessibility-help-text">
                Aktifkan suara pendamping, lalu fokuskan tombol atau teks untuk mendengar panduan. Jika Anda memakai pembaca layar (TalkBack/Braille) di HP, jangan aktifkan "Suara Pendamping" agar suara tidak dobel. Semua pilihan tersimpan otomatis di perangkat ini.
            </p>
        </div>
    </div>


    <script>
        // Dropdown toggle logic
        function toggleNotificationDropdown(e) {
            if (e) e.stopPropagation();
            const notif = document.getElementById('notification-dropdown');
            const avatar = document.getElementById('avatar-dropdown');
            const accDrop = document.getElementById('accessibility-dropdown');
            if (avatar) { avatar.style.display = 'none'; syncAriaExpanded('avatar-dropdown', document.querySelector('.avatar-btn')); }
            if (accDrop) { accDrop.style.display = 'none'; const at = document.querySelector('.accessibility-nav-trigger'); if (at) at.setAttribute('aria-expanded', 'false'); }
            if (notif) {
                notif.style.display = notif.style.display === 'none' ? 'flex' : 'none';
                const trigger = document.querySelector('.nav-notification-wrapper .nav-icon-btn');
                if (trigger) trigger.setAttribute('aria-expanded', notif.style.display !== 'none' ? 'true' : 'false');
            }
        }

        function toggleAvatarDropdown(e) {
            if (e) e.stopPropagation();
            const avatar = document.getElementById('avatar-dropdown');
            const notif = document.getElementById('notification-dropdown');
            const accDrop = document.getElementById('accessibility-dropdown');
            if (notif) { notif.style.display = 'none'; const t = document.querySelector('.nav-notification-wrapper .nav-icon-btn'); if (t) t.setAttribute('aria-expanded', 'false'); }
            if (accDrop) { accDrop.style.display = 'none'; const at = document.querySelector('.accessibility-nav-trigger'); if (at) at.setAttribute('aria-expanded', 'false'); }
            if (avatar) {
                avatar.style.display = avatar.style.display === 'none' ? 'flex' : 'none';
                const trigger = document.querySelector('.avatar-btn');
                if (trigger) trigger.setAttribute('aria-expanded', avatar.style.display !== 'none' ? 'true' : 'false');
            }
        }

        function toggleAccessibilityDropdown(e) {
            if (e) e.stopPropagation();
            const accDrop = document.getElementById('accessibility-dropdown');
            const accTrigger = document.querySelector('.accessibility-nav-trigger');
            const notif = document.getElementById('notification-dropdown');
            const avatar = document.getElementById('avatar-dropdown');
            if (notif) notif.style.display = 'none';
            if (avatar) avatar.style.display = 'none';
            if (accDrop) {
                const willOpen = accDrop.style.display === 'none';
                accDrop.style.display = willOpen ? 'flex' : 'none';
                if (accTrigger) accTrigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            }
        }

        // Mobile drawer toggle
        function toggleMobileDrawer() {
            const drawer = document.getElementById('mobile-drawer');
            const overlay = document.getElementById('mobile-drawer-overlay');
            if (!drawer || !overlay) return;
            const isOpen = drawer.classList.contains('open');
            const hamburger = document.getElementById('mobile-drawer-trigger');
            drawer.classList.toggle('open');
            overlay.classList.toggle('open');
            document.body.style.overflow = isOpen ? '' : 'hidden';
            if (hamburger) {
                hamburger.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
                hamburger.setAttribute('aria-label', isOpen ? 'Buka menu navigasi' : 'Tutup menu navigasi');
            }
            const closeBtn = document.querySelector('.mobile-drawer-close');
            if (!isOpen) {
                // `inert` harus dilepas SEBELUM fokus masuk, kalau tidak `.focus()`
                // diabaikan dan fokus tetap tertahan di hamburger.
                drawer.removeAttribute('inert');
                // Move focus into the drawer when opened
                drawer.setAttribute('role', 'dialog');
                drawer.setAttribute('aria-modal', 'true');
                drawer.setAttribute('aria-label', 'Menu navigasi');
                drawer.setAttribute('aria-hidden', 'false');
                if (closeBtn) closeBtn.focus();
            } else {
                drawer.removeAttribute('aria-modal');
                drawer.removeAttribute('role');
                drawer.removeAttribute('aria-label');
                drawer.setAttribute('aria-hidden', 'true');
                // Kunci drawer beserta seluruh isinya keluar dari tab order.
                // `aria-hidden` saja tidak cukup: link di dalamnya masih bisa
                // difokus keyboard (WCAG 2.4.3 / 4.1.2).
                drawer.setAttribute('inert', '');
                if (hamburger) hamburger.focus();
            }
        }

        // Focus trap for the open mobile drawer
        document.addEventListener('keydown', function(e) {
            const drawer = document.getElementById('mobile-drawer');
            if (!drawer || !drawer.classList.contains('open') || e.key !== 'Tab') return;
            const focusable = drawer.querySelectorAll(
                'a[href], button, [tabindex]:not([tabindex="-1"])'
            );
            if (!focusable.length) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey) {
                if (document.activeElement === first) { e.preventDefault(); last.focus(); }
            } else {
                if (document.activeElement === last) { e.preventDefault(); first.focus(); }
            }
        });

        // Keyboard handling for dropdown triggers (Enter/Space to open, Escape to close)
        function handleDropdownKey(e, dropdownId, triggerSel) {
            if (e.key === 'Escape') {
                const dd = document.getElementById(dropdownId);
                if (dd && dd.style.display !== 'none') {
                    dd.style.display = 'none';
                    const trigger = triggerSel ? document.querySelector(triggerSel) : e.target;
                    if (trigger) trigger.setAttribute('aria-expanded', 'false');
                }
                return;
            }
            if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
                e.preventDefault();
                if (dropdownId === 'notification-dropdown') {
                    toggleNotificationDropdown(e);
                } else if (dropdownId === 'avatar-dropdown') {
                    toggleAvatarDropdown(e);
                } else if (dropdownId === 'accessibility-dropdown') {
                    toggleAccessibilityDropdown(e);
                }
            }
        }

        // Sync aria-expanded state after dropdown toggles
        function syncAriaExpanded(dropdownId, trigger) {
            const dd = document.getElementById(dropdownId);
            if (dd && trigger) {
                trigger.setAttribute('aria-expanded', dd.style.display !== 'none' ? 'true' : 'false');
            }
        }

        // Close dropdowns on clicking anywhere outside
        document.addEventListener('click', function(e) {
            const notif = document.getElementById('notification-dropdown');
            const avatar = document.getElementById('avatar-dropdown');
            const accDrop = document.getElementById('accessibility-dropdown');
            const notifBtn = e.target.closest('.nav-notification-wrapper');
            const avatarBtn = e.target.closest('.avatar-dropdown-wrapper');
            const accBtn = e.target.closest('.nav-accessibility-wrapper');
            
            if (!notifBtn && notif) {
                notif.style.display = 'none';
                const t = document.querySelector('.nav-notification-wrapper .nav-icon-btn');
                if (t) t.setAttribute('aria-expanded', 'false');
            }
            if (!avatarBtn && avatar) {
                avatar.style.display = 'none';
                const at = document.querySelector('.avatar-btn');
                if (at) at.setAttribute('aria-expanded', 'false');
            }
            if (!accBtn && accDrop) {
                const wasOpen = accDrop.style.display !== 'none';
                accDrop.style.display = 'none';
                const accTrigger = document.querySelector('.accessibility-nav-trigger');
                if (accTrigger) accTrigger.setAttribute('aria-expanded', 'false');
            }
        });

        // Global Escape key: close any open dropdown, drawer, or dialog
        document.addEventListener('keydown', function(e) {
            if (e.key !== 'Escape') return;
            ['notification-dropdown', 'avatar-dropdown', 'accessibility-dropdown'].forEach(function(id) {
                const dd = document.getElementById(id);
                if (dd && dd.style.display !== 'none') {
                    dd.style.display = 'none';
                }
            });
            const notifT = document.querySelector('.nav-notification-wrapper .nav-icon-btn');
            if (notifT) notifT.setAttribute('aria-expanded', 'false');
            const avaT = document.querySelector('.avatar-btn');
            if (avaT) avaT.setAttribute('aria-expanded', 'false');
            const accT = document.querySelector('.accessibility-nav-trigger');
            if (accT) accT.setAttribute('aria-expanded', 'false');
            const drawer = document.getElementById('mobile-drawer');
            if (drawer && drawer.classList.contains('open')) {
                toggleMobileDrawer();
            }
            if (typeof accMenu !== 'undefined' && accMenu && accMenu.style.display !== 'none') {
                accMenu.style.display = 'none';
                if (accToggleBtn) accToggleBtn.setAttribute('aria-expanded', 'false');
            }
        });

        const accToggleBtn = document.getElementById('accessibility-toggle-btn');
        const accMenu = document.getElementById('accessibility-menu');
        const btnContrast = document.getElementById('btn-contrast-toggle');
        const btnSpeech = document.getElementById('btn-speech-toggle');
        const textSizeLabel = document.getElementById('text-size-label');

        const navBtnContrast = document.getElementById('nav-btn-contrast');
        const navBtnSpeech = document.getElementById('nav-btn-speech');
        const navTextSizeLabel = document.getElementById('nav-text-size-lbl');

        let highContrastActive = localStorage.getItem('acc_contrast') === 'true';
        let textSize = localStorage.getItem('acc_text_size') || 'normal';
        let speechGuideActive = localStorage.getItem('acc_speech') === 'true';

        function updateAccessibilityButtonStates() {
            [btnContrast, navBtnContrast].forEach((button) => {
                if (!button) return;
                button.classList.toggle('is-active', highContrastActive);
                button.setAttribute('aria-pressed', highContrastActive ? 'true' : 'false');
                button.innerText = highContrastActive ? 'Matikan' : 'Aktifkan';
            });

            [btnSpeech, navBtnSpeech].forEach((button) => {
                if (!button) return;
                button.classList.toggle('is-active', speechGuideActive);
                button.setAttribute('aria-pressed', speechGuideActive ? 'true' : 'false');
                button.innerText = speechGuideActive ? 'Matikan' : 'Aktifkan';
            });

            document.querySelectorAll('.accessibility-size-btn').forEach((button) => {
                const isActive = button.dataset.textSize === textSize;
                button.classList.toggle('is-active', isActive);
                button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            });
        }

        // ─── Suara Bacaan (default perempuan) ──────────────────────
        const voiceSelects = [
            document.getElementById('nav-voice-select'),
            document.getElementById('voice-select')
        ];
        const voiceLabels = [
            document.getElementById('nav-voice-lbl'),
            document.getElementById('voice-lbl')
        ];

        function syncVoiceLabels() {
            const helper = window.ReadAssistVoice;
            const voice = helper ? helper.pick() : null;
            let text = voice && helper ? helper.describe(voice) : 'Tidak tersedia';
            if (voice && helper && !helper.available().some((v) => helper.isFemale(v))) {
                text += ' · tidak ada perempuan';
            }
            voiceLabels.forEach((label) => {
                if (label) label.innerText = text;
            });
        }

        function renderVoiceOptions() {
            if (!window.ReadAssistVoice) return;

            const helper = window.ReadAssistVoice;
            const saved = helper.get();
            const voices = helper.available().slice().sort((a, b) => {
                if (helper.isFemale(a) !== helper.isFemale(b)) {
                    return helper.isFemale(a) ? -1 : 1;
                }
                return (a.name || '').localeCompare(b.name || '');
            });
            const hasFemale = voices.some((voice) => helper.isFemale(voice));

            [
                document.getElementById('nav-voice-hint'),
                document.getElementById('voice-hint')
            ].forEach((hint) => {
                if (hint) hint.style.display = hasFemale ? 'none' : 'block';
            });

            voiceSelects.forEach((select) => {
                if (!select) return;

                select.innerHTML = '';
                const auto = document.createElement('option');
                auto.value = '';
                auto.textContent = hasFemale ? 'Otomatis · Perempuan' : 'Otomatis · Voice id-ID (perempuan tidak tersedia)';
                select.appendChild(auto);

                voices.forEach((voice) => {
                    const option = document.createElement('option');
                    option.value = voice.voiceURI || voice.name || '';
                    const marker = helper.isFemale(voice) ? '♀' : '♂';
                    option.textContent = `${marker} ${voice.name || voice.voiceURI} (${voice.lang})`;
                    select.appendChild(option);
                });

                select.value = voices.some((voice) => (voice.voiceURI || voice.name) === saved) ? saved : '';
            });

            syncVoiceLabels();
        }

        voiceSelects.forEach((select) => {
            if (!select) return;
            select.addEventListener('change', function () {
                if (!window.ReadAssistVoice) return;
                window.ReadAssistVoice.set(this.value);
                syncVoiceLabels();
            });
        });
        window.addEventListener('readassist:voiceschanged', renderVoiceOptions);
        renderVoiceOptions();

        // ─── Tema Tampilan (Terang / Gelap / System) ───────────────
        let currentTheme = localStorage.getItem('read_assist_theme') || 'system';
        window.__readAssistTheme = currentTheme;

        function resolveDark() {
            if (currentTheme === 'dark') return true;
            if (currentTheme === 'light') return false;
            return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        }

        function applyReadAssistTheme() {
            const dark = resolveDark();
            const hcOn = document.body.classList.contains('accessibility-high-contrast');
            // Mode kontras tinggi MENDOMINASI: jangan terapkan gelap saat aktif
            const applyDark = dark && !hcOn;
            document.documentElement.classList.toggle('dark-mode', applyDark);
            if (applyDark) {
                document.documentElement.setAttribute('data-theme', 'dark');
            } else {
                document.documentElement.removeAttribute('data-theme');
            }
            const sun = document.getElementById('theme-icon-sun');
            const moon = document.getElementById('theme-icon-moon');
            if (sun) sun.style.display = applyDark ? 'none' : 'inline';
            if (moon) moon.style.display = applyDark ? 'inline' : 'none';
            const themeColor = document.querySelector('meta[name="theme-color"]');
            if (themeColor) themeColor.setAttribute('content', applyDark ? '#121212' : '#ffffff');
            document.querySelectorAll('.theme-option').forEach(function (opt) {
                const sel = opt.getAttribute('data-theme-option') === currentTheme;
                opt.style.fontWeight = sel ? '800' : 'normal';
                opt.setAttribute('aria-current', sel ? 'true' : 'false');
            });
        }

        function setReadAssistTheme(t) {
            currentTheme = t;
            window.__readAssistTheme = t;
            localStorage.setItem('read_assist_theme', t);
            applyReadAssistTheme();
            const menu = document.getElementById('theme-menu');
            if (menu) menu.style.display = 'none';
            const btn = document.getElementById('theme-caret-btn');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        }

        // Klik langsung: pindah Terang <-> Gelap tanpa membuka menu
        function toggleReadAssistTheme() {
            const next = currentTheme === 'dark' ? 'light' : 'dark';
            setReadAssistTheme(next);
        }

        function toggleThemeMenu(e) {
            if (e && e.stopPropagation) e.stopPropagation();
            const menu = document.getElementById('theme-menu');
            const btn = document.getElementById('theme-caret-btn');
            if (!menu || !btn) return;
            const opening = menu.style.display === 'none';
            menu.style.display = opening ? 'flex' : 'none';
            btn.setAttribute('aria-expanded', opening ? 'true' : 'false');
        }

        function handleThemeMenuKey(e) {
            if (e.key === 'Escape') {
                const menu = document.getElementById('theme-menu');
                const btn = document.getElementById('theme-caret-btn');
                if (menu) menu.style.display = 'none';
                if (btn) { btn.setAttribute('aria-expanded', 'false'); btn.focus(); }
                e.preventDefault();
            }
        }

        document.addEventListener('click', function (e) {
            const menu = document.getElementById('theme-menu');
            const btn = document.getElementById('theme-caret-btn');
            if (menu && menu.style.display !== 'none') {
                if (e.target.closest && !e.target.closest('.nav-theme-wrapper')) {
                    menu.style.display = 'none';
                    if (btn) btn.setAttribute('aria-expanded', 'false');
                }
            }
        });

        document.querySelectorAll('.theme-option').forEach(function (opt) {
            opt.addEventListener('click', function () {
                setReadAssistTheme(opt.getAttribute('data-theme-option'));
            });
        });

        const themeToggleBtn = document.getElementById('theme-toggle-btn');
        if (themeToggleBtn) themeToggleBtn.addEventListener('click', toggleReadAssistTheme);
        const themeCaretBtn = document.getElementById('theme-caret-btn');
        if (themeCaretBtn) themeCaretBtn.addEventListener('click', toggleThemeMenu);

        if (window.matchMedia) {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
                if (currentTheme === 'system') applyReadAssistTheme();
            });
        }

        // Apply saved states on load
        if (highContrastActive) {
            document.body.classList.add('accessibility-high-contrast');
            if (btnContrast) {
                btnContrast.innerText = 'Matikan';
                btnContrast.style.borderColor = 'var(--accent-danger)';
            }
            if (navBtnContrast) {
                navBtnContrast.innerText = 'Matikan';
                navBtnContrast.style.borderColor = 'var(--accent-danger)';
            }
        }
        applyTextSize(textSize);
        if (speechGuideActive) {
            if (btnSpeech) {
                btnSpeech.innerText = 'Matikan';
                btnSpeech.style.borderColor = 'var(--accent-danger)';
            }
            if (navBtnSpeech) {
                navBtnSpeech.innerText = 'Matikan';
                navBtnSpeech.style.borderColor = 'var(--accent-danger)';
            }
        }
        updateAccessibilityButtonStates();
        // Tema diterapkan setelah status kontras tinggi dimuat (dominasi terjaga)
        applyReadAssistTheme();

        if (accToggleBtn) {
            accToggleBtn.addEventListener('click', () => {
                const willOpen = accMenu.style.display === 'none';
                accMenu.style.display = willOpen ? 'flex' : 'none';
                accToggleBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            });
        }

        // Close menu when clicking outside
        document.addEventListener('click', (e) => {
            if (accToggleBtn && !document.getElementById('accessibility-widget').contains(e.target)) {
                const wasOpen = accMenu.style.display !== 'none';
                accMenu.style.display = 'none';
                accToggleBtn.setAttribute('aria-expanded', 'false');
            }
        });

        // Toggle Contrast handler
        function toggleContrast() {
            highContrastActive = !highContrastActive;
            localStorage.setItem('acc_contrast', highContrastActive);
            if (highContrastActive) {
                document.body.classList.add('accessibility-high-contrast');
                if (btnContrast) {
                    btnContrast.innerText = 'Matikan';
                    btnContrast.style.borderColor = 'var(--accent-danger)';
                }
                if (navBtnContrast) {
                    navBtnContrast.innerText = 'Matikan';
                    navBtnContrast.style.borderColor = 'var(--accent-danger)';
                }
                updateAccessibilityButtonStates();
                // Kontras tinggi mendominasi: matikan tema gelap
                applyReadAssistTheme();
                speakText("Mode kontras tinggi diaktifkan.");
            } else {
                document.body.classList.remove('accessibility-high-contrast');
                if (btnContrast) {
                    btnContrast.innerText = 'Aktifkan';
                    btnContrast.style.borderColor = '';
                }
                if (navBtnContrast) {
                    navBtnContrast.innerText = 'Aktifkan';
                    navBtnContrast.style.borderColor = '';
                }
                updateAccessibilityButtonStates();
                // Pulihkan tema (gelap jika dipilih)
                applyReadAssistTheme();
                speakText("Mode kontras tinggi dimatikan.");
            }
        }

        if (btnContrast) btnContrast.addEventListener('click', toggleContrast);
        if (navBtnContrast) navBtnContrast.addEventListener('click', toggleContrast);

        // Change Text Size
        function changeTextSize(size) {
            textSize = size;
            localStorage.setItem('acc_text_size', size);
            applyTextSize(size);
            speakText("Ukuran teks diubah ke " + (size === 'normal' ? 'Normal' : size === 'large' ? 'Besar' : 'Sangat Besar'));
        }

        function applyTextSize(size) {
            document.body.classList.remove('accessibility-large-text', 'accessibility-xlarge-text');
            const labelText = size === 'normal' ? 'Normal' : size === 'large' ? 'Besar' : 'Sangat Besar';
            if (size === 'large') {
                document.body.classList.add('accessibility-large-text');
            } else if (size === 'xlarge') {
                document.body.classList.add('accessibility-xlarge-text');
            }
            if (textSizeLabel) textSizeLabel.innerText = labelText;
            if (navTextSizeLabel) navTextSizeLabel.innerText = labelText;
            updateAccessibilityButtonStates();
        }

        // Toggle Speech Guide handler
        function toggleSpeechGuide() {
            speechGuideActive = !speechGuideActive;
            localStorage.setItem('acc_speech', speechGuideActive);
            if (speechGuideActive) {
                if (btnSpeech) {
                    btnSpeech.innerText = 'Matikan';
                    btnSpeech.style.borderColor = 'var(--accent-danger)';
                }
                if (navBtnSpeech) {
                    navBtnSpeech.innerText = 'Matikan';
                    navBtnSpeech.style.borderColor = 'var(--accent-danger)';
                }
                updateAccessibilityButtonStates();
                speakText("Suara pendamping diaktifkan.");
            } else {
                speakText("Suara pendamping dimatikan.");
                if (btnSpeech) {
                    btnSpeech.innerText = 'Aktifkan';
                    btnSpeech.style.borderColor = '';
                }
                if (navBtnSpeech) {
                    navBtnSpeech.innerText = 'Aktifkan';
                    navBtnSpeech.style.borderColor = '';
                }
                updateAccessibilityButtonStates();
            }
        }

        if (btnSpeech) btnSpeech.addEventListener('click', toggleSpeechGuide);
        if (navBtnSpeech) navBtnSpeech.addEventListener('click', toggleSpeechGuide);

        // Speech Helper
        function speakText(text) {
            if ('speechSynthesis' in window) {
                window.speechSynthesis.resume();
                window.speechSynthesis.cancel();
                const utter = new SpeechSynthesisUtterance(text);
                utter.lang = 'id-ID';
                // Memakai pemilih suara yang sama dengan pemutar buku (default perempuan).
                const idVoice = window.ReadAssistVoice ? window.ReadAssistVoice.pick() : null;
                if (idVoice) utter.voice = idVoice;
                window.speechSynthesis.speak(utter);
            }
        }

        // Hover & Focus speech listener
        document.addEventListener('mouseover', (e) => {
            if (!speechGuideActive) return;
            handleAccessibilitySpeech(e.target);
        });

        document.addEventListener('focusin', (e) => {
            if (!speechGuideActive) return;
            handleAccessibilitySpeech(e.target);
        });

        function handleAccessibilitySpeech(target) {
            // Find closest readable element
            const element = target.closest('a, button, input, select, textarea, h1, h2, h3, h4, h5, h6, .brand, p, .card-title');
            if (element && !element.classList.contains('no-speech') && !document.getElementById('accessibility-widget').contains(element)) {
                // If it's already read, don't read it again immediately
                if (window.lastSpokenElement === element) return;
                window.lastSpokenElement = element;

                let speechText = "";
                if (element.tagName === 'INPUT' || element.tagName === 'TEXTAREA') {
                    const label = document.querySelector(`label[for="${element.id}"]`);
                    speechText = "Kolom masukan " + (label ? label.innerText : "") + ". " + (element.placeholder || "");
                } else if (element.tagName === 'SELECT') {
                    const label = document.querySelector(`label[for="${element.id}"]`);
                    speechText = "Pilihan " + (label ? label.innerText : "");
                } else {
                    speechText = element.innerText || element.getAttribute('title') || element.getAttribute('alt') || "";
                }

                if (speechText.trim()) {
                    speakText(speechText);
                }
            }
        }
    </script>

    @if ($withMiniPlayer ?? false)
    <div id="mini-audio-player" role="region" aria-label="Pemutar audio mini" aria-hidden="true">
        <div class="mini-player-details">
            <div id="mini-player-cover-area" class="mini-cover">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--accent-primary)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20"/><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17"/></svg>
            </div>
            <div class="mini-details-text">
                <p class="mini-player-title" id="mini-book-title">Judul Buku Audio</p>
                <p class="mini-player-author" id="mini-book-author">Penulis Buku</p>
            </div>
        </div>

        <div id="mini-audio-status-badge" aria-live="polite">
            Siap
        </div>

        <div class="mini-player-controls">
            <div class="mini-wave" id="mini-wave-anim">
                <div class="mini-wave-bar"></div>
                <div class="mini-wave-bar"></div>
                <div class="mini-wave-bar"></div>
                <div class="mini-wave-bar"></div>
            </div>

            <button class="mini-player-btn" onclick="prevMiniSentence()" title="Kalimat Sebelumnya" aria-label="Kalimat sebelumnya">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polygon points="19 20 9 12 19 4 19 20"/><line x1="5" y1="19" x2="5" y2="5"/></svg>
            </button>
            <button class="mini-player-btn play-btn" id="mini-btn-play" onclick="toggleMiniPlay()" title="Putar" aria-label="Putar atau jeda">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
            </button>
            <button class="mini-player-btn" onclick="nextMiniSentence()" title="Kalimat Berikutnya" aria-label="Kalimat berikutnya">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 4 15 12 5 20 5 4"/><line x1="19" y1="5" x2="19" y2="19"/></svg>
            </button>
            <button class="mini-player-btn mini-player-btn--close" onclick="closeMiniPlayer()" title="Tutup Pemutar" aria-label="Tutup pemutar">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--accent-danger)" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
    </div>
@endif

    @if ($withMiniPlayer ?? false)
    <script>
        // Mini Audio Player Logic
        let miniChunks = [];
        let miniCurrentIndex = 0;
        let miniSpeaking = false;
        let miniPaused = false;
        let miniUtterance = null;

        const miniPlayer = document.getElementById('mini-audio-player');
        const miniBookTitle = document.getElementById('mini-book-title');
        const miniBookAuthor = document.getElementById('mini-book-author');
        const miniPlayBtn = document.getElementById('mini-btn-play');
        const miniStatusBadge = document.getElementById('mini-audio-status-badge');
        const miniCoverArea = document.getElementById('mini-player-cover-area');

        // Global function to trigger play from other pages
        window.playMiniPlayer = function(title, author, description, coverUrl) {
            // Cancel any main page speech synthesis
            if (typeof stopTTS === 'function') {
                stopTTS();
            }
            window.speechSynthesis.resume();
            window.speechSynthesis.cancel();

            miniBookTitle.innerText = title;
            miniBookAuthor.innerText = author || "Penulis Tidak Diketahui";
            
            // Set cover thumbnail
            if (coverUrl) {
                miniCoverArea.innerHTML = `<img src="${coverUrl}" alt="Sampul ${title}" loading="lazy" decoding="async" style="width: 100%; height: 100%; object-fit: cover;">`;
            } else {
                const initials = title.substring(0, 2).toUpperCase();
                miniCoverArea.innerHTML = `<span style="font-weight: 700; color: #a5b4fc; font-size: 0.75rem;">${initials}</span>`;
            }

            // Chunk description
            miniChunks = getSpeechChunksList(title, author, description);
            miniCurrentIndex = 0;
            miniSpeaking = true;
            miniPaused = false;

            miniPlayer.classList.add('active');
            miniPlayer.setAttribute('aria-hidden', 'false');

            speakNextMini();
        };

        function splitMiniLong(sentence, maxLength) {
            const parts = [];
            const fragments = sentence.split(/(?<=[,;:])\s+/);
            let segment = '';
            for (const frag of fragments) {
                const f = frag.trim();
                if (!f) continue;
                if (segment && (segment + ' ' + f).length <= maxLength) {
                    segment += ' ' + f;
                } else {
                    if (segment) parts.push(segment);
                    segment = f;
                }
            }
            if (segment) parts.push(segment);

            const result = [];
            for (const p of parts) {
                if (p.length <= maxLength) {
                    result.push(p);
                    continue;
                }
                let temp = '';
                for (const word of p.split(' ')) {
                    const candidate = (temp + ' ' + word).trim();
                    if (candidate.length <= maxLength) {
                        temp = candidate;
                    } else {
                        if (temp) result.push(temp);
                        temp = word;
                    }
                }
                if (temp) result.push(temp);
            }
            return result;
        }

        function getSpeechChunksList(title, author, description) {
            const MAX_LEN = 180;
            const list = [{ text: `Memutar buku ${title}.`, pause: 400 }];
            if (description) {
                const paragraphs = description.split(/\r?\n/);
                for (const para of paragraphs) {
                    const trimmed = para.trim();
                    if (!trimmed) continue;

                    const sentences = trimmed.split(/(?<=[.!?])\s+/);
                    let buffer = '';

                    for (const s of sentences) {
                        const sentence = s.trim();
                        if (!sentence) continue;

                        if (buffer && (buffer + ' ' + sentence).length <= MAX_LEN) {
                            buffer += ' ' + sentence;
                            continue;
                        }
                        if (buffer) {
                            list.push({ text: buffer, pause: 320 });
                            buffer = '';
                        }

                        if (sentence.length <= MAX_LEN) {
                            buffer = sentence;
                        } else {
                            const parts = splitMiniLong(sentence, MAX_LEN);
                            for (let i = 0; i < parts.length; i++) {
                                list.push({ text: parts[i], pause: i < parts.length - 1 ? 160 : 320 });
                            }
                        }
                    }

                    if (buffer) {
                        list.push({ text: buffer, pause: 550 });
                    }
                }
            }
            return list;
        }

        function speakNextMini() {
            if (!miniSpeaking) return;

            if (miniCurrentIndex >= miniChunks.length) {
                miniSpeaking = false;
                miniCurrentIndex = 0;
                updateMiniPlayerUI();
                return;
            }

            const miniChunk = miniChunks[miniCurrentIndex];
            const text = typeof miniChunk === 'string' ? miniChunk : miniChunk.text;
            const miniPause = (miniChunk && typeof miniChunk === 'object' && miniChunk.pause) ? miniChunk.pause : 300;

            miniUtterance = new SpeechSynthesisUtterance(text);
            miniUtterance.lang = 'id-ID';

            const idVoice = window.ReadAssistVoice ? window.ReadAssistVoice.pick() : null;
            if (idVoice) {
                miniUtterance.voice = idVoice;
            }

            miniUtterance.onstart = function() {
                updateMiniPlayerUI();
            };

            miniUtterance.onend = function() {
                if (miniSpeaking && !miniPaused) {
                    miniCurrentIndex++;
                    setTimeout(speakNextMini, miniPause);
                }
            };

            miniUtterance.onerror = function() {
                if (miniSpeaking && !miniPaused) {
                    miniCurrentIndex++;
                    speakNextMini();
                }
            };

            window.speechSynthesis.resume();
            window.speechSynthesis.speak(miniUtterance);
        }

        function toggleMiniPlay() {
            if (!miniSpeaking) return;

            if (miniPaused) {
                window.speechSynthesis.resume();
                miniPaused = false;
                
                setTimeout(() => {
                    if (window.speechSynthesis.paused) {
                        window.speechSynthesis.cancel();
                        speakNextMini();
                    }
                }, 150);
            } else {
                window.speechSynthesis.pause();
                miniPaused = true;
            }
            updateMiniPlayerUI();
        }

        function prevMiniSentence() {
            if (miniChunks.length === 0) return;
            window.speechSynthesis.resume();
            window.speechSynthesis.cancel();
            if (miniCurrentIndex > 0) {
                miniCurrentIndex--;
            }
            miniSpeaking = true;
            miniPaused = false;
            speakNextMini();
        }

        function nextMiniSentence() {
            if (miniChunks.length === 0) return;
            window.speechSynthesis.resume();
            window.speechSynthesis.cancel();
            if (miniCurrentIndex < miniChunks.length - 1) {
                miniCurrentIndex++;
            }
            miniSpeaking = true;
            miniPaused = false;
            speakNextMini();
        }

        function updateMiniPlayerUI() {
            const playSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>';
            const pauseSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>';
            if (miniSpeaking) {
                miniPlayer.classList.add('playing');
                if (miniPaused) {
                    miniPlayer.classList.remove('playing');
                    miniPlayBtn.innerHTML = playSvg;
                    miniPlayBtn.title = 'Lanjutkan';
                    miniStatusBadge.innerText = 'Jeda';
                    miniStatusBadge.style.color = 'var(--text-muted)';
                    miniStatusBadge.style.borderColor = 'var(--border-glass)';
                } else {
                    miniPlayBtn.innerHTML = pauseSvg;
                    miniPlayBtn.title = 'Jeda';
                    miniStatusBadge.innerText = `Membaca (${miniCurrentIndex + 1}/${miniChunks.length})`;
                    miniStatusBadge.style.color = 'var(--accent-success)';
                    miniStatusBadge.style.borderColor = 'var(--accent-success)';
                }
            } else {
                miniPlayer.classList.remove('playing');
                miniPlayBtn.innerHTML = playSvg;
                miniStatusBadge.innerText = 'Selesai';
                miniStatusBadge.style.color = 'var(--text-secondary)';
                miniStatusBadge.style.borderColor = 'var(--border-glass)';
            }
        }

        function closeMiniPlayer() {
            miniSpeaking = false;
            miniPaused = false;
            window.speechSynthesis.resume();
            window.speechSynthesis.cancel();
            miniPlayer.classList.remove('active');
            miniPlayer.classList.remove('playing');
            miniPlayer.setAttribute('aria-hidden', 'true');
            miniChunks = [];
        }
    </script>
    @endif

    <script>
        // ─── Session timeout warning ─────────────────────────
        @if (session('auth_role'))
        (function() {
            const SESSION_LIFETIME = {{ config('session.lifetime', 120) }} * 60 * 1000;
            const WARNING_TIME = 5 * 60 * 1000;
            let timeoutId = null;
            let warningId = null;

            function resetTimers() {
                if (timeoutId) clearTimeout(timeoutId);
                if (warningId) clearTimeout(warningId);

                warningId = setTimeout(() => {
                    const toast = document.createElement('div');
                    toast.id = 'session-toast';
                    toast.style.cssText = 'position:fixed;bottom:80px;left:50%;transform:translateX(-50%);z-index:999999;background:#ffffff;border:1px solid #b8860b;color:#000;padding:12px 20px;border-radius:12px;box-shadow:0 10px 40px rgba(0,0,0,0.2);display:flex;align-items:center;gap:12px;font-size:0.85rem;max-width:90%;width:400px;';
                    toast.innerHTML = '<span>Sesi Anda akan segera berakhir karena tidak ada aktivitas.</span><button onclick="window.location.href=\'/login\'" style="background:#b8860b;border:none;color:#000;padding:6px 14px;border-radius:8px;cursor:pointer;font-weight:600;white-space:nowrap;">Login Ulang</button>';
                    document.body.appendChild(toast);
                }, SESSION_LIFETIME - WARNING_TIME);

                timeoutId = setTimeout(() => {
                    window.location.href = '/login';
                }, SESSION_LIFETIME);
            }

            ['click', 'keydown', 'scroll', 'mousemove', 'touchstart'].forEach(ev => {
                document.addEventListener(ev, () => {
                    const toast = document.getElementById('session-toast');
                    if (toast) toast.remove();
                    resetTimers();
                });
            });

            resetTimers();
        })();
        @endif

        // ─── PWA Service Worker ─────────────────────────────
        // Pakai path /service-worker.js (dilayani Laravel, no-store) karena
        // /sw.js yang dulu file static sudah di-cache Cloudflare sebagai
        // immutable dan bertahan lama di edge; path baru dijamin bebas cache.
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/service-worker.js');
        }
    </script>
    @stack('scripts')
</body>
</html>
