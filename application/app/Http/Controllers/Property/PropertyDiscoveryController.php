<?php

namespace App\Http\Controllers\Property;

use App\Domains\Financial\Models\Currency;
use App\Domains\Property\Actions\SubmitPropertyEnquiryAction;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Exceptions\PlotInventoryException;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyFavourite;
use App\Domains\Property\Models\PropertyPlot;
use App\Domains\Property\Services\EstatePlotInventoryService;
use App\Domains\Property\Services\PropertyDiscoveryService;
use App\Domains\Property\Services\PropertyFavouriteService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PropertyDiscoveryController extends Controller
{
    public function __construct(
        protected PropertyDiscoveryService $discoveryService,
        protected SubmitPropertyEnquiryAction $enquiryAction,
        protected PropertyFavouriteService $favouriteService,
        protected EstatePlotInventoryService $plotInventoryService,
    ) {}

    /**
     * Display public property discovery catalog with full filters and sorting.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only([
            'keyword',
            'country_id',
            'state_id',
            'lga_id',
            'locality_id',
            'district_id',
            'state',
            'city',
            'location',
            'property_type',
            'investment_model',
            'payment_method',
            'min_price',
            'max_price',
            'min_roi',
            'duration',
            'min_size',
            'title_status',
            'estate_id',
            'sort',
        ]);

        $properties = $this->discoveryService->search($filters, 9);
        $currencies = Currency::where('is_enabled', true)->where('code', 'NGN')->get();

        $favouritedIds = $request->user()
            ? PropertyFavourite::where('user_id', $request->user()->id)->pluck('property_id')->all()
            : [];

        return Inertia::render('Properties/Index', [
            'properties'    => $properties,
            'filters'       => $filters,
            'currencies'    => $currencies,
            'filterOptions' => $this->discoveryService->filterOptions(),
            'favouritedIds' => $favouritedIds,
        ]);
    }

    /**
     * Compare up to 4 public properties side-by-side.
     */
    public function compare(Request $request): Response
    {
        $rawIds = $request->query('ids', []);
        $identifiers = is_array($rawIds)
            ? $rawIds
            : explode(',', (string) $rawIds);

        $properties = $this->discoveryService->compare($identifiers, $request->user());

        return Inertia::render('Properties/Compare', [
            'properties' => $properties,
        ]);
    }

    /**
     * Display single property details, sanitized visual plots, and enquiry/investment options.
     */
    public function show(Request $request, Property $property): Response
    {
        $user = $request->user();
        $isPublished = in_array($property->status, [PropertyStatus::ACTIVE, PropertyStatus::FULLY_FUNDED], true);
        $canManage = $user && ($user->hasRole('super_admin') || $user->can('manage_properties'));

        abort_unless($isPublished || $canManage, 404);

        $property->increment('popularity_score');
        $property->refresh();
        $property->load([
            'media',
            'estate:id,uuid,name,slug,code,title_document_type,title_status',
            'estatePhase:id,uuid,name,code',
        ]);

        $plots = $property->plots()
            ->with('estatePhase:id,name,code')
            ->get()
            ->map(fn (PropertyPlot $plot) => [
                'uuid'             => $plot->uuid,
                'plot_number'      => $plot->plot_number,
                'block_label'      => $plot->block_label,
                'phase_name'       => $plot->estatePhase?->name,
                'survey_reference' => $plot->survey_reference,
                'dimensions'       => $plot->dimensions,
                'area_sqm'         => $plot->area_sqm,
                'price_ngn'        => $plot->price_ngn,
                'grid_row'         => $plot->grid_row,
                'grid_col'         => $plot->grid_col,
                'status'           => $plot->status->value,
                'status_label'     => $plot->status->label(),
                'visual_color'     => $plot->status->visualColor(),
                'reserved_until'   => $plot->reserved_until?->toIso8601String(),
                'is_reserved_by_me'=> $user !== null && (int) $plot->reserved_by_user_id === (int) $user->id,
            ])
            ->values();

        $favourite = $user
            ? PropertyFavourite::where('user_id', $user->id)->where('property_id', $property->id)->first()
            : null;

        return Inertia::render('Properties/Show', [
            'property'             => $property,
            'plots'                => $plots,
            'referralCode'         => $request->query('ref', ''),
            'isFavourited'         => $favourite !== null,
            'notifyOnAvailability' => (bool) ($favourite?->notify_on_availability ?? false),
        ]);
    }

    /**
     * Display the authenticated user's saved/favourited properties & availability alert settings.
     */
    public function favourites(Request $request): Response
    {
        $favourites = PropertyFavourite::with([
            'property' => fn ($q) => $q->with(['media' => fn ($mq) => $mq->where('is_featured', true), 'estate:id,name,slug'])
                ->withCount(['plots as plots_available_count' => fn ($pq) => $pq->where('status', 'available')]),
        ])
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->paginate(12);

        return Inertia::render('Properties/Favourites', [
            'favourites' => $favourites,
        ]);
    }

    /**
     * Toggle a published property inside the authenticated user's favourites list.
     */
    public function toggleFavourite(Request $request, Property $property): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $isPublished = in_array($property->status, [PropertyStatus::ACTIVE, PropertyStatus::FULLY_FUNDED], true);
        $canManage = $user->hasRole('super_admin') || $user->can('manage_properties');
        abort_unless($isPublished || $canManage, 404);

        $result = $this->favouriteService->toggle($user, $property);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return back()->with('success', $result['favourited'] ? 'Property added to your favourites.' : 'Property removed from your favourites.');
    }

    /**
     * Update availability alert opt-in for a favourited property.
     */
    public function updateFavouriteAlert(Request $request, Property $property): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $isPublished = in_array($property->status, [PropertyStatus::ACTIVE, PropertyStatus::FULLY_FUNDED], true);
        $canManage = $user->hasRole('super_admin') || $user->can('manage_properties');
        abort_unless($isPublished || $canManage, 404);

        $validated = $request->validate([
            'notify_on_availability' => ['required', 'boolean'],
        ]);

        $fav = $this->favouriteService->setAlertPreference($user, $property, (bool) $validated['notify_on_availability']);

        if ($request->expectsJson()) {
            return response()->json([
                'favourited'             => true,
                'notify_on_availability' => $fav->notify_on_availability,
            ]);
        }

        return back()->with('success', 'Availability notification preference updated.');
    }

    /**
     * Reserve an available physical plot for an authenticated verified user.
     */
    public function reservePlot(Request $request, Property $property, PropertyPlot $plot): RedirectResponse|JsonResponse
    {
        if (! in_array($property->status, [PropertyStatus::ACTIVE, PropertyStatus::AVAILABLE], true)) {
            abort(404);
        }

        if ((int) $plot->property_id !== (int) $property->id) {
            abort(404);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $reserved = $this->plotInventoryService->reservePlot(
                $property,
                $plot,
                $request->user(),
                24,
                $validated['notes'] ?? null
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'status'         => $reserved->status->value,
                    'reserved_until' => $reserved->reserved_until?->toIso8601String(),
                ]);
            }

            return back()->with('success', "Plot [{$reserved->plot_number}] reserved for 24 hours.");
        } catch (PlotInventoryException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['plot' => $e->getMessage()]);
        }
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
