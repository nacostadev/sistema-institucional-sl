<?php

namespace App\Observers;

use App\Services\AuditService;
use Illuminate\Database\Eloquent\Model;

class AuditObserver
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function created(Model $model): void
    {
        $this->audit->model($model, 'INSERT', null, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $this->audit->model(
            $model,
            'UPDATE',
            $model->getRawOriginal(),
            $model->getAttributes()
        );
    }

    public function deleted(Model $model): void
    {
        $this->audit->model($model, 'DELETE', $model->getRawOriginal(), null);
    }
}
