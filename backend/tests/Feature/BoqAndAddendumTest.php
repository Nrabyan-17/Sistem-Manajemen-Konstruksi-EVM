<?php

namespace Tests\Feature;

use App\Livewire\ProjectDetail;
use App\Support\ProjectMockData;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BoqAndAddendumTest extends TestCase
{
    public function test_boq_tab_renders_actions_and_summary_cards(): void
    {
        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->assertStatus(200)
            ->assertSee('+ Addendum Biaya')
            ->assertSee('+ Addendum Waktu')
            ->assertSee('RAB Awal (Baseline BAC)')
            ->assertSee('Addendum Biaya (Item Baru)')
            ->assertSee('Rp 2.300.000.000')
            ->assertSee('+Rp 1.500.000.000')
            ->assertDontSee('Rp 2,3 Miliar')
            ->assertDontSee('+Rp 1,5 Miliar')
            ->assertSee('Addendum Waktu (EOT)');
    }

    public function test_input_rab_item_adds_to_boq_table(): void
    {
        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->set('newRabItem', 'Pemasangan Plafon Gypsum')
            ->set('newRabSatuan', 'm²')
            ->set('newRabVolume', 500)
            ->set('newRabHargaSatuan', 120000)
            ->call('submitRabItem')
            ->assertDispatched('rab-item-saved')
            ->assertSee('Pemasangan Plafon Gypsum')
            ->assertSee('500')
            ->assertSee('m²');
    }

    public function test_input_addendum_cost_updates_addendum_and_risk(): void
    {
        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->set('addendumContractNo', 'ADD-01/SPK-2026/001')
            ->set('addendumTitle', 'Pekerjaan Retaining Wall Tambahan')
            ->set('addendumValue', 2500000000)
            ->set('addendumDesc', 'Tambahan penguatan dinding penahan tanah')
            ->call('submitAddendumCost')
            ->assertDispatched('addendum-cost-saved')
            ->assertSee('ADD-01/SPK-2026/001')
            ->assertSee('Pekerjaan Retaining Wall Tambahan')
            ->assertSee('BIAYA (COST)');
    }

    public function test_addendum_cost_modal_has_automatic_fields_and_supports_pdf_upload(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001']);

        // Check that opening addendum cost modal auto-fills default title and contract no
        $component->call('openAddendumCostModal')
            ->assertSet('addendumTitle', 'Add tambah kurang volume')
            ->assertSee('Add tambah kurang volume')
            ->assertSee('Upload PDF RAB Addendum')
            ->assertSee('Upload PDF Time Schedule Addendum')
            ->assertSee('Grand Horizon Tower')
            ->assertSee('Tgl Kontrak')
            ->assertSee('Tgl BAST')
            ->assertSee('Nilai Kontrak');

        // Create a fake PDF upload
        $file = \Illuminate\Http\UploadedFile::fake()->create('rab_addendum_v1.pdf', 150, 'application/pdf');
        $timeScheduleFile = \Illuminate\Http\UploadedFile::fake()->create('ts_addendum_v1.pdf', 120, 'application/pdf');
        $component->set('addendumRabFile', $file)
            ->set('addendumTsFile', $timeScheduleFile)
            ->set('addendumValue', 750000000)
            ->call('submitAddendumCost')
            ->assertDispatched('addendum-cost-saved')
            ->assertSee('Add tambah kurang volume');

        $addendums = $component->get('addendums');
        $lastAddendum = end($addendums);
        $this->assertEquals('Add tambah kurang volume', $lastAddendum['title']);
        $this->assertEquals(750000000, $lastAddendum['value']);
        $this->assertEquals('rab_addendum_v1.pdf', $lastAddendum['attachment']);
        $this->assertEquals('ts_addendum_v1.pdf', $lastAddendum['time_schedule_attachment']);
    }

    public function test_input_addendum_time_updates_bast_date_and_remaining_days(): void
    {
        $pdfFile = \Illuminate\Http\UploadedFile::fake()->create('surat_permohonan_eot.pdf', 80, 'application/pdf');

        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->call('openAddendumTimeModal')
            ->assertSee('Unggah Dokumen Pendukung Addendum Waktu (.pdf)')
            ->set('addDays', 45)
            ->set('timeTitle', 'EOT Cuaca Ekstrem')
            ->set('timeReason', 'Hujan ekstrem berkepanjangan menghambat pekerjaan struktur')
            ->set('addendumTimePdfFile', $pdfFile)
            ->call('submitAddendumTime')
            ->assertDispatched('addendum-time-saved')
            ->assertSee('+45 Hari')
            ->assertSee('EOT Cuaca Ekstrem')
            ->assertSee('WAKTU (EOT)');

        $this->assertEquals(45, $component->get('totalDaysAdded'));
        $this->assertNotEmpty($component->get('effectiveBastDate'));

        $addendums = $component->get('addendums');
        $last = end($addendums);
        $this->assertEquals('surat_permohonan_eot.pdf', $last['attachment'] ?? null);
    }

    public function test_only_pending_addendum_can_be_edited(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-002'])
            ->call('openEditAddendumModal', 0);

        $component->assertSet('showEditAddendumModal', false);

        $component->set('addendumTitle', 'Pending Addendum')
            ->set('addendumValue', 100000)
            ->set('addendumDesc', 'Pending')
            ->call('submitAddendumCost');

        $component->call('openEditAddendumModal', count($component->get('addendums')) - 1)
            ->assertSet('showEditAddendumModal', true)
            ->set('editAddendumTitle', 'Pending Addendum Diperbarui')
            ->call('updateAddendum')
            ->assertSet('showEditAddendumModal', false)
            ->assertSet('addendums.' . (count($component->get('addendums')) - 1) . '.title', 'Pending Addendum Diperbarui');
    }

    public function test_submit_weekly_progress_calculates_deviasi_and_saves(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->set('inputWeekNumber', 26)
            ->set('inputPlanPct', 2.00)
            ->set('inputActualPct', 2.50)
            ->assertSee('Deviasi Mingguan:')
            ->call('submitWeeklyProgress')
            ->assertDispatched('weekly-progress-saved');

        $progressList = $component->get('weeklyProgress');
        $lastItem = end($progressList);
        $this->assertEquals(26, $lastItem['week']);
        $this->assertEquals(2.00, $lastItem['plan_pct']);
        $this->assertEquals(2.50, $lastItem['actual_pct']);
        $this->assertEquals(-0.50, $lastItem['deviasi']);
    }

    public function test_manual_weekly_progress_cannot_push_plan_or_actual_cumulative_over_one_hundred(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->set('inputWeekNumber', 26)
            ->set('inputPlanPct', 30)
            ->set('inputActualPct', 30);
        $originalCount = count($component->get('weeklyProgress'));

        $component->call('submitWeeklyProgress')
            ->assertHasErrors(['inputPlanPct', 'inputActualPct'])
            ->assertNotDispatched('weekly-progress-saved');

        $this->assertCount($originalCount, $component->get('weeklyProgress'));
    }

    public function test_weekly_report_import_rejects_cumulative_percentages_over_one_hundred(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->set('importPreviewRows', [[
                'week' => 26,
                'start_date' => '2026-07-06',
                'end_date' => '2026-07-12',
                'plan_pct' => 30,
                'actual_pct' => 30,
                'deviasi' => 0,
            ]]);
        $originalCount = count($component->get('weeklyProgress'));

        $component->call('processWeeklyImport')
            ->assertHasErrors('weeklyImportFile')
            ->assertNotDispatched('weekly-progress-saved');

        $this->assertCount($originalCount, $component->get('weeklyProgress'));
    }

    public function test_weekly_actual_progress_can_be_edited_and_recalculates_project_progress(): void
    {
        ProjectMockData::update('PRJ-001', ['schedule_imported' => true]);

        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->assertSee('Realisasi Minggu Ini (%)')
            ->call('openEditWeeklyProgressModal', 1)
            ->assertSet('showEditWeeklyProgressModal', true)
            ->set('editWeeklyActualPct', '1.00')
            ->call('updateWeeklyProgressActual')
            ->assertSet('showEditWeeklyProgressModal', false)
            ->assertDispatched('weekly-progress-updated')
            ->assertSet('weeklyProgress.0.actual_pct', 1.0)
            ->assertSet('weeklyProgress.0.cumulative_actual_pct', 1.0)
            ->assertSet('weeklyProgress.1.cumulative_actual_pct', 1.9)
            ->assertSet('project.progress', 75.55)
            ->assertSet('sCurveBcwp.0', 125000000);

        $reloaded = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001']);
        $this->assertSame(75.55, $reloaded->get('project')['progress']);
        $this->assertSame(1.0, $reloaded->get('weeklyProgress')[0]['actual_pct']);
    }

    public function test_weekly_actual_edit_cannot_raise_total_progress_over_one_hundred_percent(): void
    {
        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->call('openEditWeeklyProgressModal', 25)
            ->set('editWeeklyActualPct', '100')
            ->call('updateWeeklyProgressActual')
            ->assertHasErrors('editWeeklyActualPct')
            ->assertSet('showEditWeeklyProgressModal', true)
            ->assertSet('weeklyProgress.24.actual_pct', 2.5);
    }

    public function test_import_acwp_excel_updates_weekly_costs_and_s_curve(): void
    {
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            'acwp.csv',
            "Minggu,ACWP (Rp)\n1,100000000\n2,250000000"
        );

        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->assertSee('Import ACWP Excel')
            ->set('acwpImportFile', $file)
            ->assertHasNoErrors()
            ->assertDispatched('acwp-imported')
            ->assertSet('acwp', 350000000)
            ->assertSee('Rp 100.000.000')
            ->assertSee('Rp 350.000.000');
    }

    public function test_import_acwp_excel_deduplicates_existing_weekly_rows(): void
    {
        ProjectMockData::create([
            'project_id' => 'PRJ-ACWP-DUP',
            'project_name' => 'Proyek ACWP Duplicate Week',
            'spk_number' => 'SPK-ACWP-DUP',
            'client' => 'PT Test',
            'project_manager' => 'Test Manager',
            'location' => 'Jakarta',
            'contract_value' => 1000000000,
            'start_date' => '2026-01-01',
            'bast_date' => '2026-12-31',
            'remaining_days' => 0,
            'progress' => 0,
            'cpi' => 1,
            'spi' => 1,
            'schedule_imported' => true,
            'acwp_imported' => false,
            'eac' => 1000000000,
            'status' => 'ON TRACK',
            'termin_diterima' => 0,
            'last_updated' => '2026-01-01',
        ]);
        ProjectMockData::updateWeeklyProgress('PRJ-ACWP-DUP', [
            [
                'week' => 'W1',
                'start_date' => '2026-01-01',
                'end_date' => '2026-01-07',
                'plan_pct' => 10,
                'cumulative_plan_pct' => 10,
                'actual_pct' => 5,
                'cumulative_actual_pct' => 5,
                'deviasi' => 5,
            ],
            [
                'week' => 1,
                'start_date' => '2026-01-01',
                'end_date' => '2026-01-07',
                'plan_pct' => 10,
                'cumulative_plan_pct' => 10,
                'actual_pct' => 5,
                'cumulative_actual_pct' => 5,
                'deviasi' => 5,
            ],
            [
                'week' => 2,
                'start_date' => '2026-01-08',
                'end_date' => '2026-01-14',
                'plan_pct' => 10,
                'cumulative_plan_pct' => 20,
                'actual_pct' => 5,
                'cumulative_actual_pct' => 10,
                'deviasi' => 5,
            ],
        ]);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            'acwp-deduplicate.csv',
            "Minggu,ACWP (Rp)\n1,100000000\n2,200000000"
        );

        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-ACWP-DUP'])
            ->set('acwpImportFile', $file)
            ->assertHasNoErrors()
            ->assertSet('sCurveWeeks', ['W1', 'W2'])
            ->assertSet('sCurveAcwp', [100000000.0, 300000000.0]);

        $weeklyProgress = $component->get('weeklyProgress');
        $this->assertCount(2, $weeklyProgress);
        $this->assertSame([1, 2], array_column($weeklyProgress, 'week'));
    }

    public function test_import_acwp_excel_populates_new_project_without_schedule_data(): void
    {
        ProjectMockData::create([
            'project_id' => 'PRJ-ACWP-TEST',
            'project_name' => 'Proyek ACWP Test',
            'spk_number' => 'SPK-ACWP-TEST',
            'client' => 'PT Test',
            'project_manager' => 'Test Manager',
            'location' => 'Jakarta',
            'contract_value' => 1000000000,
            'start_date' => '2026-01-01',
            'bast_date' => '2026-12-31',
            'remaining_days' => 0,
            'progress' => 0,
            'cpi' => 1,
            'spi' => 1,
            'schedule_imported' => false,
            'eac' => 1000000000,
            'status' => 'ON TRACK',
            'termin_diterima' => 0,
            'last_updated' => '2026-01-01',
        ]);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            'acwp-new-project.csv',
            "Minggu,ACWS (Rp)\n1,125000000"
        );

        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-ACWP-TEST'])
            ->set('acwpImportFile', $file)
            ->assertHasNoErrors()
            ->assertSet('acwp', 125000000)
            ->assertDispatched('acwp-imported', fn ($name, $params) => $params['curve'] === [
                'weeks' => ['W1'],
                'bcws' => [null],
                'bcwp' => [null],
                'acwp' => [125000000],
                'deviasi' => [null],
            ])
            ->assertSet('sCurveWeeks', ['W1'])
            ->assertSet('sCurveAcwp', [125000000.0])
            ->assertSee('Rp 125.000.000');
    }

    public function test_import_acwp_excel_accepts_nominal_and_kumulatif_template_and_updates_kpi(): void
    {
        $rows = [
            ['index', 'MINGGUKE', 'TGLAWAL', 'TGLAKHIR', 'NOMINAL', 'KUMULATIF'],
            [0, 'MG01', '2026-07-27', '2026-08-02 00:00:00', 130000, 130000],
            [1, 'MG02', '2026-08-03', '2026-08-09 00:00:00', 0, 130000],
            [2, 'MG03', '2026-08-10', '2026-08-16 00:00:00', 70000000, 70130000],
            [3, 'MG04', '2026-08-17', '2026-08-23 00:00:00', null, 70130000],
            [4, 'MG05', '2026-08-24', '2026-08-30 00:00:00', 155000, 70285000],
            [5, 'MG06', '2026-08-31', '2026-09-06 00:00:00', 60000, 70345000],
            [6, 'MG07', '2026-09-07', '2026-09-13 00:00:00', 125000, 70470000],
            [7, 'MG08', '2026-09-14', '2026-09-20 00:00:00', 9445000, 79915000],
            [8, 'MG09', '2026-09-21', '2026-09-27 00:00:00', 1873000, 81788000],
            [9, 'MG10', '2026-09-28', '2026-10-04 00:00:00', 11742500, 93530500],
            [10, 'MG11', '2026-10-05', '2026-10-11 00:00:00', 11634500, 105165000],
            [11, 'MG12', '2026-10-12', '2026-10-18 00:00:00', 7568300, 112733300],
            [12, 'MG13', '2026-10-19', '2026-10-25 00:00:00', 9165000, 121898300],
            [13, 'MG14', '2026-10-26', '2026-10-27 00:00:00', 250351000, 372249300],
            [14, null, null, 'TOTAL', 372249300, null],
        ];
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'acwp-import-');
        (new Xlsx($spreadsheet))->save($path);
        $file = UploadedFile::fake()->createWithContent('import-acwp.xlsx', file_get_contents($path));
        unlink($path);

        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->set('acwpImportFile', $file)
            ->assertHasNoErrors()
            ->assertDispatched('acwp-imported')
            ->assertSet('acwp', 372249300.0)
            ->assertSet('weeklyProgress.0.start_date', '2026-07-27')
            ->assertSet('weeklyProgress.3.acwp_weekly', 0.0)
            ->assertSet('weeklyProgress.3.cumulative_acwp', 70130000.0)
            ->assertSet('weeklyProgress.13.cumulative_acwp', 372249300.0)
            ->assertSee('Rp 372.249.300');
    }

    public function test_weekly_progress_auto_calculates_dates_and_plan_when_week_changes(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001']);
        $component->call('openWeeklyModal')
            ->assertSet('weeklyModalMode', 'manual')
            ->set('inputWeekNumber', 5)
            ->assertSee('09 Feb 2026 — 15 Feb 2026')
            ->assertSet('inputPlanPct', '2.50');

        $this->assertNotEmpty($component->get('inputDateRange'));
        $this->assertEquals('2.50', $component->get('inputPlanPct'));
    }

    public function test_opening_weekly_modal_preserves_entered_actual_progress(): void
    {
        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->set('inputActualPct', '2.50')
            ->call('openWeeklyModal')
            ->assertSet('inputActualPct', '2.50');
    }

    public function test_weekly_modal_supports_pdf_upload(): void
    {
        $file = \Illuminate\Http\UploadedFile::fake()->create('laporan_mingguan.pdf', 50, 'application/pdf');

        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->call('openWeeklyModal')
            ->assertSee('Unggah File Laporan (.pdf)')
            ->assertSee('Klik atau seret file laporan PDF ke sini')
            ->assertDontSee('Download Format Template')
            ->assertDontSee('Unduh CSV')
            ->set('weeklyImportFile', $file)
            ->assertSet('importError', '');

        $this->assertNotEmpty($component->get('importPreviewRows'));

        $component->call('processWeeklyImport')
            ->assertDispatched('weekly-progress-saved');
    }

    public function test_weekly_progress_table_is_sorted_descending_by_week(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001']);
        $html = $component->html();

        // Check that W25 appears before W1 in the rendered table
        $posW25 = strpos($html, 'W25');
        $posW1 = strpos($html, 'W1</td>');

        $this->assertNotFalse($posW25);
        $this->assertNotFalse($posW1);
        $this->assertLessThan($posW1, $posW25, 'Week 25 should appear before Week 1 in the table');
    }
}
