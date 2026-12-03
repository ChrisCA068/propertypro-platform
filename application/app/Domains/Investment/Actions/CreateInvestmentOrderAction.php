<?php

namespace App\Domains\Investment\Actions;

use App\Domains\Financial\Exceptions\CurrencyMismatchException;
use App\Domains\Investment\Enums\InvestmentStatus;
use App\Domains\Investment\Exceptions\InsufficientPropertyUnitsException;
use App\Domains\Investment\Exceptions\PropertyNotInvestableException;
use App\Domains\Investment\Models\Investment;
use App\Domains\Investment\Services\InstalmentScheduleService;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\Property\Enums\InvestmentModel;
use App\Domains\Property\Enums\PropertyStatus;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateInvestmentOrderAction
{
    public function __construct(
        protected ?InstalmentScheduleService $instalmentScheduleService = null
    ) {
        $this->instalmentScheduleService ??= new InstalmentScheduleService();
    }

    /**
     * Creates an investment order with pessimistic unit locking and temporary reservation.
     *
     * @param User $user
     * @param Property $property
     * @param int $unitsCount
     * @param InvestmentModel|null $preferredModel
     * @param string $paymentPlan 'outright' or 'instalments'
     * @param int $instalmentCount Number of instalments when $paymentPlan === 'instalments'
     * @return Investment
     * @throws PropertyNotInvestableException
     * @throws InsufficientPropertyUnitsException
     */
    public function execute(
        User $user,
        Property $property,
        int $unitsCount = 1,
        ?InvestmentModel $preferredModel = null,
        string $paymentPlan = 'outright',
        int $instalmentCount = 3
    ): Investment {
        return DB::transaction(function () use ($user, $property, $unitsCount, $preferredModel, $paymentPlan, $instalmentCount) {
            $lockedProperty = Property::lockForUpdate()->findOrFail($property->id);

            if (strtoupper((string) $lockedProperty->currency) !== 'NGN') {
                throw new CurrencyMismatchException(
                    "Property [{$lockedProperty->title}] currency ({$lockedProperty->currency}) is invalid; only NGN investments are supported."
                );
            }

            // 1. Separate transaction control: Assert property has legal clearance for fractional sale
            if ($lockedProperty->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException(
                    "Property [{$lockedProperty->title}] is currently '{$lockedProperty->legal_clearance_status->value}' and has not completed legal due diligence for fractional investment."
                );
            }

            // 2. Separate visibility/listing control: Assert property status is open for investment
            if (! $lockedProperty->status->isInvestable()) {
                throw new PropertyNotInvestableException("Property [{$lockedProperty->title}] is currently {$lockedProperty->status->value} and not open for investment.");
            }

            $model = $preferredModel ?? $lockedProperty->investment_model;
            if ($model === InvestmentModel::HYBRID) {
                $model = InvestmentModel::FRACTIONAL;
            }

            if ($model === InvestmentModel::FRACTIONAL) {
                if ($lockedProperty->available_units === null || $lockedProperty->available_units < $unitsCount) {
                    throw new InsufficientPropertyUnitsException(
                        "Insufficient units available. Requested: {$unitsCount}, Available: " . ($lockedProperty->available_units ?? 0)
                    );
                }

                $unitPrice = (float) $lockedProperty->price_per_unit;
                $totalAmount = round($unitPrice * $unitsCount, 2);

                if ($totalAmount < (float) $lockedProperty->min_investment_amount) {
                    throw new PropertyNotInvestableException(
                        "Investment amount ($totalAmount) is below the property minimum (" . $lockedProperty->min_investment_amount . ")."
                    );
                }

                // Decrement available units atomically
                $lockedProperty->decrement('available_units', $unitsCount);

                if ($lockedProperty->fresh()->available_units === 0) {
                    $lockedProperty->update(['status' => PropertyStatus::FULLY_FUNDED]);
                }
            } else {
                // Whole property syndication
                $unitsCount = 1;
                $unitPrice = (float) $lockedProperty->price_total;
                $totalAmount = $unitPrice;

                $lockedProperty->update([
                    'available_units' => 0,
                    'status'          => PropertyStatus::FULLY_FUNDED,
                ]);
            }

            $isInstalmentPlan = $paymentPlan === 'instalments';
            if ($isInstalmentPlan) {
                if (! $lockedProperty->supports_instalments) {
                    throw new PropertyNotInvestableException(
                        "Property [{$lockedProperty->title}] does not support instalment payment plans."
                    );
                }

                if ($instalmentCount < 2 || $instalmentCount > 12) {
                    throw new PropertyNotInvestableException('Instalment plans must contain between 2 and 12 scheduled instalments.');
                }
            }

            $investment = Investment::create([
                'uuid'             => (string) Str::uuid(),
                'investment_model' => $model,
                'user_id'          => $user->id,
                'property_id'      => $lockedProperty->id,
                'currency'         => $lockedProperty->currency,
                'units_count'      => $unitsCount,
                'unit_price'       => $unitPrice,
                'total_amount'     => $totalAmount,
                'status'           => InvestmentStatus::PENDING_PAYMENT,
                'reserved_until'   => $isInstalmentPlan ? null : now()->addMinutes(30),
            ]);

            if ($isInstalmentPlan) {
                $this->instalmentScheduleService->generateSchedule($investment, $instalmentCount);
            }

            return $investment;
        });
    }
}
