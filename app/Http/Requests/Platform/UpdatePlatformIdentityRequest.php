<?php

namespace App\Http\Requests\Platform;

use App\Support\Platform\PlatformIdentity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

/**
 * The platform's name and logos. Logos are PNG, JPG or WebP up to 1 MB:
 * never SVG, which could carry script.
 */
class UpdatePlatformIdentityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $logo = ['nullable', File::image()->types(['png', 'jpg', 'jpeg', 'webp'])->max(1024)];

        return [
            'name' => ['required', 'string', 'max:80'],
            'nameEnglish' => ['required', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:160'],
            ...collect(PlatformIdentity::LOGOS)->mapWithKeys(fn (string $variant): array => ["logos.{$variant}" => $logo])->all(),
        ];
    }

    /**
     * The logos sent, by variant; anything else under `logos` is left out.
     *
     * @return array<string, UploadedFile>
     */
    public function logos(): array
    {
        return array_intersect_key(array_filter((array) $this->file('logos')), array_flip(PlatformIdentity::LOGOS));
    }

    public function attributes(): array
    {
        return ['name' => 'الاسم', 'nameEnglish' => 'الاسم بالإنجليزية', 'tagline' => 'السطر التعريفي', 'logos.main' => 'الشعار', 'logos.light' => 'الشعار الفاتح', 'logos.icon' => 'الأيقونة'];
    }
}
