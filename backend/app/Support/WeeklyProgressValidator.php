<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class WeeklyProgressValidator
{
    public static function validate(array $entries, string $planErrorKey, ?string $actualErrorKey = null): void
    {
        $actualErrorKey ??= $planErrorKey;
        usort($entries, fn ($a, $b) => (int) ($a['week'] ?? 0) <=> (int) ($b['week'] ?? 0));

        $runningPlan = 0.0;
        $runningActual = 0.0;
        $errors = [];
        foreach ($entries as $entry) {
            $week = (int) ($entry['week'] ?? 0);
            $plan = (float) ($entry['plan_pct'] ?? 0);
            $actual = (float) ($entry['actual_pct'] ?? 0);
            $cumulativePlan = $entry['cumulative_plan_pct'] ?? null;
            $cumulativeActual = $entry['cumulative_actual_pct'] ?? null;

            if ($plan < 0 || $plan > 100) {
                $errors[$planErrorKey][] = "Progres rencana Minggu {$week} harus berada antara 0% dan 100%.";
            }
            if ($actual < 0 || $actual > 100) {
                $errors[$actualErrorKey][] = "Progres realisasi Minggu {$week} harus berada antara 0% dan 100%.";
            }

            $runningPlan = round($runningPlan + $plan, 2);
            $runningActual = round($runningActual + $actual, 2);
            if ($runningPlan > 100) {
                $errors[$planErrorKey][] = "Kumulatif rencana melewati 100% pada Minggu {$week}. Periksa kembali file atau nilai progres.";
            }
            if ($runningActual > 100) {
                $errors[$actualErrorKey][] = "Kumulatif realisasi melewati 100% pada Minggu {$week}. Periksa kembali file atau nilai progres.";
            }

            if ($cumulativePlan !== null && ((float) $cumulativePlan < 0 || (float) $cumulativePlan > 100)) {
                $errors[$planErrorKey][] = "Kumulatif rencana Minggu {$week} harus berada antara 0% dan 100%.";
            }
            if ($cumulativeActual !== null && ((float) $cumulativeActual < 0 || (float) $cumulativeActual > 100)) {
                $errors[$actualErrorKey][] = "Kumulatif realisasi Minggu {$week} harus berada antara 0% dan 100%.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
