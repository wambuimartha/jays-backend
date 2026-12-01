<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationEvaluation extends Model
{
    protected $fillable = [
        'application_id',
        'evaluator_id',
        'score_a',
        'score_b',
        'score_c',
        'score_d',
        'score_e',
        'score_f',
        'score_g',
        'total_score',
        'suggested_outcome',
        'notes',
        'decision',
        'decision_notes',
        'decision_override_reason',
        'conditions',
        'decided_at',
    ];

    protected $casts = [
        'score_a' => 'integer',
        'score_b' => 'integer',
        'score_c' => 'integer',
        'score_d' => 'integer',
        'score_e' => 'integer',
        'score_f' => 'integer',
        'score_g' => 'integer',
        'total_score' => 'integer',
        'decided_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(HostApplication::class, 'application_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }

    public static function calculateOutcome(int $total): string
    {
        $approve = (int) setting('score_approve', config('jays.defaults.score_approve'));
        $conditional = (int) setting('score_conditional', config('jays.defaults.score_conditional'));
        $defer = (int) setting('score_defer', config('jays.defaults.score_defer'));

        if ($total >= $approve) {
            return 'approve';
        }
        if ($total >= $conditional) {
            return 'conditional';
        }
        if ($total >= $defer) {
            return 'defer';
        }
        return 'reject';
    }
}
