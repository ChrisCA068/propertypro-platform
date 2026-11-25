<?php

namespace App\Http\Controllers\Admin;

use App\Domains\Property\Actions\AttachPropertyMediaAction;
use App\Domains\Property\Enums\MediaType;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyMedia;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdminPropertyMediaController extends Controller
{
    public function __construct(
        protected AttachPropertyMediaAction $attachAction
    ) {}

    /**
     * Upload and attach new media asset to a property.
     */
    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'media_type'   => ['required', Rule::enum(MediaType::class)],
            'title'        => ['nullable', 'string', 'max:255'],
            'file'         => ['nullable', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp,pdf,mp4'],
            'external_url' => ['nullable', 'url', 'starts_with:https://', 'max:500'],
            'is_featured'  => ['nullable', 'boolean'],
            'sort_order'   => ['nullable', 'integer', 'min:0'],
        ]);

        if (empty($validated['external_url']) && ! $request->hasFile('file')) {
            return redirect()->back()->withErrors(['file' => 'Please provide either an uploaded media file or an external URL.']);
        }

        $this->attachAction->execute($property, $validated, $request->file('file'));

        return redirect()->back()->with('success', 'Media asset attached successfully.');
    }

    /**
     * Mark a media asset as featured for the property hero presentation.
     */
    public function setFeatured(PropertyMedia $media): RedirectResponse
    {
        // Un-feature others for the same property
        PropertyMedia::where('property_id', $media->property_id)->update(['is_featured' => false]);

        $media->update(['is_featured' => true]);

        return redirect()->back()->with('success', 'Media set as featured hero image.');
    }

    /**
     * Delete a media asset.
     */
    public function destroy(PropertyMedia $media): RedirectResponse
    {
        if ($media->file_path && $media->file_disk) {
            Storage::disk($media->file_disk)->delete($media->file_path);
        }

        $media->delete();

        return redirect()->back()->with('success', 'Media asset removed successfully.');
    }
}
