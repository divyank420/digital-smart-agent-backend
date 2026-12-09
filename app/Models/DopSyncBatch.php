<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DopSyncBatch extends Model
{
    protected $table = 'dop_sync_batches';

    protected $fillable = [
        'company_id',
        'agent_id',
        'batch_no',
        'status',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'started_at'   => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function lots()
    {
        return $this->hasMany(DopLot::class, 'batch_id');
    }


    public static  function generateBatchNo(): string
    {
        $date = now()->format('ymd');

        $lastBatch = DopSyncBatch::whereDate('created_at', today())
            ->latest('id')
            ->first();

        $nextNumber = $lastBatch
            ? ((int) substr($lastBatch->batch_no, -4)) + 1
            : 1;

        return sprintf(
            'BTH-%s-%04d',
            $date,
            $nextNumber
        );
    }
    public function markCompleted(): void
    {
        $this->update([
            'status'       => 'completed',
            'completed_at' => now(),
            'total_lots'   => $this->lots()->count(),
        ]);
    }

    public function markFailed(?string $remarks = null): void
    {
        $this->update([
            'status'  => 'failed',
            'remarks' => $remarks,
        ]);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isSyncing(): bool
    {
        return $this->status === 'syncing';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}
