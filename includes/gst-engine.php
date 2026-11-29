<?php
/**
 * gst-engine.php — GST Calculation Engine
 * Bhagirathi Enterprises
 *
 * Provides a self-contained class for GST tax computations on
 * single line-items and full invoice/quotation summaries.
 *
 * Usage:
 *   $summary = GSTEngine::calculate($items, '27', '29');
 *   $line    = GSTEngine::calculateLineItem(10, 500, 5, 18, false);
 */

class GSTEngine
{
    // ─── Public API ───────────────────────────────────────────────────────────

    /**
     * Calculate full invoice/quotation summary from an array of line items.
     *
     * @param  array  $items            Array of line item arrays. Each item must have:
     *                                    'qty'              (float)
     *                                    'rate'             (float)  — unit price before discount
     *                                    'discount_percent' (float)  — 0–100
     *                                    'gst_rate'         (float)  — e.g. 18 for 18%
     * @param  string $seller_state_code  2-digit state code of seller (e.g. '27' = Maharashtra)
     * @param  string $buyer_state_code   2-digit state code of buyer
     *
     * @return array {
     *   subtotal        float   Sum of (qty × rate) before discounts
     *   total_discount  float   Sum of all discount amounts
     *   taxable_value   float   subtotal - total_discount
     *   cgst_amount     float   Central GST (intra-state only, else 0)
     *   sgst_amount     float   State GST  (intra-state only, else 0)
     *   igst_amount     float   Integrated GST (inter-state only, else 0)
     *   total_tax       float   cgst + sgst + igst
     *   total_before_round float
     *   round_off       float   Difference after PHP round()
     *   grand_total     float   Final rounded grand total
     *   is_interstate   bool
     *   line_items      array   Processed line items with computed fields
     * }
     */
    public static function calculate(
        array  $items,
        string $seller_state_code,
        string $buyer_state_code
    ): array {
        $is_interstate = (trim($seller_state_code) !== trim($buyer_state_code));

        $subtotal       = 0.0;
        $total_discount = 0.0;
        $taxable_value  = 0.0;
        $cgst_amount    = 0.0;
        $sgst_amount    = 0.0;
        $igst_amount    = 0.0;
        $processed_items = [];

        foreach ($items as $index => $item) {
            // Provide safe defaults for optional fields
            $qty              = (float) ($item['qty']              ?? 1);
            $rate             = (float) ($item['rate']             ?? 0);
            $discount_percent = (float) ($item['discount_percent'] ?? 0);
            $gst_rate         = (float) ($item['gst_rate']         ?? 0);

            $line = self::calculateLineItem($qty, $rate, $discount_percent, $gst_rate, $is_interstate);

            // Accumulate totals
            $subtotal       += $line['gross_amount'];   // before discount
            $total_discount += $line['discount_amount'];
            $taxable_value  += $line['taxable_amount'];
            $cgst_amount    += $line['cgst_amount'];
            $sgst_amount    += $line['sgst_amount'];
            $igst_amount    += $line['igst_amount'];

            // Carry original item data along with computed fields
            $processed_items[$index] = array_merge($item, $line);
        }

        $total_tax         = $cgst_amount + $sgst_amount + $igst_amount;
        $total_before_round = $taxable_value + $total_tax;
        $grand_total        = round($total_before_round); // round to nearest rupee
        $round_off          = $grand_total - $total_before_round;

        return [
            'subtotal'          => round($subtotal,       2),
            'total_discount'    => round($total_discount, 2),
            'taxable_value'     => round($taxable_value,  2),
            'cgst_amount'       => round($cgst_amount,    2),
            'sgst_amount'       => round($sgst_amount,    2),
            'igst_amount'       => round($igst_amount,    2),
            'total_tax'         => round($total_tax,      2),
            'total_before_round'=> round($total_before_round, 2),
            'round_off'         => round($round_off,      2),
            'grand_total'       => $grand_total,
            'is_interstate'     => $is_interstate,
            'line_items'        => $processed_items,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Calculate tax amounts for a single line item.
     *
     * @param  float $qty              Quantity
     * @param  float $rate             Unit rate (before discount)
     * @param  float $discount_percent Discount percentage (0–100)
     * @param  float $gst_rate         GST rate percentage (0, 5, 12, 18, 28 …)
     * @param  bool  $is_interstate    true → IGST; false → CGST + SGST
     *
     * @return array {
     *   gross_amount    float  qty × rate
     *   discount_amount float  discount on gross
     *   taxable_amount  float  gross - discount
     *   gst_rate        float  as supplied
     *   cgst_rate       float  gst_rate / 2 (intra) or 0
     *   sgst_rate       float  gst_rate / 2 (intra) or 0
     *   igst_rate       float  gst_rate     (inter) or 0
     *   cgst_amount     float
     *   sgst_amount     float
     *   igst_amount     float
     *   total_tax       float
     *   line_total      float  taxable + tax
     * }
     */
    public static function calculateLineItem(
        float $qty,
        float $rate,
        float $discount_percent,
        float $gst_rate,
        bool  $is_interstate
    ): array {
        $gross_amount    = $qty * $rate;
        $discount_amount = $gross_amount * ($discount_percent / 100);
        $taxable_amount  = $gross_amount - $discount_amount;

        if ($is_interstate) {
            // Inter-state supply → IGST only
            $igst_rate   = $gst_rate;
            $igst_amount = $taxable_amount * ($igst_rate / 100);
            $cgst_rate   = 0.0;
            $sgst_rate   = 0.0;
            $cgst_amount = 0.0;
            $sgst_amount = 0.0;
        } else {
            // Intra-state supply → CGST + SGST (each half of GST rate)
            $cgst_rate   = $gst_rate / 2;
            $sgst_rate   = $gst_rate / 2;
            $cgst_amount = $taxable_amount * ($cgst_rate / 100);
            $sgst_amount = $taxable_amount * ($sgst_rate / 100);
            $igst_rate   = 0.0;
            $igst_amount = 0.0;
        }

        $total_tax  = $cgst_amount + $sgst_amount + $igst_amount;
        $line_total = $taxable_amount + $total_tax;

        return [
            'gross_amount'    => round($gross_amount,    2),
            'discount_amount' => round($discount_amount, 2),
            'taxable_amount'  => round($taxable_amount,  2),
            'gst_rate'        => $gst_rate,
            'cgst_rate'       => $cgst_rate,
            'sgst_rate'       => $sgst_rate,
            'igst_rate'       => $igst_rate,
            'cgst_amount'     => round($cgst_amount,     2),
            'sgst_amount'     => round($sgst_amount,     2),
            'igst_amount'     => round($igst_amount,     2),
            'total_tax'       => round($total_tax,       2),
            'line_total'      => round($line_total,      2),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Returns all Indian State/UT GST codes as [code => name] map.
     * Source: GST Council official list.
     *
     * @return array<string, string>
     */
    public static function getStateCodes(): array
    {
        return [
            '01' => 'Jammu & Kashmir',
            '02' => 'Himachal Pradesh',
            '03' => 'Punjab',
            '04' => 'Chandigarh',
            '05' => 'Uttarakhand',
            '06' => 'Haryana',
            '07' => 'Delhi',
            '08' => 'Rajasthan',
            '09' => 'Uttar Pradesh',
            '10' => 'Bihar',
            '11' => 'Sikkim',
            '12' => 'Arunachal Pradesh',
            '13' => 'Nagaland',
            '14' => 'Manipur',
            '15' => 'Mizoram',
            '16' => 'Tripura',
            '17' => 'Meghalaya',
            '18' => 'Assam',
            '19' => 'West Bengal',
            '20' => 'Jharkhand',
            '21' => 'Odisha',
            '22' => 'Chhattisgarh',
            '23' => 'Madhya Pradesh',
            '24' => 'Gujarat',
            '25' => 'Daman & Diu',          // merged with Dadra & NH as UT 38
            '26' => 'Dadra & Nagar Haveli',  // merged UT (now code 26/38)
            '27' => 'Maharashtra',
            '28' => 'Andhra Pradesh',        // old; now split
            '29' => 'Karnataka',
            '30' => 'Goa',
            '31' => 'Lakshadweep',
            '32' => 'Kerala',
            '33' => 'Tamil Nadu',
            '34' => 'Puducherry',
            '35' => 'Andaman & Nicobar Islands',
            '36' => 'Telangana',
            '37' => 'Andhra Pradesh',        // post-bifurcation
            '38' => 'Ladakh',
            '97' => 'Other Territory',
            '99' => 'Centre Jurisdiction',
        ];
    }
}
