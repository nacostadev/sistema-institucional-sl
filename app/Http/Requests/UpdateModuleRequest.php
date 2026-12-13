<?php

namespace App\Http\Requests;

class UpdateModuleRequest extends ModuleRequest
{
    protected function action(): string
    {
        return 'update';
    }
}
