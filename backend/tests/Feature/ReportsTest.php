<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Reports;
use App\Support\ProjectMockData;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    public function test_reports_page_renders_successfully(): void
    {
        Livewire::test(Reports::class)
            ->assertStatus(200)
            ->assertSee('EVM Performance Reports')
            ->assertSee('Grand Horizon Tower')
            ->assertSee('Performance Breakdown');
    }

    public function test_clicking_project_row_opens_evm_pop_modal(): void
    {
        Livewire::test(Reports::class)
            ->assertSet('showProjectModal', false)
            ->call('openProjectModal', 'PRJ-001')
            ->assertSet('showProjectModal', true)
            ->assertSee('Grand Horizon Tower')
            ->assertSee('Parameter Utama EVM')
            ->assertSee('Indeks Kinerja & Analisis Varians')
            ->assertSee('Buka Detail Proyek Lengkap')
            ->call('closeProjectModal')
            ->assertSet('showProjectModal', false);
    }

    public function test_pages_render_after_adding_project_with_zero_spi(): void
    {
        ProjectMockData::create([
            'project_id' => 'PRJ-099',
            'project_name' => 'Proyek Tanpa Realisasi',
            'spk_number' => 'SPK-2026-099',
            'client' => 'PT Uji SPI Nol',
            'project_manager' => 'Andi Pratama',
            'location' => 'Jakarta',
            'contract_value' => 1000000,
            'start_date' => '2026-03-01',
            'bast_date' => '2026-12-31',
            'remaining_days' => 100,
            'progress' => 0,
            'cpi' => 1,
            'spi' => 0,
            'schedule_imported' => true,
            'acwp_imported' => false,
            'eac' => 1000000,
            'status' => 'ON TRACK',
            'termin_diterima' => 0,
            'last_updated' => '2026-03-01',
        ]);
        ProjectMockData::updateWeeklyProgress('PRJ-099', [[
            'week' => 1,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-07',
            'plan_pct' => 25,
            'cumulative_plan_pct' => 25,
            'actual_pct' => 0,
            'cumulative_actual_pct' => 0,
        ]]);

        Livewire::test(Dashboard::class)->assertStatus(200);
        Livewire::test(Reports::class)
            ->assertStatus(200)
            ->assertSee('Proyek Tanpa Realisasi')
            ->assertSee('25.00%');
    }
}
