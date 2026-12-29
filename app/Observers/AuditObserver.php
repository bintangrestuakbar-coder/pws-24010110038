<?php

namespace App\Observers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class AuditObserver
{
    /** @var array<int, string> */
    private const EXCLUDED = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * Handle the model "created" event.
     */
    public function created(Model $model): void
    {
        $changes = [];

        foreach ($this->filterAttributes($model->getAttributes()) as $column => $value) {
            $changes[$column] = [
                'old' => null,
                'new' => $value,
            ];
        }

        $this->writeAuditLog($model, 'created', $changes);
    }

    /**
     * Handle the model "updated" event.
     */
    public function updated(Model $model): void
    {
        $changes = [];

        foreach ($this->filterAttributes($model->getChanges()) as $column => $value) {
            $changes[$column] = [
                'old' => $model->getOriginal($column),
                'new' => $value,
            ];
        }

        if ($changes === []) {
            return;
        }

        $this->writeAuditLog($model, 'updated', $changes);
    }

    /**
     * Handle the model "deleted" event.
     */
    public function deleted(Model $model): void
    {
        $changes = [];

        foreach ($this->filterAttributes($model->getAttributes()) as $column => $value) {
            $changes[$column] = [
                'old' => $value,
                'new' => null,
            ];
        }

        $this->writeAuditLog($model, 'deleted', $changes);
    }

    /**
     * Handle the model "restored" event.
     */
    public function restored(Model $model): void
    {
        $changes = [];

        foreach ($this->filterAttributes($model->getAttributes()) as $column => $value) {
            $changes[$column] = [
                'old' => null,
                'new' => $value,
            ];
        }

        $this->writeAuditLog($model, 'restored', $changes);
    }

    /**
     * Remove excluded metadata columns from an attribute array.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function filterAttributes(array $attributes): array
    {
        return array_diff_key($attributes, array_flip(self::EXCLUDED));
    }

    /**
     * Write a structured audit log entry for the model event.
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    private function writeAuditLog(Model $model, string $action, array $changes): void
    {
        $entity = strtolower(class_basename($model));

        Log::channel('audit')->info("{$entity}.{$action}", [
            'user_id' => rescue(fn () => auth('api')->id(), null, false),
            'id' => $model->getKey(),
            'changes' => $changes,
        ]);
    }
}
