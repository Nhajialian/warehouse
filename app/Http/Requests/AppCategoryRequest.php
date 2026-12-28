<?php

namespace App\Http\Requests;

class AppCategoryRequest extends CategoryRequest
{
    use ValidatesAppCatalog;

    public function rules(): array
    {
        return $this->catalogRules(parent::rules());
    }
}
