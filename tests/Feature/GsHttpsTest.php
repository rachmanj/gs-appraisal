<?php

namespace Tests\Feature;

use Tests\TestCase;

class GsHttpsTest extends TestCase
{
    public function test_login_form_uses_https_scheme_when_behind_forwarded_proto_proxy(): void
    {
        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '203.0.113.7',
        ])->get('/login');

        $response->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString('https://', $html);
        $this->assertStringContainsString('action="https://', $html);
        $this->assertStringNotContainsString('action="http://', $html);
    }

    public function test_app_js_handles_network_failure_and_expired_session_on_cell_submit(): void
    {
        $js = file_get_contents(public_path('js/app.js'));

        $this->assertStringContainsString('Gagal menyimpan. Periksa koneksi lalu coba lagi.', $js);
        $this->assertStringContainsString('Sesi kedaluwarsa, muat ulang halaman.', $js);
    }
}
