<?php

namespace App\Http\Requests;

class StoreModuleRequest extends ModuleRequest
{
    protected function action(): string
    {
        return 'create';
    }
}
