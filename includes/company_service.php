<?php
// ============================================================
//  Company Management, Validation, Duplicate Detection & Safe Merge Service
// ============================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/audit.php';

/**
 * Validates Indian 15-character GSTIN format & official mod-36 check digit.
 */
function isValidIndianGstin(string $gstin): bool {
    $gstin = strtoupper(trim($gstin));
    if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
        return false;
    }

    $stateCode = (int) substr($gstin, 0, 2);
    if ($stateCode < 1 || ($stateCode > 38 && $stateCode !== 97 && $stateCode !== 99)) {
        return false;
    }

    $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $sum = 0;
    for ($i = 0; $i < 14; $i++) {
        $codePoint = strpos($chars, $gstin[$i]);
        if ($codePoint === false) {
            return false;
        }
        $factor = ($i % 2 === 0) ? 1 : 2;
        $product = $codePoint * $factor;
        $sum += intdiv($product, 36) + ($product % 36);
    }
    $checkCodePoint = (36 - ($sum % 36)) % 36;
    return $gstin[14] === $chars[$checkCodePoint];
}

/**
 * Normalizes and validates company metadata without mutating case of valid names.
 *
 * @return array{valid:bool, errors:array<string,string>, data:array<string,mixed>}
 */
function validateCompanyPayload(array $input): array {
    $errors = [];

    $rawName = (string)($input['name'] ?? '');
    $name = trim(strip_tags(html_entity_decode($rawName, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if ($name === '') {
        $errors['name'] = 'Company Name is required.';
    } elseif (mb_strlen($name, 'UTF-8') > 200) {
        $errors['name'] = 'Company Name must not exceed 200 characters.';
    }

    $rawEmail = trim((string)($input['email'] ?? ''));
    $email = null;
    if ($rawEmail !== '') {
        $email = strtolower($rawEmail);
        if (mb_strlen($email, 'UTF-8') > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
    }

    $rawContact = trim((string)($input['contact_no'] ?? ($input['phone'] ?? '')));
    $contact = null;
    if ($rawContact !== '') {
        $contact = preg_replace('/\s+/', ' ', $rawContact);
        $digitsOnly = preg_replace('/\D+/', '', $contact);
        if (
            strlen($contact) > 30 ||
            !preg_match('/^[+]?[0-9][0-9\s\-().]{4,29}$/', $contact) ||
            strlen($digitsOnly) < 7 ||
            strlen($digitsOnly) > 15
        ) {
            $errors['contact_no'] = 'Contact number may contain digits, spaces, hyphens, parentheses, optional leading +, and 7–15 digits.';
        }
    }

    $rawGst = strtoupper(preg_replace('/\s+/', '', (string)($input['gst_no'] ?? '')));
    $gst = null;
    if ($rawGst !== '') {
        if (!isValidIndianGstin($rawGst)) {
            $errors['gst_no'] = 'Please enter a valid 15-character Indian GSTIN (e.g., 24AABCU9603R1ZM).';
        } else {
            $gst = $rawGst;
        }
    }

    $rawAddress = trim(strip_tags((string)($input['address'] ?? '')));
    $address = $rawAddress !== '' ? mb_substr($rawAddress, 0, 1000, 'UTF-8') : null;

    return [
        'valid'  => empty($errors),
        'errors' => $errors,
        'data'   => [
            'name'       => $name,
            'email'      => $email,
            'phone'      => $contact,
            'contact_no' => $contact,
            'gst_no'     => $gst,
            'address'    => $address,
        ],
    ];
}

/**
 * Produces normalized comparison representations without altering stored names.
 */
function buildCompanyNameProfile(string $rawName): array {
    $decoded = html_entity_decode($rawName, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $trimmed = trim(preg_replace('/\s+/', ' ', $decoded));
    $lower = mb_strtolower($trimmed, 'UTF-8');

    $canon = str_replace(['&', '+'], ' and ', $lower);
    $canon = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $canon);
    $canon = trim(preg_replace('/\s+/', ' ', $canon));

    // Standardize common abbreviations & minor spelling variants strictly for comparison
    $tokenMap = [
        'private'         => 'pvt',
        'ltd'             => 'ltd',
        'limited'         => 'ltd',
        'pvtltd'          => 'pvt ltd',
        'infrastructures' => 'infra',
        'infrastructure'  => 'infra',
        'infratructures'  => 'infra',
        'infratech'       => 'infratech',
        'constructions'   => 'construction',
        'devlopers'       => 'devlopers',
        'developers'      => 'devlopers',
        'developer'       => 'devlopers',
        'enterprises'     => 'enterprise',
        'industries'      => 'industry',
        'instruments'     => 'instrument',
        'services'        => 'service',
        'solutions'       => 'solution',
        'projects'        => 'project',
        'builders'        => 'builder',
        'engineers'       => 'engineer',
        'engineering'     => 'engineer',
        'company'         => 'co',
        'corp'            => 'corporation',
        'ms'              => '',
    ];

    $rawTokens = $canon !== '' ? explode(' ', $canon) : [];
    $normTokens = [];
    foreach ($rawTokens as $tok) {
        if ($tok === '') continue;
        $mapped = $tokenMap[$tok] ?? $tok;
        if ($mapped === '') continue;
        foreach (explode(' ', $mapped) as $sub) {
            if ($sub !== '') $normTokens[] = $sub;
        }
    }

    $legalSuffixes = ['pvt', 'ltd', 'llp', 'co', 'inc', 'corporation', 'group'];
    $coreTokens = $normTokens;
    while (!empty($coreTokens) && in_array(end($coreTokens), $legalSuffixes, true)) {
        array_pop($coreTokens);
    }
    if (empty($coreTokens)) {
        $coreTokens = $normTokens;
    }

    $genericWords = [
        'construction', 'engineer', 'enterprise', 'infra', 'infracon', 'service', 'industry',
        'co', 'project', 'builder', 'buildcon', 'solution', 'supplier', 'suppliers',
        'trader', 'traders', 'devlopers', 'pvt', 'ltd', 'llp', 'and', 'of', 'the',
        'guj', 'india', 'group', 'corporation', 'associates', 'agencies', 'system', 'systems',
    ];
    $distinctTokens = array_values(array_filter($coreTokens, static fn($t) => !in_array($t, $genericWords, true)));

    return [
        'lower'          => $lower,
        'canonical'      => implode(' ', $normTokens),
        'core'           => implode(' ', $coreTokens),
        'core_compact'   => implode('', $coreTokens),
        'distinct'       => $distinctTokens,
        'distinct_str'   => implode(' ', $distinctTokens),
        'distinct_comp'  => implode('', $distinctTokens),
    ];
}

function normalizedLevenshteinRatio(string $s1, string $s2): float {
    $len1 = strlen($s1);
    $len2 = strlen($s2);
    $maxLen = max($len1, $len2);
    if ($maxLen === 0) return 1.0;
    if ($maxLen > 250) return 0.0;
    return 1.0 - (levenshtein($s1, $s2) / $maxLen);
}

function jaroWinklerSimilarity(string $s1, string $s2): float {
    $len1 = strlen($s1);
    $len2 = strlen($s2);
    if ($len1 === 0 && $len2 === 0) return 1.0;
    if ($len1 === 0 || $len2 === 0) return 0.0;
    if ($s1 === $s2) return 1.0;

    $matchDistance = max(0, intdiv(max($len1, $len2), 2) - 1);
    $s1Matches = array_fill(0, $len1, false);
    $s2Matches = array_fill(0, $len2, false);

    $matches = 0;
    for ($i = 0; $i < $len1; $i++) {
        $start = max(0, $i - $matchDistance);
        $end = min($i + $matchDistance + 1, $len2);
        for ($j = $start; $j < $end; $j++) {
            if ($s2Matches[$j] || $s1[$i] !== $s2[$j]) continue;
            $s1Matches[$i] = true;
            $s2Matches[$j] = true;
            $matches++;
            break;
        }
    }
    if ($matches === 0) return 0.0;

    $transpositions = 0;
    $k = 0;
    for ($i = 0; $i < $len1; $i++) {
        if (!$s1Matches[$i]) continue;
        while (!$s2Matches[$k]) $k++;
        if ($s1[$i] !== $s2[$k]) $transpositions++;
        $k++;
    }

    $jaro = (($matches / $len1) + ($matches / $len2) + (($matches - $transpositions / 2) / $matches)) / 3.0;
    $prefix = 0;
    $maxPrefix = min(4, $len1, $len2);
    for ($i = 0; $i < $maxPrefix; $i++) {
        if ($s1[$i] === $s2[$i]) $prefix++;
        else break;
    }
    return $jaro + ($prefix * 0.1 * (1.0 - $jaro));
}

function normalizePhoneDigits(?string $phone): string {
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if (strlen($digits) < 7) return '';
    return strlen($digits) > 10 ? substr($digits, -10) : $digits;
}

function computeDuplicatePairSignature(array $a, array $b): string {
    $payload = [
        'a' => [
            (int)$a['id'],
            (string)$a['name'],
            strtolower(trim((string)($a['email'] ?? ''))),
            normalizePhoneDigits($a['phone'] ?? ''),
            strtoupper(trim((string)($a['gst_no'] ?? ''))),
        ],
        'b' => [
            (int)$b['id'],
            (string)$b['name'],
            strtolower(trim((string)($b['email'] ?? ''))),
            normalizePhoneDigits($b['phone'] ?? ''),
            strtoupper(trim((string)($b['gst_no'] ?? ''))),
        ],
    ];
    return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * Evaluates a single ordered company pair (a.id < b.id) across all 4 detection levels.
 */
function evaluateDuplicatePair(array $a, array $b, array $profA, array $profB, array $config = []): ?array {
    $fuzzyThreshold = (float)($config['fuzzy_threshold'] ?? 0.87);

    $reasons = [];
    $matchLevel = 0;
    $score = 0.0;

    $gstA = strtoupper(trim((string)($a['gst_no'] ?? '')));
    $gstB = strtoupper(trim((string)($b['gst_no'] ?? '')));
    $emailA = strtolower(trim((string)($a['email'] ?? '')));
    $emailB = strtolower(trim((string)($b['email'] ?? '')));
    $phoneA = normalizePhoneDigits($a['phone'] ?? '');
    $phoneB = normalizePhoneDigits($b['phone'] ?? '');

    $gstMatch = ($gstA !== '' && $gstB !== '' && $gstA === $gstB);
    $gstConflict = ($gstA !== '' && $gstB !== '' && $gstA !== $gstB);
    $emailMatch = ($emailA !== '' && $emailB !== '' && $emailA === $emailB);
    $phoneMatch = ($phoneA !== '' && $phoneB !== '' && $phoneA === $phoneB);

    // Level 1: Case-insensitive exact match
    if ($profA['lower'] !== '' && $profA['lower'] === $profB['lower']) {
        $matchLevel = 1;
        $score = 1.0;
        $reasons[] = 'Company names differ only in capitalisation or spacing';
    }
    // Level 2: Normalised canonical or suffix-stripped core match
    elseif ($profA['canonical'] !== '' && $profA['canonical'] === $profB['canonical']) {
        $matchLevel = 2;
        $score = 0.98;
        $reasons[] = 'Normalised company names match (punctuation, spacing, or abbreviations)';
    } elseif ($profA['core'] !== '' && $profA['core'] === $profB['core']) {
        $matchLevel = 2;
        $score = 0.95;
        $reasons[] = 'Normalised company names match (legal suffix variation)';
    } else {
        // Level 3: Fuzzy name matching with strict false-positive prevention
        $dCompA = $profA['distinct_comp'];
        $dCompB = $profB['distinct_comp'];
        $dStrA  = $profA['distinct_str'];
        $dStrB  = $profB['distinct_str'];

        $distinctAllowed = false;
        $distinctScore = 0.0;

        if ($dCompA !== '' && $dCompB !== '') {
            if ($dCompA === $dCompB) {
                $distinctAllowed = true;
                $distinctScore = 1.0;
            } else {
                $minDistLen = min(strlen($dCompA), strlen($dCompB));
                $levRatioDist = normalizedLevenshteinRatio($dCompA, $dCompB);
                $jwDist = jaroWinklerSimilarity($dCompA, $dCompB);
                $levDist = ($minDistLen >= 4 && max(strlen($dCompA), strlen($dCompB)) <= 200)
                    ? levenshtein($dCompA, $dCompB)
                    : 99;
                $maxEditAllowed = $minDistLen >= 10 ? 2 : ($minDistLen >= 6 ? 1 : 0);

                // Require true edit-distance closeness (prevents prefix-only Jaro-Winkler false positives like SHREE X vs SHREE Y)
                if ($minDistLen >= 5 && ($levRatioDist >= 0.85 || ($maxEditAllowed > 0 && $levDist <= $maxEditAllowed))) {
                    $distinctAllowed = true;
                    $distinctScore = ($levRatioDist * 0.65) + ($jwDist * 0.35);
                } elseif (
                    min(strlen($profA['core_compact']), strlen($profB['core_compact'])) >= 10 &&
                    normalizedLevenshteinRatio($profA['core_compact'], $profB['core_compact']) >= 0.89
                ) {
                    // Catches concatenated-word typos (e.g. "RAJESHTANDEVLOPERS" vs "RAJASTHAN DEVLOPERS")
                    $distinctAllowed = true;
                    $distinctScore = normalizedLevenshteinRatio($profA['core_compact'], $profB['core_compact']);
                } elseif (count($profA['distinct']) >= 2 && count($profB['distinct']) >= 2) {
                    $commonDistinct = array_intersect($profA['distinct'], $profB['distinct']);
                    $jaccard = count($commonDistinct) / max(1, count(array_unique(array_merge($profA['distinct'], $profB['distinct']))));
                    if ($jaccard >= 0.67 && $levRatioDist >= 0.72) {
                        $distinctAllowed = true;
                        $distinctScore = max($levRatioDist, $jaccard);
                    }
                }
            }
        } elseif ($profA['core_compact'] !== '' && $profB['core_compact'] !== '') {
            // Both names composed exclusively of generic tokens (e.g., "Standard Construction" vs "Standard Constructions")
            $levCore = normalizedLevenshteinRatio($profA['core_compact'], $profB['core_compact']);
            if ($levCore >= 0.90) {
                $distinctAllowed = true;
                $distinctScore = $levCore;
            }
        }

        if ($distinctAllowed) {
            $levFull = normalizedLevenshteinRatio($profA['core_compact'], $profB['core_compact']);
            $jwFull  = jaroWinklerSimilarity($profA['core_compact'], $profB['core_compact']);
            $fullBlend = ($levFull * 0.65) + ($jwFull * 0.35);
            $combinedScore = max($distinctScore, $fullBlend);
            if ($combinedScore >= $fuzzyThreshold || ($dCompA !== '' && $dCompA === $dCompB && $levFull >= 0.75) || $levFull >= 0.86) {
                $matchLevel = 3;
                $score = round(min(0.94, max($combinedScore, $levFull)), 4);
                $reasons[] = ($dCompA === $dCompB && $dStrA !== '')
                    ? 'Matching distinctive company name with variation in business suffix/terms'
                    : 'Similar company spelling detected';
            }
        }
    }

    // Level 4: Supporting contact details (non-empty matches only)
    if ($gstMatch) {
        $reasons[] = 'Matching GST number detected';
    }
    if ($emailMatch) {
        $reasons[] = 'Matching email address detected';
    }
    if ($phoneMatch) {
        $reasons[] = 'Matching contact number detected';
    }

    $hasNameMatch = ($matchLevel > 0);
    $hasStrongContactMatch = ($gstMatch || $emailMatch || $phoneMatch);

    if (!$hasNameMatch && !$hasStrongContactMatch) {
        return null;
    }

    // Contact-only match with completely unrelated short names still flagged cautiously
    if (!$hasNameMatch && $hasStrongContactMatch) {
        $matchLevel = 4;
        $score = $gstMatch ? 0.90 : 0.72;
    }

    // Classify confidence
    if ($matchLevel === 1 || ($matchLevel === 2 && $profA['canonical'] === $profB['canonical']) || $gstMatch) {
        $confidence = 'High';
    } elseif ($matchLevel === 2 || ($matchLevel === 3 && ($score >= 0.91 || $emailMatch || $phoneMatch)) || ($emailMatch && $phoneMatch)) {
        $confidence = 'Medium';
    } else {
        $confidence = 'Low';
    }

    // Conflicts requiring explicit manual review
    $conflicts = [];
    if ($gstConflict) {
        $conflicts[] = "Different GST numbers ({$gstA} vs {$gstB}) — manual verification required";
        if ($confidence === 'High' && $matchLevel >= 2) {
            $confidence = 'Medium';
        }
    }
    if ($emailA !== '' && $emailB !== '' && $emailA !== $emailB) {
        $conflicts[] = "Different emails ({$emailA} vs {$emailB})";
    }
    if ($phoneA !== '' && $phoneB !== '' && $phoneA !== $phoneB) {
        $conflicts[] = "Different contact numbers ({$a['phone']} vs {$b['phone']})";
    }

    return [
        'pair_key'         => ((int)$a['id']) . '_' . ((int)$b['id']),
        'company_a'        => $a,
        'company_b'        => $b,
        'match_level'      => $matchLevel,
        'confidence'       => $confidence,
        'similarity_score' => (int) round($score * 100),
        'reasons'          => $reasons,
        'reason_text'      => implode('; ', $reasons),
        'conflicts'        => $conflicts,
        'has_gst_conflict' => $gstConflict,
        'pair_signature'   => computeDuplicatePairSignature($a, $b),
    ];
}

/**
 * Scans active companies for duplicate pairs using indexed candidate filtering + exact/fuzzy passes.
 * Persists suppression of ignored / kept-separate decisions unless records changed or $includeIgnored is true.
 */
function scanCompanyDuplicates(PDO $db, bool $includeIgnored = false, array $config = []): array {
    ensureAdminSchema($db);

    $companies = $db->query("
        SELECT p.id, p.name, p.address, p.phone, p.email, p.gst_no, p.created_at, p.updated_at,
               COALESCE(cc.cert_count, 0) AS cert_count
        FROM parties p
        LEFT JOIN (
            SELECT party_id, COUNT(*) AS cert_count
            FROM certificates
            GROUP BY party_id
        ) cc ON cc.party_id = p.id
        WHERE p.is_merged = 0
        ORDER BY p.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $profiles = [];
    foreach ($companies as $c) {
        $profiles[(int)$c['id']] = buildCompanyNameProfile((string)$c['name']);
    }

    // Load persisted decisions keyed by "a_b"
    $decisions = [];
    foreach ($db->query("SELECT * FROM company_duplicate_decisions")->fetchAll(PDO::FETCH_ASSOC) as $dec) {
        $decisions[$dec['company_a_id'] . '_' . $dec['company_b_id']] = $dec;
    }

    $suggestions = [];
    $suppressed = [];
    $flaggedCompanyIds = [];

    $n = count($companies);
    for ($i = 0; $i < $n; $i++) {
        $a = $companies[$i];
        $idA = (int)$a['id'];
        $profA = $profiles[$idA];

        for ($j = $i + 1; $j < $n; $j++) {
            $b = $companies[$j];
            $idB = (int)$b['id'];
            $profB = $profiles[$idB];

            $eval = evaluateDuplicatePair($a, $b, $profA, $profB, $config);
            if ($eval === null) {
                continue;
            }

            $key = $eval['pair_key'];
            $dec = $decisions[$key] ?? null;
            if ($dec && hash_equals((string)$dec['pair_signature'], (string)$eval['pair_signature'])) {
                $eval['decision_status'] = $dec['status'];
                $eval['decided_at'] = $dec['decided_at'];
                $suppressed[] = $eval;
                if (!$includeIgnored) {
                    continue;
                }
            } else {
                $eval['decision_status'] = null;
                $eval['decided_at'] = null;
                $flaggedCompanyIds[$idA] = true;
                $flaggedCompanyIds[$idB] = true;
            }

            $suggestions[] = $eval;
        }
    }

    $rankWeight = ['High' => 3, 'Medium' => 2, 'Low' => 1];
    usort($suggestions, static function ($x, $y) use ($rankWeight) {
        $rx = $rankWeight[$x['confidence']] ?? 0;
        $ry = $rankWeight[$y['confidence']] ?? 0;
        if ($rx !== $ry) return $ry <=> $rx;
        return $y['similarity_score'] <=> $x['similarity_score'];
    });

    return [
        'suggestions'         => $suggestions,
        'suppressed'          => $suppressed,
        'suppressed_count'    => count($suppressed),
        'flagged_company_ids' => array_keys($flaggedCompanyIds),
    ];
}

/**
 * Computes real-time administrator company statistics from the database.
 */
function getAdminCompanyStats(PDO $db): array {
    ensureAdminSchema($db);

    $row = $db->query("
        SELECT
            SUM(CASE WHEN is_merged = 0 THEN 1 ELSE 0 END) AS total_companies,
            SUM(CASE WHEN is_merged = 1 THEN 1 ELSE 0 END) AS merged_companies,
            SUM(CASE WHEN is_merged = 0 AND (email IS NULL OR email = '' OR phone IS NULL OR phone = '') THEN 1 ELSE 0 END) AS incomplete_contact,
            SUM(CASE WHEN is_merged = 0 AND gst_no IS NOT NULL AND gst_no != '' THEN 1 ELSE 0 END) AS with_gst,
            SUM(CASE WHEN is_merged = 0 AND (gst_no IS NULL OR gst_no = '') THEN 1 ELSE 0 END) AS without_gst
        FROM parties
    ")->fetch(PDO::FETCH_ASSOC);

    $scan = scanCompanyDuplicates($db, false);

    return [
        'total_companies'               => (int)($row['total_companies'] ?? 0),
        'merged_companies'              => (int)($row['merged_companies'] ?? 0),
        'potential_duplicate_companies' => count($scan['flagged_company_ids']),
        'potential_duplicate_pairs'     => count($scan['suggestions']),
        'suppressed_duplicate_pairs'    => (int)$scan['suppressed_count'],
        'incomplete_contact'            => (int)($row['incomplete_contact'] ?? 0),
        'with_gst'                      => (int)($row['with_gst'] ?? 0),
        'without_gst'                   => (int)($row['without_gst'] ?? 0),
        'flagged_company_ids'           => $scan['flagged_company_ids'],
    ];
}

/**
 * Safely merges duplicate company `$sourceId` into retained `$targetId` inside a DB transaction.
 * Preserves all historical `certificates.party_name`, `site_location`, `form_data`, `cert_number`, and PDFs.
 */
function mergeCompaniesTransaction(
    PDO $db,
    int $sourceId,
    int $targetId,
    array $finalInput,
    bool $gstConflictAck,
    int $adminId
): array {
    ensureAdminSchema($db);

    if ($sourceId <= 0 || $targetId <= 0) {
        throw new InvalidArgumentException('Both source and target company IDs are required.');
    }
    if ($sourceId === $targetId) {
        throw new InvalidArgumentException('Source and destination company IDs must be different.');
    }

    $validated = validateCompanyPayload($finalInput);
    if (!$validated['valid']) {
        $firstError = reset($validated['errors']) ?: 'Validation failed.';
        throw new InvalidArgumentException($firstError);
    }
    $finalData = $validated['data'];

    $lowId = min($sourceId, $targetId);
    $highId = max($sourceId, $targetId);

    try {
        $db->beginTransaction();

        // Lock both rows in deterministic ascending ID order to avoid deadlocks and concurrent merges
        $lockStmt = $db->prepare("SELECT * FROM parties WHERE id IN (?, ?) ORDER BY id ASC FOR UPDATE");
        $lockStmt->execute([$lowId, $highId]);
        $lockedRows = [];
        foreach ($lockStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $lockedRows[(int)$r['id']] = $r;
        }

        $source = $lockedRows[$sourceId] ?? null;
        $target = $lockedRows[$targetId] ?? null;
        if (!$source || !$target) {
            throw new RuntimeException('One or both selected company records no longer exist.');
        }
        if ((int)$source['is_merged'] === 1) {
            throw new RuntimeException("Company #{$sourceId} ({$source['name']}) has already been merged.");
        }
        if ((int)$target['is_merged'] === 1) {
            throw new RuntimeException("Target company #{$targetId} ({$target['name']}) has already been merged into another record.");
        }

        // Guard against circular merge chain if source somehow already has children pointing to it
        $childCheck = $db->prepare("SELECT COUNT(*) FROM parties WHERE merged_into_id = ?");
        $childCheck->execute([$sourceId]);
        $previouslyMergedIntoSource = (int)$childCheck->fetchColumn();

        $srcGst = strtoupper(trim((string)($source['gst_no'] ?? '')));
        $dstGst = strtoupper(trim((string)($target['gst_no'] ?? '')));
        if ($srcGst !== '' && $dstGst !== '' && $srcGst !== $dstGst && !$gstConflictAck) {
            throw new InvalidArgumentException('Conflicting GST numbers detected. Explicit administrator acknowledgement is required before merging.');
        }

        // Count affected certificates on source
        $certCountStmt = $db->prepare("SELECT COUNT(*) FROM certificates WHERE party_id = ?");
        $certCountStmt->execute([$sourceId]);
        $movedCertsCount = (int)$certCountStmt->fetchColumn();

        // 1. Update retained target company with administrator-selected final fields
        $db->prepare("
            UPDATE parties
            SET name = ?, email = ?, phone = ?, gst_no = ?, address = ?
            WHERE id = ?
        ")->execute([
            $finalData['name'],
            $finalData['email'],
            $finalData['phone'],
            $finalData['gst_no'],
            $finalData['address'] ?? $target['address'],
            $targetId,
        ]);

        // 2. Migrate certificate foreign keys while preserving all historical printed party_name/form_data/PDFs untouched
        if ($movedCertsCount > 0) {
            $db->prepare("UPDATE certificates SET party_id = ? WHERE party_id = ?")
               ->execute([$targetId, $sourceId]);
        }

        // Repoint any earlier archived records that pointed to $sourceId so no dangling merge chain exists
        if ($previouslyMergedIntoSource > 0) {
            $db->prepare("UPDATE parties SET merged_into_id = ? WHERE merged_into_id = ?")
               ->execute([$targetId, $sourceId]);
        }

        // 3. Soft-archive the duplicate source record
        $now = date('Y-m-d H:i:s');
        $db->prepare("
            UPDATE parties
            SET is_merged = 1, merged_into_id = ?, merged_at = ?, merged_by = ?
            WHERE id = ?
        ")->execute([$targetId, $now, $adminId, $sourceId]);

        // 4. Clean duplicate decisions referencing the archived source, and invalidate stale target signatures
        $db->prepare("DELETE FROM company_duplicate_decisions WHERE company_a_id = ? OR company_b_id = ?")
           ->execute([$sourceId, $sourceId]);
        $db->prepare("DELETE FROM company_duplicate_decisions WHERE company_a_id = ? OR company_b_id = ?")
           ->execute([$targetId, $targetId]);

        // 5. Record full merge snapshot in company_merge_history
        $adminLabel = resolveAuditUserLabel($db, $adminId);
        $ip = function_exists('getClientIp') ? getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        $targetAfterStmt = $db->prepare("SELECT * FROM parties WHERE id = ? LIMIT 1");
        $targetAfterStmt->execute([$targetId]);
        $targetAfter = $targetAfterStmt->fetch(PDO::FETCH_ASSOC) ?: $finalData;

        $db->prepare("
            INSERT INTO company_merge_history
              (source_company_id, source_company_name, target_company_id, target_company_name,
               source_snapshot_json, target_before_json, target_after_json,
               moved_certificates_count, gst_conflict_acknowledged, merged_by, merged_by_label, ip_address, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $sourceId,
            substr((string)$source['name'], 0, 200),
            $targetId,
            substr((string)$finalData['name'], 0, 200),
            json_encode($source, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($target, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($targetAfter, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $movedCertsCount,
            $gstConflictAck ? 1 : 0,
            $adminId,
            $adminLabel ? substr($adminLabel, 0, 180) : null,
            substr($ip, 0, 45),
            $now,
        ]);
        $mergeHistoryId = (int)$db->lastInsertId();

        $db->commit();

        logAudit(
            $adminId,
            'COMPANY_MERGE',
            'parties',
            $targetId,
            [
                'merge_history_id'          => $mergeHistoryId,
                'source_company_id'         => $sourceId,
                'source_company_name'       => $source['name'],
                'target_company_id'         => $targetId,
                'target_before'             => $target,
                'target_after'              => $targetAfter,
                'moved_certificates_count'  => $movedCertsCount,
                'gst_conflict_acknowledged' => $gstConflictAck,
            ],
            "Admin merged company #{$sourceId} ({$source['name']}) into #{$targetId} ({$finalData['name']}); moved {$movedCertsCount} certificate reference(s)",
            $db
        );

        return [
            'merge_history_id'         => $mergeHistoryId,
            'source_company_id'        => $sourceId,
            'target_company_id'        => $targetId,
            'target_company'           => $targetAfter,
            'moved_certificates_count' => $movedCertsCount,
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
