<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_page_has_topbar_theme_modal_and_nav(): void
    {
        $year = $this->makeYear('open');
        $this->makeKpi($year->id, 'Day');
        $admin = $this->makeUser('admin', 'rachmanj');

        $response = $this->actingAs($admin)->get("/years/{$year->year}/matriks");

        $response->assertOk();
        $response->assertSee('data-theme');
        $response->assertSee('data-cell-modal');
        $response->assertSee('class="topbar"', false);
        $response->assertSee('id="topbar"', false);
        $response->assertSee('Beranda');
        $response->assertSee('Matriks');
        $response->assertSee('Ringkasan');
        $response->assertSee('Riwayat');
        $response->assertSee('aria-label="Ganti ke mode gelap"', false);

        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString('.topbar', $css);
        $this->assertStringContainsString('position: fixed', $css);
    }

    public function test_modal_body_css_hides_scrollbar(): void
    {
        $css = file_get_contents(public_path('css/app.css'));

        $this->assertStringContainsString('scrollbar-width: none', $css);
        $this->assertStringContainsString('.modal-body::-webkit-scrollbar', $css);
    }

    public function test_staff_matrix_has_no_master_link_but_has_riwayat(): void
    {
        $year = $this->makeYear('open');
        $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)->get("/years/{$year->year}/matriks");

        $response->assertOk();
        $response->assertDontSee('Master');
        $response->assertSee('Riwayat');
    }

    public function test_modal_fragment_has_no_layout_and_realisasi_input(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)->get("/kpi/{$kpi->id}/bulan/1?modal=1");

        $response->assertOk();
        $response->assertDontSee('<!DOCTYPE', false);
        $response->assertDontSee('<html', false);
        $response->assertSee('name="realisasi"', false);
    }

    public function test_modal_fragment_month_satuan_uses_realisasi_month(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Month');
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)->get("/kpi/{$kpi->id}/bulan/1?modal=1");

        $response->assertOk();
        $response->assertSee('name="realisasi_month"', false);
    }

    public function test_cell_modal_uses_tabs_markup_without_hidden(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)->get("/kpi/{$kpi->id}/bulan/1?modal=1");

        $response->assertOk();
        $response->assertSee('role="tablist"', false);
        $response->assertSee('role="tab"', false);
        $response->assertSee('id="tab-form"', false);
        $response->assertSee('id="tab-bukti"', false);
        $response->assertSee('id="tab-riwayat"', false);
        $response->assertSee('id="panel-form"', false);
        $response->assertSee('id="panel-bukti"', false);
        $response->assertSee('id="panel-riwayat"', false);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/role="tabpanel"[^>]*id="panel-(form|bukti|riwayat)"/', $html);
        $this->assertDoesNotMatchRegularExpression('/role="tabpanel"[^>]*\bhidden\b/', $html);
    }

    public function test_tabs_js_and_modal_overflow_css_present(): void
    {
        $js = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString('data-tabs', $js);

        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString('.modal-body::-webkit-scrollbar', $css);
        $this->assertStringContainsString('.modal {', $css);
        $this->assertStringContainsString('overflow: hidden', $css);
    }

    public function test_cell_full_page_still_renders_doctype(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)->get("/kpi/{$kpi->id}/bulan/1");

        $response->assertOk();
        $response->assertSee('<!DOCTYPE', false);
    }

    public function test_matrix_sticky_columns_disabled_in_mobile_media_query(): void
    {
        $css = file_get_contents(public_path('css/app.css'));

        $mediaPos = strpos($css, '@media (max-width: 860px)');
        $staticPos = strpos($css, 'position: static', $mediaPos);

        $this->assertNotFalse($mediaPos);
        $this->assertNotFalse($staticPos);
        $this->assertGreaterThan($mediaPos, $staticPos, '.cat/.plan harus position: static di dalam blok media query');
    }

    public function test_matrix_page_uses_wide_main_and_other_pages_do_not(): void
    {
        $year = $this->makeYear('open');
        $this->makeKpi($year->id, 'Day');
        $admin = $this->makeUser('admin', 'rachmanj');

        $matrix = $this->actingAs($admin)->get("/years/{$year->year}/matriks");
        $matrix->assertOk();
        $matrix->assertSee('<main class="wide"', false);

        $summary = $this->actingAs($admin)->get("/years/{$year->year}/ringkasan");
        $summary->assertOk();
        $summary->assertDontSee('<main class="wide"', false);

        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString('main.wide { max-width: none;', $css);
    }

    public function test_matrix_and_login_markup_leak_no_raw_hex(): void
    {
        $login = $this->get('/login');
        $login->assertOk();
        $login->assertDontSee('#0f766e');
        $login->assertDontSee('#f4f6f9');

        $year = $this->makeYear('open');
        $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff', 'staff1');

        $matrix = $this->actingAs($staff)->get("/years/{$year->year}/matriks");
        $matrix->assertOk();
        $matrix->assertDontSee('#0f766e');
        $matrix->assertDontSee('#f4f6f9');

        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString(':root', $css);
        $this->assertStringContainsString('--accent:', $css);
        $this->assertStringContainsString('[data-theme="dark"]', $css);
    }

    public function test_mobile_menu_css_hides_desktop_nav_in_media_query(): void
    {
        $css = file_get_contents(public_path('css/app.css'));

        $this->assertStringContainsString('@media (max-width: 860px)', $css);
        $this->assertStringContainsString('.topbar nav.topbar-nav', $css);
        $this->assertStringContainsString('display: none', $css);

        $mediaPos = strpos($css, '@media (max-width: 860px)');
        $navPos = strpos($css, '.topbar nav.topbar-nav', $mediaPos);

        $this->assertNotFalse($mediaPos);
        $this->assertNotFalse($navPos);
        $this->assertGreaterThan($mediaPos, $navPos, '.topbar nav.topbar-nav harus berada di dalam blok media query');
    }

    public function test_login_and_matrix_pages_load_versioned_assets(): void
    {
        $login = $this->get('/login');
        $login->assertOk();
        $login->assertSee('css/app.css?v=', false);
        $login->assertSee('js/app.js?v=', false);

        $year = $this->makeYear('open');
        $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff', 'staff1');

        $matrix = $this->actingAs($staff)->get("/years/{$year->year}/matriks");
        $matrix->assertOk();
        $matrix->assertSee('css/app.css?v=', false);
        $matrix->assertSee('js/app.js?v=', false);
    }

    public function test_matrix_page_uses_category_tabs_without_hidden_panels(): void
    {
        $year = $this->makeYear('open');
        $catA = KpiCategory::create(['year_id' => $year->id, 'name' => 'Div Performance', 'sort' => 1]);
        $catB = KpiCategory::create(['year_id' => $year->id, 'name' => 'People & Culture', 'sort' => 2]);

        foreach ([$catA, $catB] as $i => $category) {
            Kpi::create([
                'year_id' => $year->id,
                'category_id' => $category->id,
                'sort' => 1,
                'plan_activity' => 'KPI '.($i + 1),
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target_number' => 5,
                'target_month' => null,
                'is_active' => true,
            ]);
        }

        $admin = $this->makeUser('admin', 'rachmanj');

        $response = $this->actingAs($admin)->get("/years/{$year->year}/matriks");

        $response->assertOk();
        $response->assertSee('data-tabs', false);
        $response->assertSee('role="tablist"', false);

        $html = $response->getContent();
        $this->assertSame(2, substr_count($html, 'role="tab"'));
        $this->assertSame(2, substr_count($html, 'role="tabpanel"'));
        $this->assertMatchesRegularExpression('/role="tabpanel"[^>]*id="mpanel-/', $html);
        $this->assertDoesNotMatchRegularExpression('/role="tabpanel"[^>]*\bhidden\b/', $html);

        $response->assertDontSee('>Kategori</th>', false);
        $response->assertDontSee('class="cat"', false);

        $css = file_get_contents(public_path('css/app.css'));
        $this->assertMatchesRegularExpression('/\.no\s*\{[^}]*left:\s*0\s*;/', $css);
        $this->assertMatchesRegularExpression('/\.plan\s*\{[^}]*left:\s*44px\s*;/', $css);
    }

    public function test_matrix_number_column_restarts_per_category_table(): void
    {
        $year = $this->makeYear('open');
        $catA = KpiCategory::create(['year_id' => $year->id, 'name' => 'Div Performance', 'sort' => 1]);
        $catB = KpiCategory::create(['year_id' => $year->id, 'name' => 'People & Culture', 'sort' => 2]);

        foreach ([$catA, $catB] as $category) {
            for ($i = 1; $i <= 2; $i++) {
                Kpi::create([
                    'year_id' => $year->id,
                    'category_id' => $category->id,
                    'sort' => $i,
                    'plan_activity' => 'KPI '.$i,
                    'satuan' => 'Day',
                    'indikator' => 'A(-)',
                    'target_number' => 5,
                    'target_month' => null,
                    'is_active' => true,
                ]);
            }
        }

        $admin = $this->makeUser('admin', 'rachmanj');

        $response = $this->actingAs($admin)->get("/years/{$year->year}/matriks");

        $response->assertOk();
        $response->assertSee('>No</th>', false);

        $html = $response->getContent();
        $this->assertSame(2, substr_count($html, '<td class="no">1</td>'));
        $this->assertSame(2, substr_count($html, '<td class="no">2</td>'));
    }

    public function test_bukti_panel_markup_has_paste_help_and_ready_list(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)->get("/kpi/{$kpi->id}/bulan/1?modal=1");

        $response->assertOk();
        $response->assertSee('Pilih file, atau tempel (Ctrl+V) gambar/screenshot di sini.');
        $response->assertSee('Siap diunggah');
        $response->assertSee('data-evidence-paste-list', false);
        $response->assertSee('data-evidence-paste-zone', false);
        $response->assertSee('tabindex="0"', false);
        $response->assertSee('role="status"', false);
    }

    public function test_app_js_has_paste_handler_for_evidence_form(): void
    {
        $js = file_get_contents(public_path('js/app.js'));

        $this->assertStringContainsString('data-evidence-form', $js);
        $this->assertStringContainsString('paste', $js);
        $this->assertStringContainsString('data-tab-panel="bukti"', $js);
        $this->assertStringContainsString('clipboardData', $js);
        $this->assertStringContainsString('DataTransfer', $js);
    }

    public function test_tab_focus_ring_only_shows_on_keyboard_focus(): void
    {
        $css = file_get_contents(public_path('css/app.css'));

        $this->assertStringContainsString('.tab:focus-visible', $css);
        $this->assertStringNotContainsString('.tab:focus {', $css);
        $this->assertMatchesRegularExpression('/\.tab:focus-visible\s*\{\s*outline:\s*2px solid var\(--accent\);\s*outline-offset:\s*2px;\s*\}/', $css);
        $this->assertMatchesRegularExpression('/\.tab:focus:not\(:focus-visible\)\s*\{\s*outline:\s*(none|0)\s*;\s*\}/', $css);
    }

    public function test_app_js_names_unnamed_paste_files_tempel(): void
    {
        $js = file_get_contents(public_path('js/app.js'));

        $this->assertStringContainsString("'tempel-'", $js);
        $this->assertStringContainsString('makePasteName', $js);
    }

    public function test_app_js_persists_active_matrix_tab_via_session_storage(): void
    {
        $js = file_get_contents(public_path('js/app.js'));

        $this->assertStringContainsString('gs-matrix-tab', $js);
        $this->assertStringContainsString('sessionStorage', $js);
        $this->assertStringContainsString('mtab-', $js);
        $this->assertStringContainsString('if (!initial)', $js);
    }

    public function test_evidence_btn_css_uses_strong_selector_with_accent_color(): void
    {
        $css = file_get_contents(public_path('css/app.css'));

        $this->assertStringContainsString('table.matrix td a.evidence-btn', $css);

        $selectorPos = strpos($css, 'table.matrix td a.evidence-btn');
        $this->assertNotFalse($selectorPos);
        $this->assertStringContainsString('color: var(--accent)', substr($css, $selectorPos, 400));
    }

    public function test_focus_ring_suppressed_after_modal_close_via_keyboard(): void
    {
        $js = file_get_contents(public_path('js/app.js'));

        $this->assertStringContainsString('pointerdown', $js);
        $this->assertStringContainsString('e.detail === 0', $js);
        $this->assertStringContainsString('restoreFocus', $js);

        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString('table.matrix td a:focus:not(:focus-visible)', $css);
    }

    public function test_error_panel_lives_outside_modal_body_and_js_uses_live_lookup(): void
    {
        $blade = file_get_contents(resource_path('views/layouts/app.blade.php'));
        $errorsPos = strpos($blade, 'id="cell-modal-errors"');
        $bodyPos = strpos($blade, 'id="cell-modal-body"');
        $this->assertNotFalse($errorsPos);
        $this->assertNotFalse($bodyPos);
        $this->assertLessThan($bodyPos, $errorsPos, 'cell-modal-errors harus berada sebelum cell-modal-body');

        $js = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString('function errorsEl()', $js);
        $this->assertStringContainsString('res.status === 413', $js);

        $dockerfile = file_get_contents(base_path('deploy/Dockerfile'));
        $this->assertStringContainsString('upload_max_filesize = 12M', $dockerfile);
    }

    private function makeYear(string $status): AppraisalYear
    {
        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return AppraisalYear::create([
            'division_id' => $division->id,
            'year' => 2026,
            'status' => $status,
        ]);
    }

    private function makeKpi(int $yearId, string $satuan): Kpi
    {
        $category = KpiCategory::firstOrCreate(
            ['year_id' => $yearId, 'name' => 'Div Performance'],
            ['sort' => 1]
        );

        return Kpi::create([
            'year_id' => $yearId,
            'category_id' => $category->id,
            'sort' => 1,
            'plan_activity' => 'KPI Uji',
            'satuan' => $satuan,
            'indikator' => 'A(-)',
            'target_number' => $satuan === 'Month' ? null : 5,
            'target_month' => $satuan === 'Month' ? 3 : null,
            'is_active' => true,
        ]);
    }

    private function makeUser(string $role, string $username): User
    {
        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'email' => null,
            'role' => $role,
            'division_id' => $role === 'admin' ? null : $division->id,
            'password' => 'secret-123',
        ]);
    }
}
