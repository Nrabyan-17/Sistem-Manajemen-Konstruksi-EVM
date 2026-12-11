<?php

namespace Tests\Feature;

use App\Livewire\Projects;
use App\Livewire\ProjectDetail;
use App\Support\ProjectMockData;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProjectsCurrencyTest extends TestCase
{
    public function test_projects_page_displays_currency_in_rupiah(): void
    {
        Livewire::test(Projects::class)
            ->assertStatus(200)
            ->assertSee('Real Cost (ACWP)')
            ->assertSee('Rp 82,7 Miliar') // Total contract KPI
            ->assertSee('Rp 12,5 Miliar') // PRJ-001 Contract Value
            ->assertSee('Rp 18 Miliar')   // PRJ-002 Contract Value
            ->assertSee('Est. Cost: Rp 9,8 Miliar') // PRJ-001 EAC
            ->assertDontSee('Rp 12.50B')
            ->assertDontSee('Rp 82.7B');
    }

    public function test_project_detail_page_displays_currency_in_rupiah(): void
    {
        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->assertStatus(200)
            ->assertSee('Rp 12,5 Miliar') // Contract Value in overview & financial tabs
            ->assertDontSee('Rp 12.50B');
    }

    public function test_financial_tab_displays_full_numbers_for_profit_loss_and_eac(): void
    {
        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->assertSee('Rp 7.200.000.000')
            ->assertDontSee('Rp 7,2 Miliar')
            ->assertSee('-Rp 1.814.423.077')
            ->assertSee('Rp 9.800.000.000')
            ->assertDontSee('-Rp 1,81 Miliar')
            ->assertDontSee('Rp 9,8 Miliar');
    }

    public function test_create_project_defaults_to_on_track_without_status_input(): void
    {
        Livewire::test(Projects::class)
            ->set('newProjId', 'PRJ-099')
            ->set('newProjName', 'Gedung Uji Coba')
            ->set('newSpk', 'SPK-2026-099')
            ->set('newClient', 'PT Uji Coba')
            ->set('newPm', 'Andi Pratama')
            ->set('newValue', '15000000000')
            ->set('newStartDate', '2026-03-01')
            ->set('newBastDate', '2026-12-31')
            ->call('createProject')
            ->assertDispatched('project-created')
            ->assertSee('Gedung Uji Coba')
            ->assertSee('Rp 15 Miliar');

        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-099'])
            ->assertStatus(200)
            ->assertSee('Gedung Uji Coba')
            ->assertSee('Rp 15.000.000.000');
    }

    public function test_project_detail_edit_updates_master_data_and_closes_modal(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->call('openEditProjectModal')
            ->assertSet('showEditProjectModal', true)
            ->set('editProjectName', 'Grand Horizon Tower Revised')
            ->set('editSpkNumber', 'SPK-2026-001-R')
            ->set('editClient', 'PT ABC Revised')
            ->set('editProjectManager', 'Andi Pratama Revised')
            ->set('editLocation', 'Bandung')
            ->set('editContractValue', '13000000000')
            ->set('editStartDate', '2026-01-12')
            ->set('editBastDate', '2026-12-31')
            ->call('updateProject')
            ->assertSet('showEditProjectModal', false)
            ->assertSet('project.project_name', 'Grand Horizon Tower Revised')
            ->assertSet('project.spk_number', 'SPK-2026-001-R')
            ->assertSet('project.client', 'PT ABC Revised')
            ->assertSet('project.project_manager', 'Andi Pratama Revised')
            ->assertSet('project.location', 'Bandung')
            ->assertSee('Grand Horizon Tower Revised');
    }

    public function test_newly_created_project_appears_first_even_after_reload(): void
    {
        $component = Livewire::test(Projects::class)
            ->set('currentPage', 2)
            ->set('sortKey', 'project_name')
            ->set('newProjId', 'PRJ-097')
            ->set('newProjName', 'Proyek Terbaru')
            ->set('newSpk', 'SPK-2026-097')
            ->set('newClient', 'PT Uji Coba')
            ->set('newPm', 'Andi Pratama')
            ->set('newValue', '1000000')
            ->set('newStartDate', '2026-03-01')
            ->set('newBastDate', '2026-12-31')
            ->call('createProject')
            ->assertHasNoErrors();

        $this->assertSame(1, $component->get('currentPage'));
        $this->assertNull($component->get('sortKey'));
        $this->assertSame('PRJ-097', $component->get('projects')[0]['project_id']);

        $reloadedComponent = Livewire::test(Projects::class);
        $this->assertSame('PRJ-097', $reloadedComponent->get('projects')[0]['project_id']);
    }

    public function test_create_project_imports_rab_and_time_schedule_templates(): void
    {
        Livewire::test(Projects::class)
            ->set('newProjId', 'PRJ-098')
            ->set('newProjName', 'Proyek Template')
            ->set('newSpk', 'SPK-2026-098')
            ->set('newClient', 'PT Uji Template')
            ->set('newPm', 'Andi Pratama')
            ->set('newValue', '')
            ->set('newStartDate', '2026-03-01')
            ->set('newBastDate', '2026-12-31')
            ->set('newRabImport', $this->excelUpload('rab.xlsx', [
                'B6' => 'NO', 'C6' => 'URAIAN PEKERJAAN', 'D6' => 'VOLUME',
                'E6' => 'SAT', 'F6' => 'HARGA SATUAN', 'G6' => 'SUBTOTAL',
                'B9' => '1', 'C9' => 'Pekerjaan uji', 'D9' => '1.50',
                'E9' => 'm2', 'F9' => '1,000.00', 'G9' => '1,500.00',
                'F10' => 'Total', 'G10' => '1,665.00',
            ]))
            ->set('newSCurveImport', $this->excelUpload('ts.xlsx', [
                'G66' => 'Mg 1', 'H66' => 'Mg 2',
                'C101' => 'Progres Rencana %', 'G101' => '40.00', 'H101' => '60.00',
                'C102' => 'Progres Rencana Kumulatif %', 'G102' => '40.00', 'H102' => '100.00',
                'C103' => 'Progres Realisasi %', 'G103' => '30,00%', 'H103' => '70,00%',
                'C104' => 'Progres Realisasi Kumulatif %', 'G104' => '30,00%', 'H104' => '100,00%',
            ]))
            ->call('createProject')
            ->assertHasNoErrors();

        $detail = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-098'])
            ->assertStatus(200)
            ->assertSee('Rp 1.665')
            ->assertSee('Pekerjaan uji');

        $this->assertSame(0.0, $detail->get('acwp'));
        $this->assertSame([0, 0], $detail->get('sCurveAcwp'));
        $this->assertSame(100.0, $detail->get('project')['progress']);
        $this->assertSame('COMPLETED', $detail->get('project')['status']);
        $this->assertSame(1665.0, $detail->get('bac'));
        $this->assertSame(1665.0, $detail->get('bcwp'));
        $this->assertSame(['W1', 'W2'], $detail->get('sCurveWeeks'));
        $this->assertSame([666.0, 1665.0], $detail->get('sCurveBcws'));
        $this->assertSame([500.0, 1665.0], $detail->get('sCurveBcwp'));
        $this->assertSame('m2', $detail->get('boqItems')[0]['satuan']);
        $this->assertSame(1000.0, $detail->get('boqItems')[0]['harga_satuan']);
        $this->assertSame(1500.0, $detail->get('boqItems')[0]['subtotal']);

        $detail->set('acwpImportFile', UploadedFile::fake()->createWithContent(
            'acwp.csv',
            "Minggu,ACWP (Rp)\n1,125\n2,250"
        ))
            ->assertHasNoErrors()
            ->assertSet('acwp', 375.0)
            ->assertSet('project.acwp_imported', true)
            ->assertSee('Rp 375');
    }

    public function test_create_project_rejects_time_schedule_cumulatives_over_one_hundred_percent(): void
    {
        $component = Livewire::test(Projects::class)
            ->set('newProjId', 'PRJ-OVER-100')
            ->set('newProjName', 'Proyek Progres Melebihi Batas')
            ->set('newSpk', 'SPK-2026-OVER-100')
            ->set('newClient', 'PT Uji Batas')
            ->set('newPm', 'Andi Pratama')
            ->set('newValue', '1000000')
            ->set('newStartDate', '2026-03-01')
            ->set('newBastDate', '2026-12-31')
            ->set('newSCurveImport', $this->excelUpload('ts-over-100.xlsx', [
                'G66' => 'Mg 1', 'H66' => 'Mg 2',
                'C101' => 'Progres Rencana %', 'G101' => '60', 'H101' => '50',
                'C102' => 'Progres Rencana Kumulatif %', 'G102' => '60', 'H102' => '110',
                'C103' => 'Progres Realisasi %', 'G103' => '60', 'H103' => '50',
                'C104' => 'Progres Realisasi Kumulatif %', 'G104' => '60', 'H104' => '110',
            ]))
            ->call('createProject')
            ->assertHasErrors('newSCurveImport')
            ->assertNotDispatched('project-created');

        $this->assertNull(ProjectMockData::find('PRJ-OVER-100'));
    }

    public function test_manual_contract_value_is_used_for_project_detail_when_rab_is_imported(): void
    {
        Livewire::test(Projects::class)
            ->set('newProjId', 'PRJ-096')
            ->set('newProjName', 'Proyek Nilai Kontrak Manual')
            ->set('newSpk', 'SPK-2026-096')
            ->set('newClient', 'PT Uji Kontrak')
            ->set('newPm', 'Andi Pratama')
            ->set('newValue', '420690000')
            ->set('newStartDate', '2026-03-01')
            ->set('newBastDate', '2026-12-31')
            ->set('newRabImport', $this->excelUpload('rab-manual-value.xlsx', [
                'B6' => 'NO', 'C6' => 'URAIAN PEKERJAAN', 'D6' => 'VOLUME',
                'E6' => 'SAT', 'F6' => 'HARGA SATUAN', 'G6' => 'SUBTOTAL',
                'B9' => '1', 'C9' => 'Pekerjaan uji', 'D9' => '1.50',
                'E9' => 'm2', 'F9' => '1,000.00', 'G9' => '1,500.00',
                'F10' => 'Total', 'G10' => '1,665.00',
            ]))
            ->call('createProject')
            ->assertHasNoErrors();

        $detail = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-096'])
            ->assertSee('Rp 420.690.000');

        $this->assertSame(420690000.0, $detail->get('bac'));
        $this->assertSame(420690000.0, $detail->get('project')['contract_value']);
    }

    public function test_project_detail_displays_addendum_tab(): void
    {
        Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->assertStatus(200)
            ->assertSee('Addendum')
            ->assertSee('ADD-001-01')
            ->assertSee('Spun Pile Volume Adjustment')
            ->assertSee('+Rp 1,5 Miliar')
            ->assertDontSee('href="/addendum"', false);
    }

    public function test_project_detail_evm_s_curve_displays_deviasi_kpi_and_data(): void
    {
        $component = Livewire::test(ProjectDetail::class, ['projectId' => 'PRJ-001'])
            ->assertStatus(200)
            ->assertSee('Deviasi (BCWS - BCWP)')
            ->assertSee('BCWS (Planned)')
            ->assertSee('BCWP (Earned)')
            ->assertSee('ACWP (Actual)');

        $this->assertNotEmpty($component->get('sCurveDeviasi'));
        $this->assertIsArray($component->get('sCurveDeviasi'));
    }

    private function excelUpload(string $filename, array $cells): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($cells as $coordinate => $value) {
            $sheet->setCellValue($coordinate, $value);
        }

        $path = tempnam(sys_get_temp_dir(), 'project-import-');
        (new Xlsx($spreadsheet))->save($path);
        $content = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent($filename, $content);
    }
}
