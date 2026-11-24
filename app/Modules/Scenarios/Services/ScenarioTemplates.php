<?php

namespace App\Modules\Scenarios\Services;

/**
 * Starting points for common questions. Each template pre-fills one change;
 * the user then picks the exact line and amount.
 */
class ScenarioTemplates
{
    /**
     * @return array<string, array{target_type: string, mode: string, amount: string, one_time?: bool}>
     */
    public static function all(): array
    {
        return [
            'raise' => ['target_type' => 'income_source', 'mode' => 'percent', 'amount' => '5'],
            'new_job' => ['target_type' => 'income_source', 'mode' => 'set', 'amount' => '0'],
            'move' => ['target_type' => 'category', 'mode' => 'set', 'amount' => '0'],
            'new_car' => ['target_type' => 'new_expense', 'mode' => 'set', 'amount' => '450'],
            'cut_category' => ['target_type' => 'category', 'mode' => 'percent', 'amount' => '-20'],
            'one_time' => ['target_type' => 'new_expense', 'mode' => 'set', 'amount' => '1000', 'one_time' => true],
            'extra_savings' => ['target_type' => 'goal', 'mode' => 'add', 'amount' => '100'],
        ];
    }
}
