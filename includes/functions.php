<?php
/**
 * functions.php — Application Helper Functions
 * Bhagirathi Enterprises
 *
 * This file must be included after db.php (needs get_pdo() available).
 * Session must be started before calling any session-dependent helpers.
 */

// Guard: prevent direct browser access
if (!defined('BASE_URL')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

// ─────────────────────────────────────────────────────────────────────────────
// 1. COMPANY SETTINGS
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Fetch the company profile row from the company_settings table.
 *
 * @return array<string, mixed>  e.g. ['company_name' => 'Bhagirathi Enterprises', 'state_code' => '09', ...]
 */
function get_company_settings(): array
{
    try {
        $pdo  = get_pdo();
        $stmt = $pdo->query('SELECT * FROM company_settings ORDER BY id ASC LIMIT 1');
        $row  = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row && is_array($row)) {
            $_SESSION['company_settings'] = $row;
            return $row;
        }
        return [];

    } catch (PDOException $e) {
        error_log('[Bhagirathi] get_company_settings failed: ' . $e->getMessage());
        return [];
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. DOCUMENT NUMBER GENERATORS
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Generate the next quotation number in format: BE/QTN/2026-27/001
 *
 * Reads the current maximum sequence from the quotations table and
 * increments by 1, zero-padded to 3 digits.
 *
 * @param  PDO    $pdo
 * @return string e.g. "BE/QTN/2026-27/001"
 */
function generate_quotation_number(PDO $pdo): string
{
    $fy     = get_financial_year();
    $prefix = "BE/QTN/{$fy}/";

    try {
        // Extract the numeric suffix from existing quotation numbers for this FY
        $stmt = $pdo->prepare(
            "SELECT MAX(CAST(SUBSTRING_INDEX(quotation_number, '/', -1) AS UNSIGNED)) AS max_seq
             FROM quotations
             WHERE quotation_number LIKE ?"
        );
        $stmt->execute([$prefix . '%']);
        $row    = $stmt->fetch();
        $nextNo = ((int) ($row['max_seq'] ?? 0)) + 1;

    } catch (PDOException $e) {
        error_log('[Bhagirathi] generate_quotation_number failed: ' . $e->getMessage());
        $nextNo = 1;
    }

    return $prefix . str_pad((string) $nextNo, 3, '0', STR_PAD_LEFT);
}

/**
 * Generate the next invoice number in format: BE/INV/2026-27/001
 *
 * @param  PDO    $pdo
 * @return string e.g. "BE/INV/2026-27/001"
 */
function generate_invoice_number(PDO $pdo): string
{
    $fy     = get_financial_year();
    $prefix = "BE/INV/{$fy}/";

    try {
        $stmt = $pdo->prepare(
            "SELECT MAX(CAST(SUBSTRING_INDEX(invoice_number, '/', -1) AS UNSIGNED)) AS max_seq
             FROM invoices
             WHERE invoice_number LIKE ?"
        );
        $stmt->execute([$prefix . '%']);
        $row    = $stmt->fetch();
        $nextNo = ((int) ($row['max_seq'] ?? 0)) + 1;

    } catch (PDOException $e) {
        error_log('[Bhagirathi] generate_invoice_number failed: ' . $e->getMessage());
        $nextNo = 1;
    }

    return $prefix . str_pad((string) $nextNo, 3, '0', STR_PAD_LEFT);
}

/**
 * Generate the next work order number in format: BE/WO/2026-27/001
 *
 * @param  PDO    $pdo
 * @return string e.g. "BE/WO/2026-27/001"
 */
function generate_work_order_number(PDO $pdo): string
{
    $fy     = get_financial_year();
    $prefix = "BE/WO/{$fy}/";

    try {
        $stmt = $pdo->prepare(
            "SELECT MAX(CAST(SUBSTRING_INDEX(work_order_number, '/', -1) AS UNSIGNED)) AS max_seq
             FROM work_orders
             WHERE work_order_number LIKE ?"
        );
        $stmt->execute([$prefix . '%']);
        $row    = $stmt->fetch();
        $nextNo = ((int) ($row['max_seq'] ?? 0)) + 1;

    } catch (PDOException $e) {
        error_log('[Bhagirathi] generate_work_order_number failed: ' . $e->getMessage());
        $nextNo = 1;
    }

    return $prefix . str_pad((string) $nextNo, 3, '0', STR_PAD_LEFT);
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. NUMBER TO WORDS (Indian Numbering System)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Convert a numeric amount to Indian Rupees in words.
 *
 * Examples:
 *   45000     → "Rupees Forty-Five Thousand Only"
 *   1234567   → "Rupees Twelve Lakh Thirty-Four Thousand Five Hundred Sixty-Seven Only"
 *   1500.50   → "Rupees One Thousand Five Hundred and Paise Fifty Only"
 *
 * @param  int|float $number  Positive number (decimals treated as paise)
 * @return string
 */
function number_to_words(int|float $number): string
{
    // Split into rupees and paise
    $number   = abs((float) $number);
    $rupees   = (int) floor($number);
    $paise    = (int) round(($number - $rupees) * 100);

    $words = 'Rupees ' . _ntw_convert($rupees);

    if ($paise > 0) {
        $words .= ' and Paise ' . _ntw_convert($paise);
    }

    return trim($words) . ' Only';
}

/**
 * Internal recursive helper — converts an integer to words using
 * the Indian place-value system (Crore → Lakh → Thousand → Hundred → …).
 *
 * @internal
 */
function _ntw_convert(int $n): string
{
    if ($n === 0) {
        return 'Zero';
    }

    $ones = [
        '',        'One',       'Two',       'Three',    'Four',
        'Five',    'Six',       'Seven',     'Eight',    'Nine',
        'Ten',     'Eleven',    'Twelve',    'Thirteen', 'Fourteen',
        'Fifteen', 'Sixteen',   'Seventeen', 'Eighteen', 'Nineteen',
    ];

    $tens = [
        '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty',
        'Sixty', 'Seventy', 'Eighty', 'Ninety',
    ];

    $result = '';

    // Crores (10,000,000)
    if ($n >= 10000000) {
        $result .= _ntw_convert((int) ($n / 10000000)) . ' Crore ';
        $n       %= 10000000;
    }

    // Lakhs (100,000)
    if ($n >= 100000) {
        $result .= _ntw_convert((int) ($n / 100000)) . ' Lakh ';
        $n       %= 100000;
    }

    // Thousands
    if ($n >= 1000) {
        $result .= _ntw_convert((int) ($n / 1000)) . ' Thousand ';
        $n       %= 1000;
    }

    // Hundreds
    if ($n >= 100) {
        $result .= $ones[(int) ($n / 100)] . ' Hundred ';
        $n       %= 100;
    }

    // Tens and ones
    if ($n > 0) {
        if ($n < 20) {
            $result .= $ones[$n] . ' ';
        } else {
            $ten  = $tens[(int) ($n / 10)];
            $one  = $ones[$n % 10];
            $result .= ($one !== '') ? "{$ten}-{$one} " : "{$ten} ";
        }
    }

    return trim($result);
}

// ─────────────────────────────────────────────────────────────────────────────
// 4. GST CALCULATION (procedural wrapper — delegates to GSTEngine if loaded)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Calculate GST amounts for a given taxable amount and rate.
 *
 * Returns CGST + SGST for intra-state, IGST for inter-state.
 *
 * @param  float  $taxable_amount
 * @param  float  $gst_rate          e.g. 18 for 18%
 * @param  string $seller_state_code  2-digit GST state code
 * @param  string $buyer_state_code   2-digit GST state code
 *
 * @return array {
 *   cgst_rate   float
 *   sgst_rate   float
 *   igst_rate   float
 *   cgst_amount float
 *   sgst_amount float
 *   igst_amount float
 *   total_tax   float
 *   is_interstate bool
 * }
 */
function calculate_gst(
    float  $taxable_amount,
    float  $gst_rate,
    string $seller_state_code,
    string $buyer_state_code
): array {
    $is_interstate = (trim($seller_state_code) !== trim($buyer_state_code));

    if ($is_interstate) {
        $igst_amount = round($taxable_amount * ($gst_rate / 100), 2);
        return [
            'cgst_rate'    => 0.0,
            'sgst_rate'    => 0.0,
            'igst_rate'    => $gst_rate,
            'cgst_amount'  => 0.0,
            'sgst_amount'  => 0.0,
            'igst_amount'  => $igst_amount,
            'total_tax'    => $igst_amount,
            'is_interstate'=> true,
        ];
    }

    $half_rate   = $gst_rate / 2;
    $cgst_amount = round($taxable_amount * ($half_rate / 100), 2);
    $sgst_amount = $cgst_amount; // always equal for standard GST

    return [
        'cgst_rate'    => $half_rate,
        'sgst_rate'    => $half_rate,
        'igst_rate'    => 0.0,
        'cgst_amount'  => $cgst_amount,
        'sgst_amount'  => $sgst_amount,
        'igst_amount'  => 0.0,
        'total_tax'    => $cgst_amount + $sgst_amount,
        'is_interstate'=> false,
    ];
}

// ─────────────────────────────────────────────────────────────────────────────
// 5. FORMATTING HELPERS
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Format a number as Indian currency string.
 *
 * Uses the Indian numbering system: last 3 digits grouped, then every 2.
 * Examples:
 *   1234567.89  →  "₹12,34,567.89"
 *   1000        →  "₹1,000.00"
 *
 * @param  int|float $amount
 * @return string
 */
function format_currency(int|float $amount): string
{
    $amount   = number_format(abs((float) $amount), 2, '.', '');
    $sign     = ($amount < 0) ? '-' : '';
    [$int, $dec] = explode('.', $amount);

    // Indian grouping: rightmost 3 digits, then groups of 2
    if (strlen($int) > 3) {
        $last3  = substr($int, -3);
        $rest   = substr($int, 0, -3);
        $rest   = rtrim(chunk_split(strrev($rest), 2, ','), ',');
        $int    = strrev($rest) . ',' . $last3;
    }

    return $sign . '₹' . $int . '.' . $dec;
}

// ─────────────────────────────────────────────────────────────────────────────
// 6. INPUT SANITISATION & VALIDATION
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Sanitise a user-supplied string: trim whitespace and escape HTML entities.
 *
 * @param  string $data
 * @return string
 */
function sanitize_input(string $data): string
{
    return htmlspecialchars(trim($data), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Validate a 15-character Indian GSTIN.
 *
 * Format:  2-digit state code  +  10-char PAN  +  1 entity number  +
 *          'Z' default char  +  1 checksum digit/alpha
 * Example: 27AABCU9603R1ZM
 *
 * @param  string $gstin
 * @return bool
 */
function validate_gstin(string $gstin): bool
{
    // Pattern breakdown:
    // ^[0-9]{2}      — 2-digit state code (01–37, 97, 99)
    // [A-Z]{5}       — first 5 chars of PAN (alpha)
    // [0-9]{4}       — next 4 chars of PAN (numeric)
    // [A-Z]{1}       — last char of PAN (alpha)
    // [1-9A-Z]{1}    — entity number (1–9 or A–Z)
    // Z              — always 'Z' per GST spec
    // [0-9A-Z]{1}$   — checksum character
    $pattern = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/';

    return (bool) preg_match($pattern, strtoupper(trim($gstin)));
}

// ─────────────────────────────────────────────────────────────────────────────
// 7. API RESPONSE HELPER
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Send a standardised JSON API response and terminate execution.
 *
 * @param  string $status   'success' | 'error' | 'warning'
 * @param  string $message  Human-readable message
 * @param  array  $data     Additional payload (optional)
 * @return never
 */
function send_json_response(string $status, string $message, array $data = []): never
{
    // Prevent any previously buffered HTML from leaking into JSON
    if (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Type: application/json; charset=utf-8');

    // HTTP status code mapping
    $httpCode = match ($status) {
        'success' => 200,
        'created' => 201,
        'warning' => 200,
        'error'   => 400,
        'unauthorized' => 401,
        'forbidden'    => 403,
        'not_found'    => 404,
        default   => 200,
    };
    http_response_code($httpCode);

    echo json_encode(
        array_merge(['status' => $status, 'message' => $message], $data),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// 8. FINANCIAL YEAR UTILITY
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Return the current Indian financial year string.
 *
 * India's FY runs April 1 → March 31.
 * Examples:
 *   Called in January  2026 → "2025-26"
 *   Called in April    2026 → "2026-27"
 *   Called in December 2026 → "2026-27"
 *
 * @return string  e.g. "2026-27"
 */
function get_financial_year(): string
{
    $month = (int) date('n'); // 1–12
    $year  = (int) date('Y');

    if ($month >= 4) {
        // April–December: FY started this calendar year
        $fyStart = $year;
    } else {
        // January–March: FY started last calendar year
        $fyStart = $year - 1;
    }

    $fyEnd = $fyStart + 1;

    // Return short year for end: 2026 → "26"
    return $fyStart . '-' . substr((string) $fyEnd, -2);
}

// ─────────────────────────────────────────────────────────────────────────────
// 9. SESSION & AUTH HELPERS
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Check whether an admin is currently logged in.
 *
 * Requires session to be started before calling.
 *
 * @return bool
 */
function is_logged_in(): bool
{
    return isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']);
}

/**
 * Redirect to a URL and halt execution.
 *
 * @param  string $url  Absolute or relative URL
 * @return never
 */
function redirect(string $url): never
{
    // Sanitise to prevent header-injection (allow only safe chars)
    $url = filter_var($url, FILTER_SANITIZE_URL);
    header('Location: ' . $url, true, 302);
    exit;
}
