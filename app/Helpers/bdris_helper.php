<?php

/**
 * helpers/bdris_helper.php
 */

/**
 * Convert number to Bengali words (handles up to 9999)
 */
if (!function_exists('numberToWordsBn')) {
    function numberToWordsBn($number): string
    {
        $words = [
            0 => 'শূন্য',
            1 => 'এক',
            2 => 'দুই',
            3 => 'তিন',
            4 => 'চার',
            5 => 'পাঁচ',
            6 => 'ছয়',
            7 => 'সাত',
            8 => 'আট',
            9 => 'নয়',
            10 => 'দশ',
            11 => 'এগারো',
            12 => 'বারো',
            13 => 'তেরো',
            14 => 'চৌদ্দ',
            15 => 'পনেরো',
            16 => 'ষোল',
            17 => 'সতেরো',
            18 => 'আঠারো',
            19 => 'উনিশ',
            20 => 'বিশ',
            21 => 'একুশ',
            22 => 'বাইশ',
            23 => 'তেইশ',
            24 => 'চব্বিশ',
            25 => 'পঁচিশ',
            26 => 'ছাব্বিশ',
            27 => 'সাতাশ',
            28 => 'আটাশ',
            29 => 'ঊনত্রিশ',
            30 => 'ত্রিশ',
            31 => 'একত্রিশ',
            32 => 'বত্রিশ',
            33 => 'তেত্রিশ',
            34 => 'চৌত্রিশ',
            35 => 'পঁয়ত্রিশ',
            36 => 'ছত্রিশ',
            37 => 'সাঁইত্রিশ',
            38 => 'আটত্রিশ',
            39 => 'ঊনচল্লিশ',
            40 => 'চল্লিশ',
            50 => 'পঞ্চাশ',
            60 => 'ষাট',
            70 => 'সত্তর',
            80 => 'আশি',
            90 => 'নব্বই'
        ];

        $n = (int)$number;
        if ($n < 40 && isset($words[$n])) return $words[$n];
        if ($n < 100) {
            $tens = floor($n / 10) * 10;
            $ones = $n % 10;
            return trim($words[$tens] . ($ones ? ' ' . $words[$ones] : ''));
        }
        if ($n < 1000) {
            $hundreds = floor($n / 100);
            $remainder = $n % 100;
            $text = trim($words[$hundreds] . 'শ' . ($remainder ? ' ' . numberToWordsBn($remainder) : ''));
            return $text;
        }
        if ($n < 10000) {
            $thousands = floor($n / 1000);
            $remainder = $n % 1000;
            $text = trim($words[$thousands] . ' হাজার' . ($remainder ? ' ' . numberToWordsBn($remainder) : ''));
            return $text;
        }
        return (string)$number;
    }
}

/**
 * Convert English year to words (BD Birth Certificate style)
 */
if (!function_exists('yearToWordsEn')) {
    function yearToWordsEn($year): string
    {
        $y = (int)$year;
        $f = new \NumberFormatter("en", \NumberFormatter::SPELLOUT);

        // 1900–1999 → Nineteen Hundred Ninety Nine
        if ($y >= 1900 && $y <= 1999) {
            $lastTwo = $y % 100;
            $yearWord = 'Nineteen Hundred';
            if ($lastTwo > 0) {
                $yearWord .= ' ' . ucwords(str_replace(['-', ' and '], ' ', $f->format($lastTwo)));
            }
            return $yearWord;
        }

        // 2000 → Two Thousand
        if ($y === 2000) {
            return 'Two Thousand';
        }

        // 2001+ → Two Thousand One, Two Thousand Twenty Three
        if ($y > 2000) {
            return ucwords(str_replace(['-', ' and '], ' ', $f->format($y)));
        }

        // fallback for <1900
        return ucwords(str_replace(['-', ' and '], ' ', $f->format($y)));
    }
}

/**
 * Convert date to words (BN + EN) - English formatted for birth certificate
 */
if (!function_exists('dateToWords')) {
    function dateToWords(string $date): array
    {
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d) throw new Exception("Invalid date format for dateToWords, expected yyyy-mm-dd.");

        $day   = (int)$d->format('d');
        $month = (int)$d->format('m');
        $year  = (int)$d->format('Y');

        $bnMonths = [1 => 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'অগাস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

        $enDayWords = [
            1 => 'First',
            2 => 'Second',
            3 => 'Third',
            4 => 'Fourth',
            5 => 'Fifth',
            6 => 'Sixth',
            7 => 'Seventh',
            8 => 'Eighth',
            9 => 'Ninth',
            10 => 'Tenth',
            11 => 'Eleventh',
            12 => 'Twelfth',
            13 => 'Thirteenth',
            14 => 'Fourteenth',
            15 => 'Fifteenth',
            16 => 'Sixteenth',
            17 => 'Seventeenth',
            18 => 'Eighteenth',
            19 => 'Nineteenth',
            20 => 'Twentieth',
            21 => 'Twenty First',
            22 => 'Twenty Second',
            23 => 'Twenty Third',
            24 => 'Twenty Fourth',
            25 => 'Twenty Fifth',
            26 => 'Twenty Sixth',
            27 => 'Twenty Seventh',
            28 => 'Twenty Eighth',
            29 => 'Twenty Ninth',
            30 => 'Thirtieth',
            31 => 'Thirty First'
        ];

        $birth_date_words_en = "{$enDayWords[$day]} of {$d->format('F')} " . yearToWordsEn($year);

        if ($year < 2000) {
            $bnYearWords = 'উনিশ শত ' . numberToWordsBn($year % 100);
        } elseif ($year < 2100) {
            $bnYearWords = 'দুই হাজার ' . numberToWordsBn($year % 100);
        } else {
            $bnYearWords = numberToWordsBn($year);
        }

        $birth_date_words_bn = numberToWordsBn($day) . ' ' . $bnMonths[$month] . ' ' . $bnYearWords;

        return [
            'bn' => $birth_date_words_bn,
            'en' => $birth_date_words_en
        ];
    }
}

if (!function_exists('bdris_log')) {
    function bdris_log($msg)
    {
        $logFile = BASE_PATH . '/storage/logs/bdris_log.txt';
        if (!file_exists(dirname($logFile))) {
            mkdir(dirname($logFile), 0777, true);
        }
        $t = date('Y-m-d H:i:s');
        @file_put_contents($logFile, "[$t] $msg\n", FILE_APPEND);
    }
}

if (!function_exists('bdris_cookie_file')) {
    function bdris_cookie_file()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return TEMP_DIR . '/cookies_' . session_id() . '.txt';
    }
}

if (!function_exists('bdris_captcha_file')) {
    function bdris_captcha_file()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return TEMP_DIR . '/captcha_' . session_id() . '.png';
    }
}

/* ---------------- BDRIS API CONFIG (new everify.bdris.gov.bd contract) ---------------- */
/*
 * The BDRIS e-Verification portal moved from server-rendered HTML forms
 * (/UBRNVerification/Search returning <table>) to a React SPA backed by
 * /birth-death-verification-service/api/verification which returns a PDF.
 * Birth/death lookup now requires:
 *   1. an ALTCHA challenge (/altcha/v1/challenge) solved manually by the user,
 *   2. a POST to /verification with {recordType, accountNo, date, nameEn,
 *      mobileNo, email, accountType, altcha},
 *   3. optional OAuth bearer token when BDRIS_CLIENT_ID/SECRET are configured.
 *
 * The old table-based HTML parser (bdris_parse_birth_html / bdris_parse_death_html)
 * is left in place as legacy/dead code but is no longer called by the new flow.
 */
if (!function_exists('bdris_api_base')) {
    function bdris_api_base()
    {
        return rtrim($_ENV['BDRIS_BASE_URL'] ?? ($_SERVER['BDRIS_BASE_URL'] ?? getenv('BDRIS_BASE_URL')) ?: 'https://everify.bdris.gov.bd', '/');
    }
}

if (!function_exists('bdris_oauth_configured')) {
    function bdris_oauth_configured()
    {
        $clientId = $_ENV['BDRIS_CLIENT_ID'] ?? $_SERVER['BDRIS_CLIENT_ID'] ?? getenv('BDRIS_CLIENT_ID');
        $clientSecret = $_ENV['BDRIS_CLIENT_SECRET'] ?? $_SERVER['BDRIS_CLIENT_SECRET'] ?? getenv('BDRIS_CLIENT_SECRET');
        return !empty($clientId) && !empty($clientSecret);
    }
}

/**
 * Obtain an OAuth bearer token (client_credentials) when credentials are configured.
 * Returns null when not configured or on failure (caller proceeds without bearer).
 */
if (!function_exists('bdris_obtain_oauth_token')) {
    function bdris_obtain_oauth_token()
    {
        $clientId = $_ENV['BDRIS_CLIENT_ID'] ?? $_SERVER['BDRIS_CLIENT_ID'] ?? getenv('BDRIS_CLIENT_ID') ?: '';
        $clientSecret = $_ENV['BDRIS_CLIENT_SECRET'] ?? $_SERVER['BDRIS_CLIENT_SECRET'] ?? getenv('BDRIS_CLIENT_SECRET') ?: '';
        $tokenUrl = $_ENV['BDRIS_TOKEN_URL'] ?? $_SERVER['BDRIS_TOKEN_URL'] ?? getenv('BDRIS_TOKEN_URL') ?: bdris_api_base() . '/auth/connect/token';
        if (!$clientId || !$clientSecret) {
            bdris_log('BDRIS OAuth not configured; proceeding without bearer token');
            return null;
        }
        $body = http_build_query([
            'grant_type'    => 'client_credentials',
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'scope'         => $_ENV['BDRIS_SCOPE'] ?? $_SERVER['BDRIS_SCOPE'] ?? getenv('BDRIS_SCOPE') ?: 'openid profile',
        ]);
        $res = bdris_curl($tokenUrl, 'POST', $body, null, null, 'application/json', [
            'Content-Type: application/x-www-form-urlencoded',
        ]);
        if (!$res['ok']) {
            bdris_log('BDRIS OAuth token failed http=' . ($res['http'] ?? '?') . ' err=' . ($res['err'] ?? 'unknown'));
            return null;
        }
        $data = json_decode($res['body'], true);
        return $data['access_token'] ?? null;
    }
}

/**
 * Generic BDRIS API curl wrapper.
 * Returns ['ok'=>bool, 'body'=>string|null, 'http'=>int, 'err'=>string|null].
 */
if (!function_exists('bdris_curl')) {
    function bdris_curl($url, $method = 'GET', $body = null, $token = null, $cookieFile = null, $accept = 'application/json', array $extraHeaders = [])
    {
        $ch = curl_init($url);
        $headers = [
            'Origin: https://everify.bdris.gov.bd',
            'Referer: https://everify.bdris.gov.bd/',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36',
            'Accept: ' . $accept,
        ];
        if ($token) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        if ($method === 'POST' && $body !== null) {
            if (is_string($body)) {
                $headers[] = 'Content-Type: application/x-www-form-urlencoded';
                $headers[] = 'Content-Length: ' . strlen($body);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            } else {
                $json = json_encode($body);
                if ($json === false) {
                    bdris_log('bdris_curl json_encode failed: ' . json_last_error_msg());
                    return ['ok' => false, 'body' => null, 'http' => 0, 'err' => 'json_encode_failed'];
                }
                $headers[] = 'Content-Type: application/json';
                $headers[] = 'Content-Length: ' . strlen($json);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
            }
            curl_setopt($ch, CURLOPT_POST, true);
        }
        if (!empty($extraHeaders)) {
            $headers = array_merge($headers, $extraHeaders);
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEJAR => $cookieFile,
            CURLOPT_COOKIEFILE => $cookieFile,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 30,
        ]);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res === false) {
            bdris_log("bdris_curl failed $url http=$http err=$err");
            return ['ok' => false, 'body' => null, 'http' => $http, 'err' => $err];
        }
        return ['ok' => $http < 400, 'body' => $res, 'http' => $http, 'err' => null];
    }
}

/**
 * Save verification PDF to storage/tmp and return its path (or null on failure).
 */
if (!function_exists('bdris_save_pdf')) {
    function bdris_save_pdf($pdf)
    {
        if (!is_dir(TEMP_DIR)) {
            @mkdir(TEMP_DIR, 0777, true);
        }
        $path = TEMP_DIR . '/bdris_verify_' . bin2hex(random_bytes(6)) . '.pdf';
        if (@file_put_contents($path, $pdf) === false) {
            bdris_log("bdris_save_pdf failed to write $path");
            return null;
        }
        return $path;
    }
}

/**
 * Best-effort PDF text extraction (pure PHP, no external lib).
 * Handles uncompressed and FlateDecode streams. Results are unreliable;
 * treat as best-effort only. The authoritative output is the PDF itself.
 */
if (!function_exists('bdris_extract_pdf_text')) {
    function bdris_extract_pdf_text($pdf)
    {
        $text = '';
        if (preg_match_all('/stream\r?\n(.*?)endstream/is', $pdf, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $raw = $m[1];
                $decoded = $raw;
                if (strpos($pdf, '/FlateDecode') !== false) {
                    $d = @gzinflate($raw);
                    if ($d === false) {
                        $d = @gzuncompress($raw);
                    }
                    if ($d !== false) {
                        $decoded = $d;
                    }
                }
                if (preg_match_all('/\((?:[^()\\\\]|\\\\.)*\)\s*(?:Tj|TJ)\s*/', $decoded, $t, PREG_SET_ORDER)) {
                    foreach ($t as $tt) {
                        $piece = trim($tt[0], "() \t\r\n\0\x0B");
                        $piece = str_replace('\(', '(', str_replace('\)', ')', str_replace('\\\\', '\\', $piece)));
                        $text .= ' ' . $piece;
                    }
                }
            }
        }
        return ['text' => trim(preg_replace('/\s+/', ' ', $text))];
    }
}

/**
 * Best-effort structured field extraction from verification PDF text.
 * Marked best-effort: real PDF layout/encoding may differ; caller should not
 * depend on these fields being present.
 */
if (!function_exists('bdris_parse_pdf_fields')) {
    function bdris_parse_pdf_fields($text)
    {
        $fields = [];
        if (empty($text)) {
            return $fields;
        }
        $patterns = [
            'birth_registration_number_en' => ['/birth\s*(?:registration\s*)?number[:\s]*([A-Za-z0-9]+)/i', '/(?:BRN|UBRN)[:\s]*([A-Za-z0-9]{10,})/i'],
            'date_of_birth_en'             => ['/date\s*of\s*birth[:\s]*([0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4})/i', '/dob[:\s]*([0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4})/i'],
            'registration_date_en'         => ['/registration\s*date[:\s]*([0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4})/i'],
            'issuance_date_en'             => ['/issuance\s*date[:\s]*([0-9]{1,2}[\/\-][0-9]{1,2}[\/\-][0-9]{4})/i'],
            'name_en'                      => ['/name[:\s]*([A-Z][A-Z .]{2,})/i'],
            'father_name_en'               => ['/father[:\s]*([A-Z][A-Z .]{2,})/i'],
            'mother_name_en'               => ['/mother[:\s]*([A-Z][A-Z .]{2,})/i'],
            'sex_en'                       => ['/sex[:\s]*(male|female|other)/i'],
        ];
        foreach ($patterns as $field => $regexes) {
            foreach ($regexes as $re) {
                if (preg_match($re, $text, $m)) {
                    $fields[$field] = trim($m[1]);
                    break;
                }
            }
        }
        return $fields;
    }
}

/* ---------------- HTML PARSER ---------------- */
if (!function_exists('bdris_parse_html')) {
    function bdris_parse_html(string $html): array
    {
        if (stripos($html, 'Death registration number') !== false) {
            return bdris_parse_death_html($html);
        }
        return bdris_parse_birth_html($html);
    }
}

if (!function_exists('bdris_parse_birth_html')) {
    function bdris_parse_birth_html(string $html): array
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        @$doc->loadHTML($html);
        libxml_clear_errors();
        $xp = new DOMXPath($doc);

        $fields = [];

        /* =======================
           COMMON TABLE PARSING
        ======================= */
        $tables = $xp->query('//table[contains(@class,"table")]');

        // --- Main birth table ---
        if ($tables->length >= 1) {
            $trs = $tables->item(0)->getElementsByTagName('tr');
            $rows = [];

            foreach ($trs as $tr) {
                $tds = $tr->getElementsByTagName('td');
                $r = [];
                foreach ($tds as $td) {
                    $r[] = trim(preg_replace('/\s+/', ' ', $td->textContent));
                }
                $rows[] = $r;
            }

            if (isset($rows[2])) {
                $fields['registration_date_en']   = $rows[2][0] ?? null;
                $fields['registration_office_en'] = $rows[2][1] ?? null;
                $fields['issuance_date_en']       = $rows[2][2] ?? null;
            }

            if (isset($rows[4])) {
                $fields['date_of_birth_en']             = $rows[4][0] ?? null;
                $fields['birth_registration_number_en'] = trim($rows[4][1] ?? '');
                $fields['sex_en']                        = $rows[4][2] ?? null;
            }
        }

        /* =======================
           PERSON DETAILS
        ======================= */
        if ($tables->length >= 2) {
            foreach ($tables->item(1)->getElementsByTagName('tr') as $tr) {
                $tds = $tr->getElementsByTagName('td');
                if ($tds->length < 4) continue;

                $label_en = strtolower(trim($tds->item(2)->textContent));
                $value_en = trim($tds->item(3)->textContent);
                $value_bn = trim($tds->item(1)->textContent);

                $label_en = str_replace(["'", "'"], '', $label_en);

                switch ($label_en) {
                    case 'registered person name':
                        $fields['name_en'] = $value_en;
                        $fields['name_bn'] = $value_bn;
                        break;

                    case 'place of birth':
                        $fields['place_of_birth_en'] = $value_en;
                        $fields['place_of_birth_bn'] = $value_bn;
                        break;

                    case 'father name':
                    case 'fathers name':
                        $fields['father_name_en'] = $value_en;
                        $fields['father_name_bn'] = $value_bn;
                        break;

                    case 'mother name':
                    case 'mothers name':
                        $fields['mother_name_en'] = $value_en;
                        $fields['mother_name_bn'] = $value_bn;
                        break;
                }
            }
        }

        /* =======================
           LOCATION PARSE
        ======================= */
        $pnode = $xp->query('//p[contains(.,"Location of the Register office")]');
        if ($pnode->length) {
            if (preg_match('/:\s*(.+?)\./', $pnode->item(0)->textContent, $m)) {
                $loc = trim($m[1]);

                $fields['office_location_en'] = $loc . '.';

                $parts = array_map('trim', explode(',', $loc));
                if (count($parts) >= 3) {
                    $fields['district_en'] = array_pop($parts);
                    $fields['upazila_en']  = array_pop($parts);
                    $fields['union_en']    = implode(', ', $parts);
                }
            }
        }

        return $fields;
    }
}

if (!function_exists('bdris_parse_death_html')) {
    function bdris_parse_death_html(string $html): array
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        @$doc->loadHTML($html);
        libxml_clear_errors();
        $xp = new DOMXPath($doc);

        $fields = [];

        /* =======================
           HEADER INFO
        ======================= */
        $infoNode = $xp->query(
            '//table[contains(@class,"boxshadow")]//span[contains(text(),"Death registration number")]'
        );

        if (!$infoNode->length) {
            return [];
        }

        $htmlSpan = $doc->saveHTML($infoNode->item(0));

        if (preg_match('/<b>(\d+)<\/b>/', $htmlSpan, $m)) {
            $fields['death_registration_number_en'] = $m[1];
        }

        if (preg_match('/Date of Death is\s*<b>([^<]+)<\/b>/i', $htmlSpan, $m)) {
            $fields['death_date_en'] = trim($m[1]);
        }

        /* =======================
           DETAILS TABLE
        ======================= */
        $rows = $xp->query(
            '//table[contains(@class,"boxshadow")]//table[contains(@class,"table")]//tr'
        );

        foreach ($rows as $tr) {
            $tds = $tr->getElementsByTagName('td');
            if ($tds->length !== 4) continue;

            // skip info/footer rows
            if ($tds->item(0)->getAttribute('colspan')) continue;

            $label_en = strtolower(trim($tds->item(2)->textContent));
            $label_en = str_replace(["'", "'"], '', $label_en);

            $value_bn = trim($tds->item(1)->textContent);
            $value_en = trim($tds->item(3)->textContent);

            // fallback: english empty → use bangla
            if ($value_en === '') {
                $value_en = $value_bn;
            }

            switch ($label_en) {
                case 'name of dead person':
                    $fields['name_en'] = $value_en;
                    $fields['name_bn'] = $value_bn;
                    break;

                case 'place of death':
                    $fields['place_of_death_en'] = $value_en;
                    $fields['place_of_death_bn'] = $value_bn;
                    break;

                case 'father name':
                    $fields['father_name_en'] = $value_en;
                    $fields['father_name_bn'] = $value_bn;
                    break;

                case 'mother name':
                    $fields['mother_name_en'] = $value_en;
                    $fields['mother_name_bn'] = $value_bn;
                    break;
            }
        }

        return $fields;
    }
}

/* ---------------- Utility ---------------- */
if (!function_exists('bdris_convert_date')) {
    function bdris_convert_date($dateString, $format = 'Y-m-d')
    {
        if (empty($dateString)) return null;
        $timestamp = strtotime($dateString);
        return $timestamp ? date($format, $timestamp) : null;
    }
}

/* ================================================================
   ==========  BDRIS Integration Functions for Router  ============
================================================================ */

/**
 * Fetch ALTCHA challenge from BDRIS verification portal.
 * The challenge is solved manually by the user (or by an ALTCHA widget on the
 * frontend); PHP does NOT perform the proof-of-work.
 *
 * Returns ['status'=>'ok', 'challenge'=>[algorithm, challenge, salt, signature, maxnumber]]
 * or ['status'=>'error', 'message'=>...].
 */
if (!function_exists('bdris_get_altcha_challenge')) {
    function bdris_get_altcha_challenge()
    {
        try {
            $cookie = bdris_cookie_file();
            $res = bdris_curl(bdris_api_base() . '/altcha/v1/challenge', 'GET', null, null, $cookie, 'application/json');
            if (!$res['ok']) {
                return ['status' => 'error', 'message' => 'ALTCHA challenge fetch failed http=' . ($res['http'] ?? '?') . ' err=' . ($res['err'] ?? 'unknown')];
            }
            $data = json_decode($res['body'], true);
            if (!is_array($data) || !isset($data['challenge'], $data['salt'], $data['signature'])) {
                return ['status' => 'error', 'message' => 'Invalid ALTCHA challenge response'];
            }
            return [
                'status'  => 'ok',
                'challenge' => [
                    'algorithm'  => $data['algorithm'] ?? 'SHA-256',
                    'challenge'  => $data['challenge'],
                    'salt'       => $data['salt'],
                    'signature'  => $data['signature'],
                    'maxnumber'  => $data['maxnumber'] ?? 1000000,
                ],
            ];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}

/**
 * Submit UBRN data and fetch parsed birth info
 */
if (!function_exists('bdris_fetch_birth_data')) {
    function bdris_fetch_birth_data($ubrn, $dob, $altcha, $nameEn = '', $mobileNo = '', $email = '', $accountType = 'BANGLADESH', $token = null)
    {
        if (!$ubrn || !$dob || !$altcha) {
            return ['status' => 'error', 'message' => 'Missing required fields: ubrn, dob, altcha'];
        }
        // Accept DD-MM-YYYY or YYYY-MM-DD; BDRIS API wants YYYY-MM-DD
        $dobIso = bdris_convert_date($dob, 'Y-m-d');
        if (!$dobIso) {
            return ['status' => 'error', 'message' => 'Invalid date format; use DD-MM-YYYY or YYYY-MM-DD'];
        }
        $payload = [
            'recordType'  => 'BIRTH',
            'accountNo'   => $ubrn,
            'date'        => $dobIso,
            'nameEn'      => $nameEn,
            'mobileNo'    => $mobileNo,
            'email'       => $email,
            'accountType' => $accountType,
        ];
        return bdris_verify_record($payload, $altcha, $token);
    }
}

/**
 * Fetch ALTCHA challenge for Death (UDRN) verification.
 * Shares the same /altcha/v1/challenge endpoint as birth verification.
 */
if (!function_exists('bdris_generate_death_captcha')) {
    function bdris_generate_death_captcha()
    {
        return bdris_get_altcha_challenge();
    }
}

/**
 * Submit UDRN and fetch parsed death registration info (new PDF-based flow).
 */
if (!function_exists('bdris_fetch_death_data')) {
    function bdris_fetch_death_data($udrn, $deathDate, $altcha, $nameEn = '', $mobileNo = '', $email = '', $accountType = 'BANGLADESH', $token = null)
    {
        if (!$udrn || !$deathDate || !$altcha) {
            return ['status' => 'error', 'message' => 'Missing required fields: udrn, deathDate, altcha'];
        }
        $deathDateIso = bdris_convert_date($deathDate, 'Y-m-d');
        if (!$deathDateIso) {
            return ['status' => 'error', 'message' => 'Invalid date format; use DD-MM-YYYY or YYYY-MM-DD'];
        }
        $payload = [
            'recordType'  => 'DEATH',
            'accountNo'   => $udrn,
            'date'        => $deathDateIso,
            'nameEn'      => $nameEn,
            'mobileNo'    => $mobileNo,
            'email'       => $email,
            'accountType' => $accountType,
        ];
        return bdris_verify_record($payload, $altcha, $token);
    }
}

/**
 * Core verification: POST to /birth-death-verification-service/api/verification.
 * Returns the PDF (data URI + temp path) plus best-effort extracted text/fields.
 */
if (!function_exists('bdris_verify_record')) {
    function bdris_verify_record(array $payload, $altcha, $token = null)
    {
        if (!$altcha) {
            return ['status' => 'error', 'message' => 'ALTCHA token is required'];
        }
        $cookie = bdris_cookie_file();
        $body = array_merge($payload, ['altcha' => $altcha]);
        $res = bdris_curl(bdris_api_base() . '/birth-death-verification-service/api/verification', 'POST', $body, $token, $cookie, 'application/pdf');
        if (!$res['ok']) {
            return [
                'status' => 'error',
                'message' => 'Verification request failed http=' . ($res['http'] ?? '?') . ' err=' . ($res['err'] ?? 'unknown'),
            ];
        }
        $pdf = $res['body'];
        if ($pdf === false || $pdf === '') {
            return ['status' => 'error', 'message' => 'No verification PDF returned from BDRIS'];
        }
        $pdfPath = bdris_save_pdf($pdf);
        $dataUri = 'data:application/pdf;base64,' . base64_encode($pdf);
        $extracted = bdris_extract_pdf_text($pdf);
        $fields = bdris_parse_pdf_fields($extracted['text'] ?? '');
        return [
            'status'      => 'ok',
            'pdf_data_uri'=> $dataUri,
            'pdf_path'    => $pdfPath,
            'pdf_bytes'   => strlen($pdf),
            'extracted_text' => $extracted['text'] ?? '',
            'fields'      => $fields,
            'message'     => 'Verification PDF received from BDRIS',
        ];
    }
}
