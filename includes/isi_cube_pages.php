<?php

function usesNumberedCertificatePages(string $slug): bool
{
    return in_array($slug, ['cube_mould', 'isi_cube', 'cbr_mould', 'sieves', 'core_cutter', 'slumcone'], true);
}

function numberedCertificatePageCount(string $slug, $quantity, $pdfPages): int|false
{
    $value = filter_var($slug === 'sieves' ? $pdfPages : $quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($value === false) return false;

    $rowsPerPage = match ($slug) {
        'cube_mould', 'isi_cube' => 10,
        'cbr_mould' => 8,
        default => 1,
    };
    return intdiv($value - 1, $rowsPerPage) + 1;
}

function numberedCertificatePageNumbers(string $slug, string $first, int $count): array
{
    if ($count === 1) {
        return [$first];
    }
    if ($slug === 'sieves') {
        $numbers = [$first];
        for ($page = 2; $page <= $count; $page++) {
            $numbers[] = $first . '-' . $page;
        }
        return $numbers;
    }
    if (!preg_match('/^(.+-[0-9]{4})([0-9]{2,})$/D', $first, $parts)) {
        throw new InvalidArgumentException('This certificate number cannot be extended.');
    }
    $numbers = [];
    for ($page = 0; $page < $count; $page++) {
        $numbers[] = $parts[1] . str_pad((string)((int)$parts[2] + $page), strlen($parts[2]), '0', STR_PAD_LEFT);
    }
    return $numbers;
}

function findVerificationCertificate(PDO $db, string $number): array|false
{
    $columns = "c.party_name, c.site_location, c.calibration_date, c.next_due_date,
                c.pdf_url, it.label AS instrument_label,
                JSON_EXTRACT(IF(JSON_VALID(c.form_data), c.form_data, '{}'), '$.pdfPageCount') AS pdf_page_count,
                COALESCE(JSON_EXTRACT(IF(JSON_VALID(c.form_data), c.form_data, '{}'), '$.certificatePageNumbers'),
                         JSON_EXTRACT(IF(JSON_VALID(c.form_data), c.form_data, '{}'), '$.cubeMouldPageNumbers'),
                         JSON_EXTRACT(IF(JSON_VALID(c.form_data), c.form_data, '{}'), '$.isiCubePageNumbers')) AS page_numbers";
    $source = 'FROM certificates c JOIN instrument_types it ON it.id = c.instrument_type_id';
    $direct = $db->prepare("SELECT c.cert_number, $columns $source WHERE c.cert_number = ? LIMIT 1");
    $direct->execute([$number]);
    $certificate = $direct->fetch(PDO::FETCH_ASSOC);
    if ($certificate) {
        if ($certificate['page_numbers'] !== null) $certificate['numbered_pdf_page'] = 1;
        return $certificate;
    }

    $page = $db->prepare("SELECT ? AS cert_number, $columns $source
        WHERE it.slug IN ('cube_mould', 'isi_cube', 'cbr_mould', 'sieves', 'core_cutter', 'slumcone')
        HAVING JSON_CONTAINS(page_numbers, ?) = 1
        LIMIT 1");
    $page->execute([$number, json_encode($number)]);
    $certificate = $page->fetch(PDO::FETCH_ASSOC);
    if ($certificate) {
        $pageNumbers = json_decode($certificate['page_numbers'], true);
        $pageIndex = array_search($number, $pageNumbers, true);
        $certificate['numbered_pdf_page'] = $pageIndex + 1;
    }
    return $certificate;
}
