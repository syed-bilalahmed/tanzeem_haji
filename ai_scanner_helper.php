<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Return standard fixed row titles for Monthly Ledger Income or Expense sheets.
 */
function tanzeem_ai_fixed_sources(string $type = 'income'): array {
    if ($type === 'expense') {
        return [
            'مسجد بجلی بل',
            'دربار گیس بل',
            'مسجد امام وظیفہ',
            'مسجد خا دم وظیفہ',
            'گدی نشین وظیفہ',
        ];
    }

    return [
        'تندور کا کرایہ',
        'دوکاندار جان محمد',
        'دوکاندار واجد',
        'دوکاندار ملنگ شاد',
        'اسلم خاکروب',
        'دربار صندوق',
        'مسجد اندرون صندوق',
        'مسجد بیرون صندوق',
    ];
}

/**
 * Ensure the isolated AI configuration table exists (kept separate from public `settings`).
 */
function tanzeem_ai_ensure_config_table(PDO $pdo): void {
    static $ensured = [];
    $pdoId = spl_object_id($pdo);
    if (!empty($ensured[$pdoId])) {
        return;
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS tanzeem_ai_config (
        config_key VARCHAR(64) NOT NULL PRIMARY KEY,
        config_value TEXT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ensured[$pdoId] = true;
}

/**
 * Resolve Gemini API key from environment first, then isolated DB config.
 * Returns ['key' => string, 'source' => 'env'|'db'|'none'].
 */
function tanzeem_ai_resolve_key(PDO $pdo): array {
    foreach (['GEMINI_API_KEY', 'GOOGLE_API_KEY'] as $envName) {
        $val = getenv($envName);
        if (($val === false || $val === '') && isset($_ENV[$envName])) {
            $val = $_ENV[$envName];
        }
        if (($val === false || $val === '') && isset($_SERVER[$envName])) {
            $val = $_SERVER[$envName];
        }
        if (is_string($val) && trim($val) !== '') {
            return ['key' => trim($val), 'source' => 'env'];
        }
    }

    try {
        tanzeem_ai_ensure_config_table($pdo);
        $stmt = $pdo->prepare("SELECT config_value FROM tanzeem_ai_config WHERE config_key = 'gemini_api_key' LIMIT 1");
        $stmt->execute();
        $dbKey = trim((string)$stmt->fetchColumn());
        if ($dbKey !== '') {
            return ['key' => $dbKey, 'source' => 'db'];
        }
    } catch (Throwable $e) {
        // Ignore DB lookup errors cleanly
    }

    return ['key' => '', 'source' => 'none'];
}

/**
 * Safe public status summary for UI/Settings without ever exposing the raw key.
 */
function tanzeem_ai_key_status(PDO $pdo): array {
    $resolved = tanzeem_ai_resolve_key($pdo);
    $key = $resolved['key'];
    $len = strlen($key);
    $masked = '';
    if ($len > 8) {
        $masked = substr($key, 0, 4) . str_repeat('•', 8) . substr($key, -4);
    } elseif ($len > 0) {
        $masked = str_repeat('•', $len);
    }

    return [
        'configured' => ($key !== ''),
        'source' => $resolved['source'],
        'masked' => $masked,
    ];
}

/**
 * Save or clear the admin-configured Gemini API key in isolated DB config.
 */
function tanzeem_ai_save_db_key(PDO $pdo, string $apiKey): void {
    tanzeem_ai_ensure_config_table($pdo);
    $trimmed = trim($apiKey);
    if ($trimmed === '') {
        $pdo->prepare("DELETE FROM tanzeem_ai_config WHERE config_key = 'gemini_api_key'")->execute();
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO tanzeem_ai_config (config_key, config_value)
        VALUES ('gemini_api_key', ?)
        ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)");
    $stmt->execute([$trimmed]);
}

/**
 * Normalize Hindi/Urdu/Arabic digits to ASCII digits and sanitize numbers.
 */
function tanzeem_ai_clean_number($value): float {
    if (is_int($value) || is_float($value)) {
        return max(0.0, round((float)$value, 2));
    }

    $str = trim((string)$value);
    if ($str === '' || $str === '-') {
        return 0.0;
    }

    $urduDigits = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩','٫','٬'];
    $asciiDigits = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9','.', ''];
    $str = str_replace($urduDigits, $asciiDigits, $str);
    $str = preg_replace('/[^\d.]/', '', $str);
    if ($str === '' || !is_numeric($str)) {
        return 0.0;
    }

    return max(0.0, round((float)$str, 2));
}

/**
 * Validate and normalize an extracted date string against fallback month/year.
 */
function tanzeem_ai_normalize_date(string $rawDate, int $fallbackMonth, int $fallbackYear): string {
    $fallbackDate = sprintf('%04d-%02d-01', $fallbackYear, $fallbackMonth);
    $rawDate = trim($rawDate);
    if ($rawDate === '') {
        return $fallbackDate;
    }

    $urduDigits = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
    $asciiDigits = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'];
    $rawDate = str_replace($urduDigits, $asciiDigits, $rawDate);

    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $rawDate, $m)) {
        $y = (int)$m[1];
        $mo = (int)$m[2];
        $d = (int)$m[3];
        if (checkdate($mo, $d, $y) && $y >= 2020 && $y <= 2050) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }

    if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})(?:[-\/.](\d{2,4}))?$/', $rawDate, $m)) {
        $d = (int)$m[1];
        $mo = (int)$m[2];
        $y = !empty($m[3]) ? (int)$m[3] : $fallbackYear;
        if ($y < 100) {
            $y += 2000;
        }
        if (checkdate($mo, $d, $y) && $y >= 2020 && $y <= 2050) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }

    if (preg_match('/^\d{1,2}$/', $rawDate)) {
        $d = (int)$rawDate;
        if (checkdate($fallbackMonth, $d, $fallbackYear)) {
            return sprintf('%04d-%02d-%02d', $fallbackYear, $fallbackMonth, $d);
        }
    }

    return $fallbackDate;
}

/**
 * Validate and extract raw base64 image data + MIME type from browser canvas upload.
 */
function tanzeem_ai_decode_image_payload(string $rawBase64, string $mimeType = 'image/jpeg'): array {
    $rawBase64 = trim($rawBase64);
    $mimeType = strtolower(trim($mimeType));
    if (preg_match('#^data:(image/[a-zA-Z0-9+.-]+);base64,(.*)$#s', $rawBase64, $m)) {
        $mimeType = strtolower($m[1]);
        $rawBase64 = $m[2];
    }
    $rawBase64 = preg_replace('/\s+/', '', $rawBase64);

    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mimeType, $allowedMimes, true)) {
        return ['ok' => false, 'error' => 'غیر موزوں تصویر فارمیٹ۔ صرف JPG، PNG یا WebP تصویر اپلوڈ کریں۔'];
    }

    $binary = base64_decode($rawBase64, true);
    if ($binary === false || strlen($binary) < 64) {
        return ['ok' => false, 'error' => 'تصویر درست نہیں پڑھی جا سکی۔ دوبارہ تصویر منتخب کریں۔'];
    }
    if (strlen($binary) > 4 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'تصویر کا سائز 4 MB سے زیادہ ہے۔ براہِ کرم دوبارہ منتخب کریں تاکہ خودکار کمپریشن ہو سکے۔'];
    }

    return ['ok' => true, 'base64' => $rawBase64, 'mime_type' => $mimeType];
}

/**
 * Shared Gemini Interactions REST client (`gemini-helium`, fallback `gemini-3.5-flash-lite`)
 * returning decoded JSON structured output.
 */
function tanzeem_ai_call_gemini(
    string $apiKey,
    string $systemInstruction,
    string $userPrompt,
    string $base64Image,
    string $mimeType,
    array $schema,
    string $resolution = 'high'
): array {
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mimeType, $allowedMimes, true)) {
        return ['ok' => false, 'error' => 'غیر موزوں تصویر فارمیٹ۔ صرف JPG، PNG یا WebP تصویر اپلوڈ کریں۔'];
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension فعال نہیں ہے۔'];
    }

    $resLevel = ($resolution === 'ultra_high') ? 'ultra_high' : 'high';
    $modelsToTry = ['gemini-helium', 'gemini-3.5-flash-lite'];
    $lastError = 'AI سروس سے جواب موصول نہیں ہوا۔';

    foreach ($modelsToTry as $modelName) {
        $payload = [
            'model' => $modelName,
            'store' => false,
            'system_instruction' => $systemInstruction,
            'generation_config' => [
                'thinking_level' => ($modelName === 'gemini-helium' ? 'medium' : 'low'),
                'max_output_tokens' => 32768,
            ],
            'input' => [
                ['type' => 'text', 'text' => $userPrompt],
                [
                    'type' => 'image',
                    'data' => $base64Image,
                    'mime_type' => $mimeType,
                    'resolution' => $resLevel,
                ],
            ],
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => $schema,
            ],
        ];

        $ch = curl_init('https://generativelanguage.googleapis.com/v1/interactions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $apiKey,
                'Api-Revision: 2026-05-20',
            ],
            CURLOPT_TIMEOUT => 55,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);

        $rawResponse = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawResponse === false || $curlErr !== '') {
            $lastError = 'نیٹ ورک خرابی: ' . $curlErr;
            continue;
        }

        $decoded = json_decode($rawResponse, true);
        if ($httpCode === 401 || $httpCode === 403) {
            $msg = $decoded['error']['message'] ?? 'Invalid or unauthorized Gemini API key.';
            return ['ok' => false, 'error' => 'Gemini API Key درست نہیں ہے یا اجازت نہیں: ' . $msg];
        }

        if ($httpCode === 429) {
            $lastError = 'Gemini API کی مفت حد (Rate Limit) عارضی طور پر پوری ہو گئی ہے۔ چند سیکنڈ بعد دوبارہ کوشش کریں۔';
            continue;
        }

        if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded)) {
            $apiMsg = $decoded['error']['message'] ?? ('HTTP ' . $httpCode);
            $lastError = 'AI API خرابی (' . $modelName . '): ' . $apiMsg;
            continue;
        }

        $outputText = '';
        if (!empty($decoded['steps']) && is_array($decoded['steps'])) {
            foreach ($decoded['steps'] as $step) {
                if (($step['type'] ?? '') === 'model_output' && !empty($step['content']) && is_array($step['content'])) {
                    foreach ($step['content'] as $block) {
                        if (($block['type'] ?? '') === 'text' && isset($block['text'])) {
                            $outputText .= $block['text'];
                        }
                    }
                }
            }
        }
        if ($outputText === '' && isset($decoded['output_text'])) {
            $outputText = (string)$decoded['output_text'];
        }

        $outputText = trim($outputText);
        if (str_starts_with($outputText, '```')) {
            $outputText = preg_replace('/^```(?:json)?\s*/i', '', $outputText);
            $outputText = preg_replace('/\s*```$/', '', $outputText);
        }

        $parsed = json_decode($outputText, true);
        if (!is_array($parsed)) {
            $lastError = 'AI سے حاصل کردہ JSON ڈیٹا مکمل نہیں تھا (' . $modelName . ')۔ براہِ کرم صاف تصویر کے ساتھ دوبارہ کوشش کریں۔';
            continue;
        }

        return [
            'ok' => true,
            'model' => $modelName,
            'data' => $parsed,
        ];
    }

    return ['ok' => false, 'error' => $lastError];
}

/**
 * Call Gemini Interactions REST API (`gemini-helium`, fallback `gemini-3.5-flash-lite`)
 * to extract structured ledger entries from a manual register photo.
 */
function tanzeem_ai_scan_register(string $apiKey, string $base64Image, string $mimeType, array $options = []): array {
    $ledgerType = ($options['type'] ?? 'income') === 'expense' ? 'expense' : 'income';
    $targetMonth = max(1, min(12, (int)($options['month'] ?? date('m'))));
    $targetYear = max(2020, min(2050, (int)($options['year'] ?? date('Y'))));
    $resolution = ($options['resolution'] ?? 'high') === 'ultra_high' ? 'ultra_high' : 'high';
    $monthLabel = date('F', mktime(0, 0, 0, $targetMonth, 10));

    $fixedList = tanzeem_ai_fixed_sources($ledgerType);
    $fixedBulletList = implode(', ', $fixedList);

    $systemInstruction = <<<SYS
You are a precise bilingual (Urdu + English) accounting clerk for "Tanzeem Olad Hazrat Haji Bahadur (RA), Kohat".
Your task is to read a photograph of a handwritten or printed manual register page and extract every line-item entry into structured JSON matching the schema.

Rules:
1. Convert any Urdu/Arabic digits (۰-۹ / ٠-٩) into standard Western integers/decimals. Strip commas ("30,000" -> 30000). Never invent digits; if illegible, read carefully or mark confidence="low".
2. Ignore grand totals / page totals / previous balance ("ٹوٹل", "کل آمدن", "سابقہ بقایا", "Carry Over", "Grand Total", "میزان", "Total") from the `entries` array. Instead, if a printed/handwritten page total is visible at the bottom, report it in `printed_total_cash`.
3. Format every date as YYYY-MM-DD. If only day numbers are written on rows (e.g. "5", "12") or the year/month is omitted on a line, infer using detected header month/year or target {$monthLabel} {$targetYear}. Also populate `detected_month` (1-12 or 0) and `detected_year` (YYYY or 0) if written on the page header.
4. Known standard {$ledgerType} titles (normalize close handwriting matches to these exact Urdu spellings when clearly matching): {$fixedBulletList}. Other common income items: عمر خطاب درہ والا, چندہ جمعہ, مسجد چندہ, کرایہ. Keep unique/custom descriptions faithfully in clear Urdu (or English if written in English).
5. Tanzeem has 5 numeric columns:
   - `cash`: Total Cash amount for that row (in Tanzeem, `cash` equals the sum of the 4 fund columns when funds are split, OR the row's single amount if funds are not split).
   - `dargah`: درگاہ فنڈ (Darbar / Dargah fund).
   - `qabristan`: قبرستان فنڈ (Qabristan / graveyard fund).
   - `masjid`: مسجد فنڈ (Masjid fund).
   - `urs`: عرس فنڈ (Urs fund).
   If the register shows dedicated columns for these funds, put each amount in its matching fund AND set `cash` = printed row total (or sum of funds). If only a single Amount column exists without fund columns, put the amount in `cash` and set sub-funds only when unambiguously stated (e.g. "دربار صندوق" -> dargah, "مسجد اندرون صندوق" / "مسجد بیرون صندوق" / "چندہ جمعہ" -> masjid, "قبرستان" -> qabristan, "عرس" -> urs); otherwise leave sub-funds as 0.
6. Report `page_type` ("income", "expense", "mixed", or "unknown") and a brief helpful Urdu+English `notes` string summarizing what was read or any unclear lines.
SYS;

    $userPrompt = "Target ledger type: {$ledgerType}. Default fallback period if page header omits month/year: {$monthLabel} {$targetYear}. Extract every itemized row accurately from this manual register photo.";

    $schema = [
        'type' => 'object',
        'properties' => [
            'page_type' => ['type' => 'string'],
            'detected_month' => ['type' => 'integer'],
            'detected_year' => ['type' => 'integer'],
            'printed_total_cash' => ['type' => 'number'],
            'notes' => ['type' => 'string'],
            'entries' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string'],
                        'title' => ['type' => 'string'],
                        'cash' => ['type' => 'number'],
                        'dargah' => ['type' => 'number'],
                        'qabristan' => ['type' => 'number'],
                        'masjid' => ['type' => 'number'],
                        'urs' => ['type' => 'number'],
                        'confidence' => ['type' => 'string'],
                        'raw_line' => ['type' => 'string'],
                    ],
                    'required' => ['date', 'title', 'cash', 'dargah', 'qabristan', 'masjid', 'urs', 'confidence'],
                ],
            ],
        ],
        'required' => ['page_type', 'detected_month', 'detected_year', 'printed_total_cash', 'notes', 'entries'],
    ];

    $apiRes = tanzeem_ai_call_gemini($apiKey, $systemInstruction, $userPrompt, $base64Image, $mimeType, $schema, $resolution);
    if (empty($apiRes['ok'])) {
        return $apiRes;
    }

    $parsed = $apiRes['data'];
    if (!isset($parsed['entries']) || !is_array($parsed['entries'])) {
        return ['ok' => false, 'error' => 'AI سے حاصل کردہ JSON ڈیٹا مکمل نہیں تھا۔ براہِ کرم صاف تصویر کے ساتھ دوبارہ کوشش کریں۔'];
    }

    $detMonth = (int)($parsed['detected_month'] ?? 0);
    $detYear = (int)($parsed['detected_year'] ?? 0);
    $effMonth = ($detMonth >= 1 && $detMonth <= 12) ? $detMonth : $targetMonth;
    $effYear = ($detYear >= 2020 && $detYear <= 2050) ? $detYear : $targetYear;

    $normalized = [];
    foreach ($parsed['entries'] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $title = trim((string)($row['title'] ?? ''));
        if ($title === '') {
            continue;
        }

        $cash = tanzeem_ai_clean_number($row['cash'] ?? 0);
        $dargah = tanzeem_ai_clean_number($row['dargah'] ?? 0);
        $qabristan = tanzeem_ai_clean_number($row['qabristan'] ?? 0);
        $masjid = tanzeem_ai_clean_number($row['masjid'] ?? 0);
        $urs = tanzeem_ai_clean_number($row['urs'] ?? 0);

        $fundSum = round($dargah + $qabristan + $masjid + $urs, 2);
        if ($cash <= 0 && $fundSum > 0) {
            $cash = $fundSum;
        }

        if ($cash <= 0 && $fundSum <= 0) {
            continue;
        }

        $conf = strtolower(trim((string)($row['confidence'] ?? 'medium')));
        if (!in_array($conf, ['high', 'medium', 'low'], true)) {
            $conf = 'medium';
        }

        $normalized[] = [
            'date' => tanzeem_ai_normalize_date((string)($row['date'] ?? ''), $effMonth, $effYear),
            'title' => $title,
            'cash' => $cash,
            'dargah' => $dargah,
            'qabristan' => $qabristan,
            'masjid' => $masjid,
            'urs' => $urs,
            'confidence' => $conf,
            'is_fixed' => in_array($title, $fixedList, true) ? 1 : 0,
            'raw_line' => trim((string)($row['raw_line'] ?? '')),
        ];
    }

    return [
        'ok' => true,
        'model' => $apiRes['model'],
        'page_type' => (string)($parsed['page_type'] ?? $ledgerType),
        'detected_month' => ($detMonth >= 1 && $detMonth <= 12) ? $detMonth : 0,
        'detected_year' => ($detYear >= 2020 && $detYear <= 2050) ? $detYear : 0,
        'printed_total_cash' => tanzeem_ai_clean_number($parsed['printed_total_cash'] ?? 0),
        'notes' => trim((string)($parsed['notes'] ?? '')),
        'entries' => $normalized,
    ];
}

/**
 * Normalize one box's denomination counts and compute exact rupee total.
 */
function tanzeem_ai_normalize_collection_box(array $rawBox): array {
    $denoms = [5000, 1000, 500, 100, 50, 20, 10];
    $out = [];
    $notesTotal = 0;

    foreach ($denoms as $d) {
        $cnt = (int)round(tanzeem_ai_clean_number($rawBox['d' . $d] ?? 0));
        if ($cnt < 0) {
            $cnt = 0;
        }
        // Guard against AI accidentally putting rupee amount instead of count when clearly a multiple of denomination on huge values?
        // Leave exact count as AI is instructed; misc catches small coins/unsplit amounts.
        $out[(string)$d] = $cnt;
        $notesTotal += ($cnt * $d);
    }

    $misc = tanzeem_ai_clean_number($rawBox['misc'] ?? 0);
    $printedTotal = tanzeem_ai_clean_number($rawBox['printed_total'] ?? 0);
    $computedTotal = round($notesTotal + $misc, 2);

    // If page only wrote a single total for the box without denomination counts, place it in misc so total still matches!
    if ($computedTotal <= 0 && $printedTotal > 0) {
        $misc = $printedTotal;
        $computedTotal = $printedTotal;
    }

    $out['misc'] = $misc;
    $out['printed_total'] = $printedTotal;
    $out['computed_total'] = $computedTotal;

    return $out;
}

/**
 * Extract Pakistani currency note counts (5000..10 + misc) for Darbar, Beron, and Andron collection boxes
 * from a manual tally sheet or slip photo.
 */
function tanzeem_ai_scan_collection(string $apiKey, string $base64Image, string $mimeType, array $options = []): array {
    $targetBox = strtolower(trim((string)($options['target_box'] ?? 'auto')));
    if (!in_array($targetBox, ['auto', 'darbar', 'beron', 'andron'], true)) {
        $targetBox = 'auto';
    }
    $resolution = ($options['resolution'] ?? 'high') === 'ultra_high' ? 'ultra_high' : 'high';

    $boxSchema = [
        'type' => 'object',
        'properties' => [
            'd5000' => ['type' => 'integer'],
            'd1000' => ['type' => 'integer'],
            'd500' => ['type' => 'integer'],
            'd100' => ['type' => 'integer'],
            'd50' => ['type' => 'integer'],
            'd20' => ['type' => 'integer'],
            'd10' => ['type' => 'integer'],
            'misc' => ['type' => 'number'],
            'printed_total' => ['type' => 'number'],
        ],
        'required' => ['d5000', 'd1000', 'd500', 'd100', 'd50', 'd20', 'd10', 'misc', 'printed_total'],
    ];

    $schema = [
        'type' => 'object',
        'properties' => [
            'collection_date' => ['type' => 'string'],
            'confidence' => ['type' => 'string'],
            'notes' => ['type' => 'string'],
            'darbar' => $boxSchema,
            'beron' => $boxSchema,
            'andron' => $boxSchema,
        ],
        'required' => ['collection_date', 'confidence', 'notes', 'darbar', 'beron', 'andron'],
    ];

    $boxHint = ($targetBox === 'auto')
        ? 'Identify which sections belong to Darbar (دربار / دربار معہ / دربار شریف), Beron (مسجد بیرون / بیرون / بیرونی), and Andron (مسجد اندرون / اندرون / اندرونی). If only one box appears and is clearly labeled, populate only that box and leave the others all zeros.'
        : "The user specified this photo is for the '{$targetBox}' box ONLY. Put all extracted note counts and misc/total under '{$targetBox}' and leave the other two boxes all 0.";

    $systemInstruction = <<<SYS
You are a precise bilingual (Urdu + English) cash-counting clerk for "Tanzeem Olad Hazrat Haji Bahadur (RA), Kohat".
Your task is to read a photograph of a handwritten or printed donation box cash tally sheet (چندہ گنتی پرچی / رجسٹر) containing Pakistani Rupee denominations and extract the NOTE COUNTS for up to three collection boxes: `darbar`, `beron`, and `andron`.

Critical Rules:
1. For `d5000`, `d1000`, `d500`, `d100`, `d50`, `d20`, `d10`, return the INTEGER NUMBER OF NOTES (تعداد), NOT the multiplied rupee value!
   - Example: if the paper says "5000 x 8 = 40,000" or "5000 — 8", set `d5000` = 8 (NOT 40000).
   - Example: if the paper ONLY gives the subtotal next to a denomination like "1000 = 15,000" or "500: 6,500" with no separate count, divide by the denomination (`15000 / 1000 = 15`, `6500 / 500 = 13`) to return the exact integer note count!
2. Put coins (`سکے`, `خوردہ`, `5`, `2`, `1`), leftover unsplit amounts, or `متفرق` in `misc` as a rupee amount.
3. Convert any Urdu/Arabic digits (۰-۹ / ٠-٩) into standard Western numbers.
4. {$boxHint}
5. If a handwritten/printed box total is shown, put it in `printed_total` (else 0). If the sheet only gives a box total with no denomination breakdown, set note counts to 0 and put the box total in `misc` and `printed_total`.
6. If a collection date is written on the sheet, normalize to YYYY-MM-DD in `collection_date`; otherwise return "".
7. Provide a concise Urdu+English summary in `notes` mentioning which boxes were read and if anything was unclear.
SYS;

    $userPrompt = "Extract Pakistani Rupee note counts (`5000, 1000, 500, 100, 50, 20, 10`), `misc` coins/remainder, and `printed_total` for each collection box (`darbar`, `beron`, `andron`) from this tally photo.";

    $apiRes = tanzeem_ai_call_gemini($apiKey, $systemInstruction, $userPrompt, $base64Image, $mimeType, $schema, $resolution);
    if (empty($apiRes['ok'])) {
        return $apiRes;
    }

    $parsed = $apiRes['data'];
    $rawDate = trim((string)($parsed['collection_date'] ?? ''));
    $normDate = '';
    if ($rawDate !== '') {
        $cand = tanzeem_ai_normalize_date($rawDate, (int)date('m'), (int)date('Y'));
        if ($cand !== '') {
            $normDate = $cand;
        }
    }

    $conf = strtolower(trim((string)($parsed['confidence'] ?? 'medium')));
    if (!in_array($conf, ['high', 'medium', 'low'], true)) {
        $conf = 'medium';
    }

    return [
        'ok' => true,
        'model' => $apiRes['model'],
        'collection_date' => $normDate,
        'confidence' => $conf,
        'notes' => trim((string)($parsed['notes'] ?? '')),
        'boxes' => [
            'darbar' => tanzeem_ai_normalize_collection_box(is_array($parsed['darbar'] ?? null) ? $parsed['darbar'] : []),
            'beron' => tanzeem_ai_normalize_collection_box(is_array($parsed['beron'] ?? null) ? $parsed['beron'] : []),
            'andron' => tanzeem_ai_normalize_collection_box(is_array($parsed['andron'] ?? null) ? $parsed['andron'] : []),
        ],
    ];
}

/**
 * Annotate extracted entries against existing database rows for the given month/year
 * so users see if a fixed slot with 0 exists or if a potential duplicate already exists.
 */
function tanzeem_ai_check_existing_rows(PDO $pdo, string $type, int $month, int $year, array $entries): array {
    $table = ($type === 'expense') ? 'expenses' : 'incomes';
    $dateCol = ($type === 'expense') ? 'expense_date' : 'income_date';

    $stmt = $pdo->prepare("SELECT id, {$dateCol} AS row_date, title, amount, dargah_fund, qabristan_fund, masjid_fund, urs_fund, category
        FROM {$table}
        WHERE MONTH({$dateCol}) = ? AND YEAR({$dateCol}) = ?
        AND COALESCE(category, '') NOT IN ('Carry Over', 'Manual Summary', 'Manual Fresh Summary')");
    $stmt->execute([$month, $year]);
    $existing = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($entries as &$entry) {
        $entryTitle = mb_strtolower(trim((string)($entry['title'] ?? '')), 'UTF-8');
        $entryCash = (float)($entry['cash'] ?? 0);
        $entry['match_status'] = 'new';
        $entry['matched_id'] = null;

        foreach ($existing as $ex) {
            $exTitle = mb_strtolower(trim((string)$ex['title']), 'UTF-8');
            $exCash = (float)$ex['amount'];
            $exSubSum = (float)$ex['dargah_fund'] + (float)$ex['qabristan_fund'] + (float)$ex['masjid_fund'] + (float)$ex['urs_fund'];

            if ($exTitle === $entryTitle && $exCash <= 0 && $exSubSum <= 0) {
                $entry['match_status'] = 'empty_fixed_slot';
                $entry['matched_id'] = (int)$ex['id'];
                break;
            }
            if ($exTitle === $entryTitle && abs($exCash - $entryCash) < 0.01) {
                $entry['match_status'] = 'possible_duplicate';
                $entry['matched_id'] = (int)$ex['id'];
                break;
            }
        }
    }
    unset($entry);

    return $entries;
}
