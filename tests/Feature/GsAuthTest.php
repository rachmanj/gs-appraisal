<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GsAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_admin_user_seeder_creates_admin_account(): void
    {
        $this->seed(\Database\Seeders\AdminUserSeeder::class);

        $user = User::where('username', 'rachmanj')->first();

        $this->assertNotNull($user);
        $this->assertSame('admin', $user->role);
    }

    public function test_login_with_username_succeeds(): void
    {
        $this->makeAdmin();

        $response = $this->post('/login', [
            'username' => 'rachmanj',
            'password' => 'secret-123',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_login_with_wrong_password_fails(): void
    {
        $this->makeAdmin();

        $response = $this->post('/login', [
            'username' => 'rachmanj',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_login_dengan_sandi_salah_menampilkan_pesan_galat(): void
    {
        $this->makeAdmin();

        $response = $this->followingRedirects()->from('/login')->post('/login', [
            'username' => 'rachmanj',
            'password' => 'salah',
        ]);

        $response->assertSee('Username atau kata sandi salah.');
        $this->assertSame(
            2,
            substr_count($response->getContent(), 'Username atau kata sandi salah.'),
            'Galat harus tampil dari layout dan dari blok login.'
        );
    }

    public function test_home_requires_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_dibatasi_setelah_terlalu_banyak_percobaan(): void
    {
        $this->makeAdmin();

        $response = null;
        for ($i = 1; $i <= 6; $i++) {
            $response = $this->post('/login', [
                'username' => 'rachmanj',
                'password' => 'wrong-password',
            ]);
        }

        $response->assertRedirect('/login');
        $this->assertGuest();
        $response->assertSessionHasErrors('username');
        $this->assertStringContainsString(
            'Terlalu banyak',
            implode(' ', session('errors')->all()),
        );
    }

    public function test_staff_is_forbidden_from_master_page(): void
    {
        $staff = $this->makeStaff();

        $this->actingAs($staff)
            ->get('/years/2025')
            ->assertForbidden();

        $this->actingAs($staff)
            ->get('/years/2025/kpi/1/edit')
            ->assertForbidden();
    }

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'Rachman Yulikiswanto',
            'username' => 'rachmanj',
            'email' => null,
            'role' => 'admin',
            'password' => 'secret-123',
        ]);
    }

    private function makeStaff(): User
    {
        return User::create([
            'name' => 'Staff Satu',
            'username' => 'staff1',
            'email' => null,
            'role' => 'staff',
            'password' => 'secret-123',
        ]);
    }
}
