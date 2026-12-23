<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Support\OrderedIds;
use Illuminate\Foundation\Http\FormRequest;

class ReorderProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return OrderedIds::rules();
    }
}
