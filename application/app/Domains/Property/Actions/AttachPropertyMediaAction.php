<?php

namespace App\Domains\Property\Actions;

use App\Domains\Property\Enums\MediaType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AttachPropertyMediaAction
{
    /**
     * Attach a media file or external tour link to a property.
     *
     * @param Property $property
     * @param array<string, mixed> $data
     * @param UploadedFile|null $file
     * @return PropertyMedia
     */
    public function execute(Property $property, array $data, ?UploadedFile $file = null): PropertyMedia
    {
        $isFeatured = (bool) ($data['is_featured'] ?? false);

        if ($isFeatured) {
            // Un-feature existing media for this property
            $property->media()->where('is_featured', true)->update(['is_featured' => false]);
        }

        $mediaType = $data['media_type'] instanceof MediaType
            ? $data['media_type']
            : MediaType::from($data['media_type']);

        $filePath = null;
        $fileName = null;
        $fileMime = null;
        $fileSize = null;
        $disk = $data['file_disk'] ?? 'public';
        $externalUrl = $data['external_url'] ?? null;

        if ($file instanceof UploadedFile) {
            $fileName = $file->getClientOriginalName();
            $fileMime = $file->getClientMimeType();
            $fileSize = $file->getSize();
            $directory = "properties/{$property->uuid}/media";
            $filePath = $file->store($directory, $disk);
        }

        $sortOrder = $data['sort_order'] ?? ($property->media()->max('sort_order') + 1);

        return PropertyMedia::create([
            'uuid'            => (string) Str::uuid(),
            'property_id'     => $property->id,
            'media_type'      => $mediaType,
            'title'           => $data['title'] ?? ($fileName ?? 'Property Media'),
            'file_disk'       => $disk,
            'file_path'       => $filePath,
            'external_url'    => $externalUrl,
            'file_name'       => $fileName,
            'file_mime_type'  => $fileMime,
            'file_size_bytes' => $fileSize,
            'is_featured'     => $isFeatured,
            'sort_order'      => (int) $sortOrder,
        ]);
    }
}
