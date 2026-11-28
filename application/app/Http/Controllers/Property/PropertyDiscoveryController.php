<?php

namespace App\Http\Controllers\Property;

use App\Domains\Financial\Models\Currency;
use App\Domains\Property\Actions\SubmitPropertyEnquiryAction;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Services\PropertyDiscoveryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PropertyDiscoveryController extends Controller
{
    public function __construct(
        protected PropertyDiscoveryService $discoveryService,
        protected SubmitPropertyEnquiryAction $enquiryAction
    ) {}

    /**
     * Display public property discovery catalog.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(['keyword', 'city', 'property_type', 'investment_model', 'min_price', 'max_price']);
        $properties = $this->discoveryService->search($filters, 9);
        $currencies = Currency::where('is_enabled', true)->where('code', 'NGN')->get();

        return Inertia::render('Properties/Index', [
            'properties' => $properties,
            'filters'    => $filters,
            'currencies' => $currencies,
        ]);
    }

    /**
     * Display single property details and enquiry/investment options.
     */
    public function show(Request $request, Property $property): Response
    {
        $user = $request->user();
        $isPublished = in_array($property->status, [PropertyStatus::ACTIVE, PropertyStatus::FULLY_FUNDED], true);
        $canManage = $user && ($user->hasRole('super_admin') || $user->can('manage_properties'));

        abort_unless($isPublished || $canManage, 404);

        $property->load('media');

        return Inertia::render('Properties/Show', [
            'property'     => $property,
            'referralCode' => $request->query('ref', ''),
        ]);
    }

    /**
     * Submit prospect enquiry for a property.
     */
    public function enquire(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'first_name'    => ['required', 'string', 'max:100'],
            'last_name'     => ['required', 'string', 'max:100'],
            'email'         => ['required', 'email', 'max:255'],
            'phone'         => ['nullable', 'string', 'max:30'],
            'message'       => ['required', 'string', 'max:2000'],
            'referral_code' => ['nullable', 'string', 'max:32'],
        ]);

        $this->enquiryAction->execute($property, $validated, $request->user());

        return back()->with('success', 'Your enquiry has been received. Our team will contact you shortly.');
    }
}
