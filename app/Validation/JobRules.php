<?php

declare(strict_types=1);

namespace App\Validation;

/**
 * Validation rules for the job form. The same rule set will validate imported CSV rows (Phase 5).
 */
final class JobRules
{
    /** Money fields from the client's sheet, stored as typed (no formula is applied to them). Need the financial permission. */
    public const MONEY_FIELDS = ['estimated_total', 'deposit', 'grand_total', 'bh_total', 'paid'];

    /**
     * v1.62.0 (client: "I want the broker to be required"): required when a job is added or saved on its form. A CSV import keeps it
     * optional (old rows have no broker), and a job without one is not changed until it is next saved on the form.
     */
    public const FORM_REQUIRED = ['broker' => 'required|max:100', 'pickup_date' => 'required|date']; // pickup date: v1.77.0 (client)

    /**
     * @param bool $checkUnique false for bulk imports, which check duplicates themselves in one query
     * @return array<string,string>
     */
    public static function rules(?int $ignoreId = null, bool $withFinancials = false, bool $withCarrier = false, bool $checkUnique = true, bool $withAssignment = false): array
    {
        $unique = $checkUnique ? '|unique:jobs,job_number' . ($ignoreId !== null ? ',' . $ignoreId : '') : '';

        $rules = [
            'job_number' => "required|code|max:40{$unique}",
            'customer_first_name' => 'required|max:100',
            'customer_last_name' => 'required|max:100',
            'customer_phone' => 'nullable|phone|max:30',
            'customer_phone_2' => 'nullable|phone|max:30', // v1.86.0 (client)
            'customer_email' => 'nullable|email|max:190', // v1.86.0 (client)
            'pickup_date' => 'nullable|date',
            'first_available_date' => 'nullable|date', // v1.77.0: empty = TBA
            'from_location' => 'required|max:190',
            'to_location' => 'required|max:190',
            'job_location' => 'nullable|max:190',
            'cf' => 'nullable|money|min_value:0|max_value:99999999.99',
            'estimated_cf' => 'nullable|money|min_value:0|max_value:99999999.99',
            'job_lot' => 'nullable|max:60',
            'color' => 'nullable|max:60',
            'job_range' => 'nullable|max:60',
            'pads' => 'nullable|max:60',
            'pickup_time' => 'nullable|max:40',
            'reference' => 'nullable|max:100',
            'confirmed' => 'nullable|in:1',
            'e_signed' => 'nullable|in:1',
            'job_docs' => 'nullable|in:1',
            'bill_of_lading' => 'nullable|in:1',
            'broker' => 'nullable|max:100',
            'notes' => 'nullable|max:5000',
        ];

        if ($withFinancials) {
            $rules['balance'] = 'nullable|money|min_value:0|max_value:9999999999.99';
            $rules['storage_fee'] = 'nullable|money|min_value:0|max_value:9999999999.99'; // import column: becomes the override
            foreach (self::MONEY_FIELDS as $field) {
                $rules[$field] = 'nullable|money|min_value:0|max_value:9999999999.99';
            }
            $rules['storage_fee_override'] = 'nullable|money|min_value:0|max_value:9999999999.99';
            $rules['carrier_rate'] = 'nullable|money|min_value:0|max_value:9999.99'; // dollars per CF paid to the carrier
            $rules['discount'] = 'nullable|money|min_value:0|max_value:9999999999.99'; // taken off the Balance due
            $rules['paid_at_delivery'] = 'nullable|money|min_value:0|max_value:9999999999.99'; // recorded only
        }

        if ($withAssignment) {
            $rules['foreman_id'] = 'nullable|integer|exists:foremen,id';
            $rules['trip_id'] = 'nullable|integer|exists:trips,id';
        }

        if ($withCarrier) {
            // v1.70.0 (client): a job in Stage or In Transit always has a carrier and a driver, so editing one cannot empty them.
            // Like the Stage / In Transit dialog, this applies once the carrier list has names (with none, moves are one click).
            $rules += (\App\Services\CarrierList::required() ? ['carrier_name' => 'required|max:150', 'driver_name' => 'required|max:150'] : []) + self::dispatchRules();
        }

        return $rules;
    }

    /**
     * Carrier details are optional: a job moves to In Transit with one click, and these can be filled in while it is on the road.
     *
     * @return array<string,string>
     */
    public static function dispatchRules(): array
    {
        return [
            'carrier_name' => 'nullable|max:150',
            'driver_name' => 'nullable|max:150',
            'driver_phone' => 'nullable|phone|max:30',
        ];
    }

    /**
     * Dates that exist once a job has moved on, so they can be corrected when someone forgot to click on the day.
     *
     * @return array<string,string>
     */
    public static function dateRules(string $status): array
    {
        return match ($status) {
            'in_transit' => ['loaded_date' => 'nullable|date'],
            'delivered' => ['loaded_date' => 'nullable|date', 'delivery_date' => 'required|date'],
            default => [],
        };
    }

    /**
     * Cross-field checks on the corrected dates: nothing in the future, and delivery not before loading.
     *
     * @param array<string,mixed> $data validated
     * @return array<string,array<int,string>>
     */
    public static function dateProblems(array $data): array
    {
        $today = \App\Core\Clock::today();
        $errors = [];
        foreach (['loaded_date' => 'loaded', 'delivery_date' => 'delivery'] as $field => $word) {
            if (!empty($data[$field]) && (string) $data[$field] > $today) {
                $errors[$field][] = "The {$word} date cannot be in the future.";
            }
        }
        if (!empty($data['loaded_date']) && !empty($data['delivery_date']) && (string) $data['delivery_date'] < (string) $data['loaded_date']) {
            $errors['delivery_date'][] = 'The delivery date cannot be before the loaded date.';
        }
        return $errors;
    }

    /**
     * @return array<string,string>
     */
    public static function labels(): array
    {
        return [
            'job_number' => 'Job #',
            'customer_first_name' => 'First name',
            'customer_last_name' => 'Last name',
            'pickup_date' => 'Pickup date',
            'first_available_date' => '1st available date',
            'from_location' => 'From',
            'to_location' => 'To',
            'job_location' => 'Job location',
            'cf' => 'A-CF',
            'estimated_cf' => 'E-CF',
            'estimated_total' => 'E-Total',
            'deposit' => 'Deposit',
            'grand_total' => 'Grand total',
            'bh_total' => 'Total to BH',
            'paid' => 'Paid',
            'carrier_rate' => 'Carrier rate',
            'discount' => 'Discount',
            'paid_at_delivery' => 'Paid at delivery',
            'foreman_id' => 'Foreman',
            'trip_id' => 'Trip',
            'foreman' => 'Foreman',
            'trip_number' => 'Trip Number',
            'job_lot' => 'Job lot',
            'color' => 'Color',
            'job_range' => 'Range',
            'pads' => 'Pads',
            'pickup_time' => 'Pickup time',
            'reference' => 'Reference',
            'confirmed' => 'Confirmed',
            'e_signed' => 'E-Signed',
            'job_docs' => 'Job Docs',
            'bill_of_lading' => 'Bill of Lading',
            'broker' => 'Broker',
            'balance' => 'Balance',
            'storage_fee' => 'Storage fee',
            'storage_fee_override' => 'Storage fee override',
            'customer_phone' => 'Customer phone',
            'customer_phone_2' => 'Second phone',
            'customer_email' => 'Customer email',
            'loaded_date' => 'Loaded date',
            'delivery_date' => 'Delivery date',
            'notes' => 'Notes',
            'carrier_name' => 'Carrier name',
            'driver_name' => 'Driver name',
            'driver_phone' => 'Phone number',
            'delivered_on' => 'Delivery date',
        ];
    }
}
