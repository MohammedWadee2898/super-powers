<?php

namespace App\Http\Requests;

use App\Support\Branding\Brand;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * The company's name, English name and, if replaced, its one logo: a small
 * PNG, JPEG or WebP image (no SVG), checked for size and dimensions here.
 */
class UpdateBrandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-brand');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'nameEnglish' => ['nullable', 'string', 'max:150'],
            'logo' => ['nullable', File::image()
                ->types(Brand::LOGO_TYPES)
                ->max(Brand::MAX_LOGO_KILOBYTES)
                ->dimensions(Rule::dimensions()->maxWidth(Brand::MAX_LOGO_PIXELS)->maxHeight(Brand::MAX_LOGO_PIXELS))],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'اسم الشركة',
            'nameEnglish' => 'الاسم بالإنجليزية',
            'logo' => 'الشعار',
        ];
    }
}
