<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GsPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_guest_redirected_to_login(): void
    {
        $this->get('/akun/kata-sandi')->assertRedirect('/login');
    }

    public function test_authenticated_user_can_open_page(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->get('/akun/kata-sandi')
            ->assertOk()
            ->assertSee('Kata Sandi Saat Ini');
    }

    public function test_layout_memuat_tautan_ubah_kata_sandi(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('Ubah Kata Sandi')
            ->assertSee(route('account.password.edit'));
    }

    public function test_current_password_salah_ditolak_dan_hash_tidak_berubah(): void
    {
        $user = $this->makeUser();
        $originalHash = $user->password;

        $this->actingAs($user)
            ->from(route('account.password.edit'))
            ->put('/akun/kata-sandi', [
                'current_password' => 'salah-sandi',
                'password' => 'sandi-baru-123',
                'password_confirmation' => 'sandi-baru-123',
            ])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHasErrors('current_password');

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_konfirmasi_tidak_cocok_ditolak_dan_hash_tidak_berubah(): void
    {
        $user = $this->makeUser();
        $originalHash = $user->password;

        $this->actingAs($user)
            ->from(route('account.password.edit'))
            ->put('/akun/kata-sandi', [
                'current_password' => 'secret-123',
                'password' => 'sandi-baru-123',
                'password_confirmation' => 'sandi-lain-456',
            ])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHasErrors('password');

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_kata_sandi_kurang_dari_8_karakter_ditolak(): void
    {
        $user = $this->makeUser();
        $originalHash = $user->password;

        $this->actingAs($user)
            ->from(route('account.password.edit'))
            ->put('/akun/kata-sandi', [
                'current_password' => 'secret-123',
                'password' => 'pendek',
                'password_confirmation' => 'pendek',
            ])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHasErrors('password');

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_ganti_kata_sandi_berhasil(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)
            ->put('/akun/kata-sandi', [
                'current_password' => 'secret-123',
                'password' => 'sandi-baru-123',
                'password_confirmation' => 'sandi-baru-123',
            ]);

        $response->assertRedirect(route('account.password.edit'));
        $response->assertSessionHas('status', 'Kata sandi berhasil diperbarui.');

        $fresh = $user->fresh();

        $this->assertTrue(Hash::check('sandi-baru-123', $fresh->password));
        $this->assertFalse(Hash::check('secret-123', $fresh->password));
        $this->assertAuthenticated();
    }

    private function makeUser(): User
    {
        return User::create([
            'name' => 'Pegawai Satu',
            'username' => 'pegawai1',
            'email' => null,
            'role' => 'staff',
            'password' => 'secret-123',
        ]);
    }
}
