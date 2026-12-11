<?php

namespace App\Livewire;

use App\Support\ProjectMockData;
use App\Support\WeeklyProgressValidator;
use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\WithFileUploads;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Illuminate\Validation\ValidationException;

#[Title('Projects - EVM Dashboard')]
class Projects extends Component
{
    use WithFileUploads;

    // Projects data
    public $projects = [];
    public $projectHistory = [];
    public $selectedHistoryId = null;

    // Filters State
    public $search = '';
    public $statusFilter = 'all';
    public $pmFilter = 'all';
    public $periodFilter = 'all';

    // UI Configuration
    public $viewMode = 'cards';
    public $currentPage = 1;
    public $pageSize = 5;
    public $sortKey = null;
    public $sortDir = 1; // 1 = Asc, -1 = Desc

    // New Project Form State
    public $newProjName = '';
    public $newProjId = '';
    public $newSpk = '';
    public $newClient = '';
    public $newPm = '';
    public $newValue = '';
    public $newStartDate = '';
    public $newBastDate = '';
    public $newStatus = 'ON TRACK';
    public $newLocation = 'Jakarta';

    // File Uploads for new project
    public $newRabImport;
    public $newSCurveImport;

    public function mount()
    {
        // Initial projects seed
        $this->projects = \App\Support\ProjectMockData::all();

        // Initial project history
        $this->projectHistory = \App\Support\ProjectMockData::history();
    }

    public function showHistory($id)
    {
        $this->selectedHistoryId = $id;
        $this->dispatch('open-history-modal');
    }

    public function handleSort($key)
    {
        if ($this->sortKey === $key) {
            $this->sortDir = $this->sortDir * -1;
        } else {
            $this->sortKey = $key;
            $this->sortDir = 1;
        }
    }

    public function handleClearFilters()
    {
        $this->search = '';
        $this->statusFilter = 'all';
        $this->pmFilter = 'all';
        $this->periodFilter = 'all';
        $this->currentPage = 1;
    }

    public function setViewMode($mode)
    {
        $this->viewMode = $mode;
    }

    public function createProject()
    {
        $this->validate([
            'newProjName' => 'required',
            'newProjId' => [
                'required',
                function ($attribute, $value, $fail) {
                    if (ProjectMockData::find($value)) {
                        $fail('ID proyek sudah digunakan.');
                    }
                },
            ],
            'newSpk' => 'required',
            'newClient' => 'required',
            'newPm' => 'required',
            'newValue' => $this->newRabImport ? 'nullable|numeric|min:0' : 'required|numeric|min:1',
            'newStartDate' => 'required|date',
            'newBastDate' => 'required|date',
            'newRabImport' => 'nullable|file|mimes:xlsx,xls,csv|max:10240',
            'newSCurveImport' => 'nullable|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        $projectId = $this->newProjId;
        $rabData = $this->newRabImport ? $this->parseRabExcel($this->newRabImport) : null;
        $weeklyData = $this->newSCurveImport
            ? $this->parseTimeScheduleExcel($this->newSCurveImport, $this->newStartDate)
            : null;
        $contractValue = $this->newValue !== '' && $this->newValue !== null
            ? (float) $this->newValue
            : ($rabData['contract_value'] ?? 0);
        if ($weeklyData) {
            $weeklyDataByWeek = collect($weeklyData)->sortBy('week')->values()->all();
            $lastWeeklyEntry = end($weeklyDataByWeek);
            $progress = (float) ($lastWeeklyEntry['cumulative_actual_pct'] ?? 0);
            if ($progress <= 0) {
                $progress = round(array_sum(array_column($weeklyDataByWeek, 'actual_pct')), 2);
            }
            $plannedProgress = (float) ($lastWeeklyEntry['cumulative_plan_pct'] ?? 0);
            if ($plannedProgress <= 0) {
                $plannedProgress = round(array_sum(array_column($weeklyDataByWeek, 'plan_pct')), 2);
            }
        } else {
            $progress = 0;
            $plannedProgress = 0;
        }

        // Calculate remaining days
        $bast = new \DateTime($this->newBastDate);
        $today = new \DateTime();
        $interval = $today->diff($bast);
        $remainingVal = $progress >= 100 ? 0 : ($bast < $today ? 0 : (int) $interval->format('%a'));

        $newProjectObj = [
            'project_id' => $projectId,
            'project_name' => $this->newProjName,
            'spk_number' => $this->newSpk,
            'client' => $this->newClient,
            'project_manager' => $this->newPm,
            'location' => $this->newLocation,
            'contract_value' => $contractValue,
            'start_date' => $this->newStartDate,
            'bast_date' => $this->newBastDate,
            'remaining_days' => $remainingVal,
            'progress' => $progress,
            'cpi' => 1.00,
            'spi' => $plannedProgress > 0 ? $progress / $plannedProgress : 1.00,
            'schedule_imported' => $weeklyData !== null,
            'acwp_imported' => false,
            'eac' => $contractValue,
            'status' => $progress >= 100 ? 'COMPLETED' : 'ON TRACK',
            'termin_diterima' => 0,
            'last_updated' => date('Y-m-d'),
        ];

        ProjectMockData::create($newProjectObj);
        array_unshift($this->projects, $newProjectObj);
        $this->currentPage = 1;
        $this->sortKey = null;
        $this->sortDir = 1;

        // Initialize history log
        $this->projectHistory[$projectId] = [
            [
                'date' => date('Y-m-d'),
                'user' => 'System',
                'action' => 'Project Created',
                'old' => '—',
                'new' => "{$projectId} initialized"
            ]
        ];

        // ===== Parse Excel RAB → BOQ Items =====
        if ($rabData) {
            ProjectMockData::updateBoqItems($projectId, $rabData['items']);
        }

        // ===== Parse Excel Time-Schedule → Weekly Progress =====
        if ($weeklyData) {
            ProjectMockData::updateWeeklyProgress($projectId, $weeklyData);
        }

        // Reset Form Fields
        $this->reset([
            'newProjName', 'newProjId', 'newSpk', 'newClient', 'newPm',
            'newValue', 'newStartDate', 'newBastDate', 'newStatus', 'newLocation',
        ]);
        $this->newRabImport = null;
        $this->newSCurveImport = null;

        // Dispatch browser event to show toast and close modal
        $this->dispatch('project-created', message: 'Project created successfully!');
    }

    /** Parse RAB items and the workbook's final contract total. */
    private function parseRabExcel($file): array
    {
        try {
            $path = $file->getRealPath();
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, false);

            $columns = [];
            $headerIndex = null;
            foreach ($rows as $rowIndex => $row) {
                foreach ($row as $columnIndex => $value) {
                    $header = $this->normalizeExcelText($value);
                    if ($header === '') continue;
                    if (str_contains($header, 'uraian') || $header === 'item') $columns['item'] = $columnIndex;
                    if (str_contains($header, 'volume') || $header === 'vol') $columns['volume'] = $columnIndex;
                    if ($header === 'satuan' || $header === 'sat') $columns['unit'] = $columnIndex;
                    if (str_contains($header, 'hargasatuan')) $columns['price'] = $columnIndex;
                    if (str_contains($header, 'subtotal')) $columns['subtotal'] = $columnIndex;
                }
                if (isset($columns['item'], $columns['volume'], $columns['unit'], $columns['price'], $columns['subtotal'])) {
                    $headerIndex = $rowIndex;
                    break;
                }
            }

            if ($headerIndex === null) {
                $headerIndex = 0;
                $columns = ['item' => 1, 'unit' => 2, 'volume' => 3, 'price' => 4, 'subtotal' => 5];
            }
            $items = [];
            $contractTotal = null;
            foreach ($rows as $rowIndex => $row) {
                if ($rowIndex <= $headerIndex) continue;

                foreach ($row as $columnIndex => $value) {
                    if ($this->normalizeExcelText($value) === 'total') {
                        foreach (array_slice($row, $columnIndex + 1) as $totalValue) {
                            $contractTotal = $this->parseExcelNumber($totalValue);
                            if ($contractTotal !== null) break;
                        }
                        break;
                    }
                }

                $itemName = trim((string) ($row[$columns['item']] ?? ''));
                $volume = $this->parseExcelNumber($row[$columns['volume']] ?? null);
                $hargaSatuan = $this->parseExcelNumber($row[$columns['price']] ?? null);
                $subtotal = $this->parseExcelNumber($row[$columns['subtotal']] ?? null);
                if ($itemName === '' || $volume === null || $hargaSatuan === null) continue;

                $items[] = [
                    'no' => count($items) + 1,
                    'item' => $itemName,
                    'satuan' => trim((string) ($row[$columns['unit']] ?? '')) ?: 'Ls',
                    'volume' => $volume,
                    'harga_satuan' => $hargaSatuan,
                    'subtotal' => $subtotal ?? ($volume * $hargaSatuan),
                ];
            }

            if (!$items) {
                throw ValidationException::withMessages([
                    'newRabImport' => 'Template RAB tidak berisi item yang dapat dibaca.',
                ]);
            }

            return [
                'items' => $items,
                'contract_value' => $contractTotal ?? array_sum(array_column($items, 'subtotal')),
            ];
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'newRabImport' => 'File RAB tidak dapat dibaca. Pastikan format Excel sesuai template.',
            ]);
        }
    }

    /** Parse either the weekly summary template or a tabular weekly schedule. */
    private function parseTimeScheduleExcel($file, string $projectStartDate): array
    {
        try {
            $path = $file->getRealPath();
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, false);

            $weekColumns = [];
            $summaryRows = [];
            foreach ($rows as $rowIndex => $row) {
                foreach ($row as $columnIndex => $value) {
                    $header = $this->normalizeExcelText($value);
                    if (preg_match('/^mg(\\d+)$/', $header, $matches)) {
                        $weekColumns[$columnIndex] = (int) $matches[1];
                    }

                    if (str_contains($header, 'progresrencana')) {
                        $summaryRows[str_contains($header, 'kumulatif') ? 'cumulative_plan' : 'plan'] = $rowIndex;
                    } elseif (str_contains($header, 'progresrealisasi')) {
                        $summaryRows[str_contains($header, 'kumulatif') ? 'cumulative_actual' : 'actual'] = $rowIndex;
                    }
                }
            }

            if ($weekColumns && isset($summaryRows['plan'])) {
                ksort($weekColumns);
                $weeklies = [];
                $runningPlan = 0.0;
                $runningActual = 0.0;
                $start = new \DateTimeImmutable($projectStartDate);
                foreach ($weekColumns as $columnIndex => $week) {
                    $planCell = $sheet->getCell([$columnIndex + 1, $summaryRows['plan'] + 1]);
                    $actualRow = $summaryRows['actual'] ?? null;
                    $actualCell = $actualRow !== null
                        ? $sheet->getCell([$columnIndex + 1, $actualRow + 1])
                        : null;
                    $planPct = $this->parsePercentValue(
                        $rows[$summaryRows['plan']][$columnIndex] ?? 0,
                        $planCell
                    );
                    $actualPct = $actualRow !== null
                        ? $this->parsePercentValue($rows[$actualRow][$columnIndex] ?? 0, $actualCell)
                        : 0;
                    $runningPlan += $planPct;
                    $runningActual += $actualPct;
                    $cumulativePlan = isset($summaryRows['cumulative_plan'])
                        ? $this->parsePercentValue(
                            $rows[$summaryRows['cumulative_plan']][$columnIndex] ?? $runningPlan,
                            $sheet->getCell([$columnIndex + 1, $summaryRows['cumulative_plan'] + 1])
                        )
                        : round($runningPlan, 2);
                    $cumulativeActual = isset($summaryRows['cumulative_actual'])
                        ? $this->parsePercentValue(
                            $rows[$summaryRows['cumulative_actual']][$columnIndex] ?? $runningActual,
                            $sheet->getCell([$columnIndex + 1, $summaryRows['cumulative_actual'] + 1])
                        )
                        : round($runningActual, 2);
                    $weekStart = $start->modify('+' . (($week - 1) * 7) . ' days');

                    $weeklies[] = [
                        'week' => $week,
                        'start_date' => $weekStart->format('Y-m-d'),
                        'end_date' => $weekStart->modify('+6 days')->format('Y-m-d'),
                        'plan_pct' => $planPct,
                        'cumulative_plan_pct' => $cumulativePlan,
                        'actual_pct' => $actualPct,
                        'cumulative_actual_pct' => $cumulativeActual,
                        'deviasi' => round($planPct - $actualPct, 2),
                    ];
                }

                WeeklyProgressValidator::validate($weeklies, 'newSCurveImport');

                return $weeklies;
            }

            $items = [];

            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                if (empty(array_filter($row, fn($v) => $v !== null && $v !== ''))) continue;

                // Column 0: Mg ke (week number — strip non-numeric prefix like "MG")
                $weekRaw = trim((string)($row[0] ?? ''));
                $weekNum = (int) preg_replace('/[^0-9]/', '', $weekRaw);
                if ($weekNum <= 0) continue;

                // Columns 1,2: Start/end dates
                $startDate = $this->parseExcelDate($row[1] ?? '', $sheet->getCell([2, $i + 1]));
                $endDate = $this->parseExcelDate($row[2] ?? '', $sheet->getCell([3, $i + 1]));

                // Columns 3,4: Plan %, Cumulative Plan %
                $planPct = $this->parsePercentValue($row[3] ?? 0, $sheet->getCell([4, $i + 1]));
                $cumPlanPct = $this->parsePercentValue($row[4] ?? 0, $sheet->getCell([5, $i + 1]));

                // Columns 5,6: Actual %, Cumulative Actual % (optional)
                $actualPct = $this->parsePercentValue($row[5] ?? 0, $sheet->getCell([6, $i + 1]));
                $cumActualPct = $this->parsePercentValue($row[6] ?? 0, $sheet->getCell([7, $i + 1]));

                $items[] = [
                    'week' => $weekNum,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'plan_pct' => $planPct,
                    'cumulative_plan_pct' => $cumPlanPct,
                    'actual_pct' => $actualPct,
                    'cumulative_actual_pct' => $cumActualPct,
                    'deviasi' => round($planPct - $actualPct, 2),
                ];
            }

            if (!$items) {
                throw ValidationException::withMessages([
                    'newSCurveImport' => 'Template Time Schedule tidak berisi data mingguan yang dapat dibaca.',
                ]);
            }

            WeeklyProgressValidator::validate($items, 'newSCurveImport');

            return $items;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'newSCurveImport' => 'File Time Schedule tidak dapat dibaca. Pastikan format Excel sesuai template.',
            ]);
        }
    }

    private function normalizeExcelText($value): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim((string) $value)));
    }

    private function parseExcelNumber($value): ?float
    {
        if (is_int($value) || is_float($value)) return (float) $value;
        $value = trim(str_replace(["\xc2\xa0", ' '], '', (string) $value));
        if ($value === '') return null;

        $lastComma = strrpos($value, ',');
        $lastDot = strrpos($value, '.');
        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                $value = str_replace(',', '', $value);
            }
        } elseif ($lastComma !== false) {
            $decimals = strlen($value) - $lastComma - 1;
            $value = $decimals > 0 && $decimals <= 2
                ? str_replace(',', '.', $value)
                : str_replace(',', '', $value);
        } elseif ($lastDot !== false) {
            $decimals = strlen($value) - $lastDot - 1;
            if (substr_count($value, '.') > 1) {
                $integer = str_replace('.', '', substr($value, 0, $lastDot));
                $fraction = substr($value, $lastDot + 1);
                $value = $decimals > 0 && $decimals <= 2
                    ? $integer . '.' . $fraction
                    : $integer . $fraction;
            } elseif ($decimals > 2) {
                $value = str_replace('.', '', $value);
            }
        }

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Safely parse an Excel date value (could be a serial number or a string).
     */
    private function parseExcelDate($value, $cell = null): string
    {
        if (empty($value)) return '';

        // If it's a numeric Excel serial date
        if (is_numeric($value) && $value > 40000) {
            try {
                $dateTime = ExcelDate::excelToDateTimeObject((float)$value);
                return $dateTime->format('Y-m-d');
            } catch (\Throwable $e) {}
        }

        // Try parsing common date formats
        $formats = ['d-M', 'd-M-y', 'd/m/Y', 'd-m-Y', 'Y-m-d', 'd M Y', 'd-M-Y'];
        foreach ($formats as $fmt) {
            $dt = \DateTime::createFromFormat($fmt, trim((string)$value));
            if ($dt !== false) {
                // If year was not in format, assume current year
                if (!str_contains($fmt, 'Y') && !str_contains($fmt, 'y')) {
                    $dt->setDate((int)date('Y'), (int)$dt->format('m'), (int)$dt->format('d'));
                }
                return $dt->format('Y-m-d');
            }
        }

        return trim((string)$value);
    }

    /**
     * Parse a percentage value — handles both 0.0532 (fraction) and 5.32 (already %) forms.
     */
    private function parsePercentValue($value, $cell = null): float
    {
        $explicitPercent = is_string($value) && str_contains($value, '%');
        if ($explicitPercent) {
            $value = str_replace('%', '', $value);
        }

        $number = $this->parseExcelNumber($value) ?? 0;
        $formatCode = '';

        if ($cell && method_exists($cell, 'getStyle')) {
            $formatCode = (string) $cell->getStyle()->getNumberFormat()->getFormatCode();
        }

        if (!$explicitPercent && $formatCode !== '' && str_contains($formatCode, '%') && abs($number) <= 1) {
            $number *= 100;
        }

        return round($number, 2);
    }

    public function render()
    {
        // 1. Filtering
        $filtered = array_filter($this->projects, function($p) {
            $q = strtolower(trim($this->search));
            $matchesSearch = empty($q) || 
                str_contains(strtolower($p['project_name']), $q) ||
                str_contains(strtolower($p['location']), $q) ||
                str_contains(strtolower($p['project_manager']), $q) ||
                str_contains(strtolower($p['spk_number']), $q) ||
                str_contains(strtolower($p['client']), $q);

            $matchesStatus = $this->statusFilter === 'all' || $p['status'] === $this->statusFilter;
            $matchesPM = $this->pmFilter === 'all' || $p['project_manager'] === $this->pmFilter;

            $matchesPeriod = true;
            if ($this->periodFilter === 'month') {
                $pDate = new \DateTime($p['start_date']);
                $now = new \DateTime();
                $matchesPeriod = $pDate->format('m-Y') === $now->format('m-Y');
            } elseif ($this->periodFilter === 'quarter') {
                $pDate = new \DateTime($p['start_date']);
                $now = new \DateTime();
                $pQuarter = floor(($pDate->format('n') - 1) / 3);
                $nowQuarter = floor(($now->format('n') - 1) / 3);
                $matchesPeriod = $pQuarter === $nowQuarter && $pDate->format('Y') === $now->format('Y');
            } elseif ($this->periodFilter === 'year') {
                $pDate = new \DateTime($p['start_date']);
                $now = new \DateTime();
                $matchesPeriod = $pDate->format('Y') === $now->format('Y');
            }

            return $matchesSearch && $matchesStatus && $matchesPM && $matchesPeriod;
        });

        // 2. Sorting
        if ($this->sortKey) {
            usort($filtered, function($a, $b) {
                $av = $a[$this->sortKey];
                $bv = $b[$this->sortKey];

                if (is_string($av)) {
                    $cmp = strcmp($av, $bv);
                } else {
                    $cmp = $av <=> $bv;
                }

                return $cmp * $this->sortDir;
            });
        }

        // 3. Pagination (only used in table view, but good to calculate)
        $totalItems = count($filtered);
        $totalPages = max(1, ceil($totalItems / $this->pageSize));
        
        // Ensure currentPage doesn't overshoot
        if ($this->currentPage > $totalPages) {
            $this->currentPage = $totalPages;
        }

        $paginated = array_slice($filtered, ($this->currentPage - 1) * $this->pageSize, $this->pageSize);

        // Calculate EVM derived fields for each filtered project (Poin 4 Revisi)
        $allAddendums = \App\Support\ProjectMockData::addendums();
        $enriched = array_map(function ($p) use ($allAddendums) {
            $bac = (float) $p['contract_value'];
            $bcwp = $bac * ($p['progress'] / 100);
            $acwp = ($p['acwp_imported'] ?? true) && $p['cpi'] > 0 ? $bcwp / $p['cpi'] : 0;
            $bcws = $p['spi'] > 0 ? $bcwp / $p['spi'] : 0;

            $bcwsPct = $bac > 0 ? round(($bcws / $bac) * 100, 2) : 0;
            $bcwpPct = (float) $p['progress'];
            $acwpPct = $bac > 0 ? round(($acwp / $bac) * 100, 2) : 0;
            $deviasi = round($bcwsPct - $bcwpPct, 2);

            // Addendum risk percentage
            $projAddendums = array_filter($allAddendums, fn($a) => $a['project_id'] === $p['project_id']);
            $totalAddendumValue = array_reduce($projAddendums, fn($carry, $a) => $carry + abs($a['value']), 0);
            $addendumPct = $bac > 0 ? round(($totalAddendumValue / $bac) * 100, 2) : 0;

            $p['bcws_pct'] = $bcwsPct;
            $p['bcwp_pct'] = $bcwpPct;
            $p['acwp_pct'] = $acwpPct;
            $p['acwp'] = $acwp;
            $p['deviasi'] = $deviasi;
            $p['addendum_pct'] = $addendumPct;

            return $p;
        }, $filtered);

        // Re-index
        $filtered = array_values($enriched);

        // Calculate KPIs dynamically
        $kpiTotal = count($this->projects);
        $kpiCompleted = count(array_filter($this->projects, fn($p) => $p['status'] === 'COMPLETED'));
        $kpiOnTrack = count(array_filter($this->projects, fn($p) => $p['status'] === 'ON TRACK'));
        $kpiAtRisk = count(array_filter($this->projects, fn($p) => $p['status'] === 'AT RISK'));
        $kpiCritical = count(array_filter($this->projects, fn($p) => $p['status'] === 'CRITICAL'));
        $kpiTotalContract = array_reduce($this->projects, fn($acc, $p) => $acc + $p['contract_value'], 0);
        $kpiTotalRealCost = array_reduce($this->projects, function ($acc, $p) {
            $bac = (float) ($p['contract_value'] ?? 0);
            $progress = (float) ($p['progress'] ?? 0);
            $bcwp = $bac * ($progress / 100);
            $cpi = (float) ($p['cpi'] ?? 1);
            $acwp = ($p['acwp_imported'] ?? true) && $cpi > 0 ? $bcwp / $cpi : 0;
            return $acc + $acwp;
        }, 0);

        return view('livewire.projects', [
            'filteredProjects' => $filtered,
            'paginatedProjects' => $paginated,
            'totalPages' => $totalPages,
            'kpiTotal' => $kpiTotal,
            'kpiCompleted' => $kpiCompleted,
            'kpiOnTrack' => $kpiOnTrack,
            'kpiAtRisk' => $kpiAtRisk,
            'kpiCritical' => $kpiCritical,
            'kpiTotalContract' => $kpiTotalContract,
            'kpiTotalRealCost' => $kpiTotalRealCost,
        ])->layout('components.layouts.app');
    }
}
