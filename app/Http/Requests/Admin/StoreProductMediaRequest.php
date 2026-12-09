<?php

namespace App\Http\Requests\Admin;

use App\Models\ProductMedia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** One or more photos / videos added to a product's gallery: files[] (multipart). */
class StoreProductMediaRequest extends FormRequest
{
    public const MAX_IMAGE_KB = 6144;

    public const MAX_VIDEO_KB = 20480;

    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const VIDEO_MIMES = ['video/mp4', 'video/webm'];

    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:'.ProductMedia::MAX_PER_PRODUCT],
            'files.*' => ['required', 'file', 'mimetypes:'.implode(',', [...self::IMAGE_MIMES, ...self::VIDEO_MIMES])],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ($this->file('files', []) as $i => $file) {
                    $isVideo = in_array($file->getMimeType(), self::VIDEO_MIMES, true);
                    $limit = $isVideo ? self::MAX_VIDEO_KB : self::MAX_IMAGE_KB;
                    if ($file->getSize() > $limit * 1024) {
                        $validator->errors()->add("files.$i", $isVideo
                            ? 'Each video must be 20 MB or smaller — export it at 720p.'
                            : 'Each photo must be 6 MB or smaller.');
                    }
                }

                $product = $this->route('product');
                $room = ProductMedia::MAX_PER_PRODUCT - $product->media()->count();
                if (count($this->file('files', [])) > $room) {
                    $validator->errors()->add('files', $room > 0
                        ? "This product can take {$room} more photo(s) or video(s) (".ProductMedia::MAX_PER_PRODUCT.' max).'
                        : 'This product already has the maximum of '.ProductMedia::MAX_PER_PRODUCT.' photos and videos.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'files.required' => 'Choose at least one photo or video.',
            'files.*.mimetypes' => 'Upload JPG, PNG or WebP photos, or MP4 / WebM videos.',
        ];
    }
}
