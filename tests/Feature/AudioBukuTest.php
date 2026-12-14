<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AudioBuku;
use App\Models\PasswordResetToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AudioBukuTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_returns_200()
    {
        $response = $this->get('/');
        $response->assertStatus(200);
    }

    public function test_service_worker_served_by_laravel_with_no_cache()
    {
        foreach (['/service-worker.js', '/sw.js'] as $path) {
            $response = $this->get($path);

            $response->assertStatus(200)
                ->assertHeader('Content-Type', 'application/javascript')
                ->assertHeader('Pragma', 'no-cache')
                ->assertHeader('CDN-Cache-Control', 'no-store')
                ->assertSee('addEventListener', false)
                ->assertSee("indexOf('/storage/audio/')", false);

            $cacheControl = $response->headers->get('Cache-Control');
            $this->assertStringContainsString('no-cache', $cacheControl);
            $this->assertStringContainsString('must-revalidate', $cacheControl);
            $this->assertStringNotContainsString('immutable', $cacheControl);
            $this->assertStringNotContainsString('max-age=31536000', $cacheControl);
        }
    }

    public function test_catalog_page_returns_200()
    {
        AudioBuku::factory()->create();
        $response = $this->get('/katalog-audio');
        $response->assertStatus(200);
    }

    public function test_mini_player_only_renders_on_catalog_page()
    {
        AudioBuku::factory()->count(3)->create(['deskripsi' => str_repeat('Ini adalah teks buku yang cukup panjang. ', 40)]);

        $this->get('/katalog-audio')
            ->assertSee('id="mini-audio-player"', false)
            ->assertDontSee('book-description-tts');

        $book = AudioBuku::first();
        $this->get("/katalog-audio/{$book->id}")
            ->assertDontSee('id="mini-audio-player"', false);
    }

    public function test_player_and_mini_player_have_accessible_semantics()
    {
        AudioBuku::factory()->create([
            'judul' => 'Buku Aksesibel',
            'deskripsi' => 'Contoh paragraf untuk diuji aksesibilitas.',
            'file_audio' => 'tts',
            'audio_status' => 'completed',
        ]);
        $book = AudioBuku::first();

        $this->get('/katalog-audio')
            ->assertSee('id="mini-audio-player"', false)
            ->assertSee('aria-label="Pemutar audio mini"', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertSee('aria-live="polite"', false);

        $this->get(route('audio-books.play', $book->qr_token))
            ->assertSee('role="dialog"', false)
            ->assertSee('aria-modal="true"', false)
            ->assertSee('aria-label="Pengaturan Membaca"', false)
            ->assertSee('aria-live="polite"', false)
            ->assertSee('aria-atomic="true"', false);
    }

    public function test_reader_settings_modal_has_focus_trap_script()
    {
        $book = AudioBuku::factory()->create(['file_audio' => 'tts']);

        $this->get(route('audio-books.play', $book->qr_token))
            ->assertSee('e.shiftKey', false)
            ->assertSee('last.focus();', false);
    }

    public function test_catalog_page_has_seo_meta_and_canonical()
    {
        AudioBuku::factory()->create();

        $this->get('/katalog-audio')
            ->assertSee('<title>Read-Assist</title>', false)
            ->assertSee('rel="canonical" href="'.route('audio-books.index').'"', false)
            ->assertSee('name="robots" content="index, follow, max-image-preview:large"', false);
    }

    public function test_filtered_catalog_is_noindex()
    {
        AudioBuku::factory()->create();

        $this->get('/katalog-audio?search=foo&sort=judul')
            ->assertSee('name="robots" content="noindex, follow"', false);
    }

    public function test_book_detail_has_audio_object_schema()
    {
        $book = AudioBuku::factory()->create([
            'judul' => 'Novel Laut dan Cahaya',
            'penulis' => 'Siti Aminah',
            'kategori' => 'Fiksi',
            'deskripsi' => 'Kisah nelayan yang melawan badai demi keluarganya.',
            'audio_status' => 'completed',
        ]);

        $response = $this->get("/katalog-audio/{$book->id}");

        $response->assertStatus(200)
            ->assertSee('<title>Read-Assist</title>', false)
            ->assertSee('"@type":"AudioObject"', false)
            ->assertSee('"name":"Novel Laut dan Cahaya"', false)
            ->assertSee('"contentUrl":"'.route('audio.stream', $book->id).'"', false)
            ->assertSee('"encodingFormat":"audio/mpeg"', false);
    }

    public function test_sitemap_xml_lists_public_pages_and_books()
    {
        AudioBuku::factory()->count(2)->create();

        $response = $this->get('/sitemap.xml');

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<?xml version="1.0" encoding="UTF-8"?>', false)
            ->assertSee('<loc>'.route('home').'</loc>', false)
            ->assertSee('<loc>'.route('audio-books.index').'</loc>', false);

        foreach (AudioBuku::pluck('id') as $id) {
            $response->assertSee('<loc>'.route('katalog.show', $id).'</loc>', false);
        }
    }

    public function test_auth_pages_are_noindex()
    {
        $this->get('/login')
            ->assertSee('name="robots" content="noindex, nofollow"', false);

        $this->get('/register')
            ->assertSee('name="robots" content="noindex, nofollow"', false);

        $this->get('/lupa-password')
            ->assertSee('name="robots" content="noindex, nofollow"', false);
    }

    public function test_catalog_shows_empty_state()
    {
        $response = $this->get('/katalog-audio');
        $response->assertSee('Buku tidak ditemukan');
    }

    public function test_book_detail_page_returns_200()
    {
        $book = AudioBuku::factory()->create();
        $response = $this->get("/katalog-audio/{$book->id}");
        $response->assertStatus(200);
        $response->assertSee($book->judul);
    }

    public function test_login_page_returns_200()
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function test_register_page_returns_200()
    {
        $response = $this->get('/register');
        $response->assertStatus(200);
    }

    public function test_user_can_register()
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/user/dashboard');
        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
        $this->assertDatabaseMissing('admin', ['email' => 'test@example.com']);
    }

    public function test_registration_ignores_role_admin_payload()
    {
        $response = $this->post('/register', [
            'role' => 'admin',
            'name' => 'Penyerang',
            'email' => 'attacker@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/user/dashboard');
        $this->assertDatabaseHas('users', ['email' => 'attacker@example.com']);
        $this->assertDatabaseMissing('admin', ['email' => 'attacker@example.com']);

        $this->assertSame('user', session('auth_role'));
    }

    public function test_user_can_login()
    {
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
        ]);

        $response = $this->post('/login', [
            'role' => 'user',
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response->assertRedirect('/user/dashboard');
    }

    public function test_login_fails_with_wrong_password()
    {
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
        ]);

        $response = $this->post('/login', [
            'role' => 'user',
            'email' => $user->email,
            'password' => 'wrongpassword',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_profile_page_requires_auth()
    {
        $response = $this->get('/profile');
        $response->assertRedirect('/login');
    }

    public function test_404_page_is_custom()
    {
        $response = $this->get('/this-page-does-not-exist');
        $response->assertStatus(404);
    }

    public function test_read_assist_page_returns_200()
    {
        $response = $this->get('/read-assist');
        $response->assertStatus(200);
    }

    public function test_admin_dashboard_shows_real_stats()
    {
        Admin::create([
            'nama' => 'Admin Test',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
        ]);
        User::factory()->count(2)->create();
        AudioBuku::factory()->count(3)->create(['audio_status' => 'completed']);
        AudioBuku::factory()->count(1)->create(['audio_status' => 'pending']);
        AudioBuku::factory()->count(1)->create(['audio_status' => 'failed']);

        $this->post('/login', [
            'role' => 'admin',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        $response = $this->get('/admin/dashboard');
        $response->assertStatus(200);
        $response->assertSee('5'); // total books
        $response->assertSee('3'); // audio completed
        $response->assertSee('Ringkasan Audio');
        $response->assertSee('progres tersimpan');
    }

    public function test_user_dashboard_shows_real_stats()
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);

        AudioBuku::factory()->count(4)->create();
        AudioBuku::factory()->count(2)->create([
            'user_id' => $user->id,
            'audio_status' => 'completed',
        ]);

        $this->post('/login', [
            'role' => 'user',
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response = $this->get('/user/dashboard');
        $response->assertStatus(200);
        $response->assertSee('6'); // total books
        $response->assertSee('2'); // my uploads & completed
        $response->assertSee('Ringkasan Mendengar');
    }

    public function test_login_does_not_create_account_for_hardcoded_email()
    {
        // Backdoor lama: login dengan email hardcoded auto-membuat akun.
        // Setelah diperbaiki, login harus gagal & TIDAK membuat akun baru.
        $response = $this->post('/login', [
            'role' => 'user',
            'email' => 'muwarisin@gmail.com',
            'password' => 'Aris1234',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'muwarisin@gmail.com']);
    }

    public function test_login_is_rate_limited()
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);

        // throttle:5,1 → maksimal 5 percobaan per menit.
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'role' => 'user',
                'email' => $user->email,
                'password' => 'wrongpass',
            ]);
        }

        $response = $this->post('/login', [
            'role' => 'user',
            'email' => $user->email,
            'password' => 'wrongpass',
        ]);

        $response->assertStatus(429);
    }

    public function test_password_reset_token_expires()
    {
        $user = User::factory()->create();

        $token = PasswordResetToken::create([
            'email' => $user->email,
            'token' => 'expired-token-abc',
            'role' => 'user',
            'created_at' => now()->subMinutes(120), // lebih dari TTL (60 menit)
        ]);

        $response = $this->get('/reset-password/expired-token-abc');
        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
    }

    public function test_password_reset_token_is_valid_within_ttl()
    {
        $user = User::factory()->create();

        $token = PasswordResetToken::create([
            'email' => $user->email,
            'token' => 'fresh-token-abc',
            'role' => 'user',
            'created_at' => now(),
        ]);

        $response = $this->get('/reset-password/fresh-token-abc');
        $response->assertStatus(200);
    }

    public function test_owner_can_edit_and_update_their_own_book()
    {
        $user = User::factory()->create();
        $book = AudioBuku::factory()->create([
            'user_id' => $user->id,
            'judul' => 'Judul Awal',
        ]);

        $response = $this->withSession([
            'auth_id' => $user->id,
            'auth_role' => 'user',
            'auth_name' => $user->name,
        ])->get("/katalog-audio/{$book->id}/edit");

        $response->assertStatus(200);

        $updateResponse = $this->withSession([
            'auth_id' => $user->id,
            'auth_role' => 'user',
            'auth_name' => $user->name,
        ])->put("/katalog-audio/{$book->id}", [
            'title' => 'Judul Baru Diubah',
            'description' => 'Deskripsi baru',
        ]);

        $updateResponse->assertRedirect("/katalog-audio/{$book->id}");
        $this->assertDatabaseHas('audio_buku', [
            'id' => $book->id,
            'judul' => 'Judul Baru Diubah',
        ]);
    }

    public function test_non_owner_cannot_edit_book()
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $book = AudioBuku::factory()->create([
            'user_id' => $owner->id,
            'judul' => 'Judul Milik Owner',
        ]);

        $response = $this->withSession([
            'auth_id' => $otherUser->id,
            'auth_role' => 'user',
            'auth_name' => $otherUser->name,
        ])->get("/katalog-audio/{$book->id}/edit");

        $response->assertRedirect("/katalog-audio/{$book->id}");
        $response->assertSessionHasErrors('audio');
    }

    public function test_book_management_routes_require_auth()
    {
        $book = AudioBuku::factory()->create();

        $response = $this->get("/katalog-audio/{$book->id}/edit");
        $response->assertRedirect('/login');

        $response = $this->get('/katalog-audio/tambah');
        $response->assertRedirect('/login');

        $response = $this->get('/user/tambah-buku');
        $response->assertRedirect('/login');
    }

    public function test_dashboard_routes_require_auth()
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');

        $this->get('/user/dashboard')->assertRedirect('/login');
    }

    public function test_user_cannot_access_admin_dashboard()
    {
        $user = User::factory()->create();

        $response = $this->withSession([
            'auth_id' => $user->id,
            'auth_role' => 'user',
            'auth_name' => $user->name,
        ])->get('/admin/dashboard');

        $response->assertRedirect('/');
    }

    public function test_admin_cannot_access_user_dashboard()
    {
        Admin::create([
            'nama' => 'Admin Test',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
        ]);

        $response = $this->withSession([
            'auth_id' => 1,
            'auth_role' => 'admin',
            'auth_name' => 'Admin Test',
        ])->get('/user/dashboard');

        $response->assertRedirect('/');
    }

    public function test_qr_guest_can_access_own_book_progress()
    {
        $book = AudioBuku::factory()->create(['qr_token' => 'scan-token-abc']);

        $this->withSession([
            'qr_restricted_token' => $book->qr_token,
            'qr_strict' => true,
        ])->get("/scan/book/{$book->qr_token}");

        $response = $this->withSession([
            'qr_restricted_token' => $book->qr_token,
            'qr_strict' => true,
        ])->get("/progress/{$book->id}");

        $response->assertStatus(200);
    }

    public function test_qr_guest_cannot_access_other_books_progress()
    {
        $scannedBook = AudioBuku::factory()->create(['qr_token' => 'scan-token-abc']);
        $otherBook = AudioBuku::factory()->create(['qr_token' => 'other-token-def']);

        $this->withSession([
            'qr_restricted_token' => $scannedBook->qr_token,
            'qr_strict' => true,
        ])->get("/scan/book/{$scannedBook->qr_token}");

        $response = $this->withSession([
            'qr_restricted_token' => $scannedBook->qr_token,
            'qr_strict' => true,
        ])->get("/progress/{$otherBook->id}");

        $response->assertRedirect("/katalog-audio/{$scannedBook->id}");
    }

    public function test_qr_guest_cannot_sync_other_books_progress()
    {
        $scannedBook = AudioBuku::factory()->create(['qr_token' => 'scan-token-abc']);
        $otherBook = AudioBuku::factory()->create(['qr_token' => 'other-token-def']);

        $this->withSession([
            'qr_restricted_token' => $scannedBook->qr_token,
            'qr_strict' => true,
        ])->get("/scan/book/{$scannedBook->qr_token}");

        $response = $this->withSession([
            'qr_restricted_token' => $scannedBook->qr_token,
            'qr_strict' => true,
        ])->post("/progress/sync/{$otherBook->id}", [
            'sentence_index' => 10,
            'completed' => false,
        ]);

        $response->assertRedirect("/katalog-audio/{$scannedBook->id}");
    }

    public function test_katalog_show_displays_processing_download_placeholder_and_tunanetra_mode_when_audio_processing()
    {
        $book = AudioBuku::factory()->create([
            'audio_status' => 'processing',
            'file_audio' => 'tts',
        ]);

        $response = $this->get("/katalog-audio/{$book->id}");

        $response->assertStatus(200);
        $response->assertSee('Download MP3 (Diproses...)');
        $response->assertSee('Buka Mode Tunanetra');
    }

    public function test_katalog_show_displays_download_mp3_link_when_audio_is_ready()
    {
        $book = AudioBuku::factory()->create([
            'audio_status' => 'completed',
            'file_audio' => 'audio/1/full.mp3',
        ]);

        $response = $this->get("/katalog-audio/{$book->id}");

        $response->assertStatus(200);
        $response->assertSee('Download MP3');
        $response->assertSee(route('audio.stream', $book), false);
    }
}
