<?php

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/isi_cube_pages.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}
verifyCsrf();

$data = json_decode(file_get_contents('php://input'), true);
$slug = $data['instrument_type'] ?? 'isi_cube';
if (!is_string($slug) || !usesNumberedCertificatePages($slug)) {
    jsonResponse(false, 'Select a certificate type with numbered pages.', [], 422);
}
$count = numberedCertificatePageCount($slug, $data['quantity'] ?? null, $data['pdf_page_count'] ?? null);
if ($count === false) {
    jsonResponse(false, 'Enter a valid certificate quantity or page count.', [], 422);
}

$certId = (int)($data['cert_id'] ?? 0);
$sequenceCount = $slug === 'sieves' ? 1 : $count;
$token = $data['reservation'] ?? '';
$reservation = is_string($token) ? ($_SESSION['isi_cube_reservations'][$token] ?? null) : null;
if (!$reservation || $reservation['cert_id'] !== $certId || ($reservation['slug'] ?? 'isi_cube') !== $slug || $reservation['expires'] < time()) {
    $reservation = null;
    $token = bin2hex(random_bytes(16));
}

$db = getDB();
try {
    $db->beginTransaction();
    $stmt = $db->prepare("SELECT cc.* FROM certificate_counter cc
        JOIN instrument_types it ON it.id = cc.instrument_type_id
        WHERE it.slug = ? FOR UPDATE");
    $stmt->execute([$slug]);
    $counter = $stmt->fetch();
    if (!$counter) {
        throw new RuntimeException('The certificate counter is missing.');
    }

    $currentMonth = (int)date('n');
    $currentYear = (int)date('Y');
    $current = (int)$counter['current_year'] === $currentYear && (int)$counter['current_month'] === $currentMonth
        ? (int)$counter['current_no'] : 0;
    $prefix = $counter['prefix'] . '-' . date('ym');
    $existing = null;
    if ($certId) {
        $stmt = $db->prepare('SELECT cert_number, form_data FROM certificates WHERE id = ? AND instrument_type_id = ?');
        $stmt->execute([$certId, $counter['instrument_type_id']]);
        $existing = $stmt->fetch();
        if (!$existing) {
            throw new DomainException('Certificate not found.');
        }
    }

    $first = $existing['cert_number'] ?? $reservation['first'] ?? ($prefix . str_pad((string)($current + 1), 2, '0', STR_PAD_LEFT));
    $saved = json_decode($existing['form_data'] ?? '{}', true);
    $reserved = max($existing ? (int)($saved['certificateReservedPages'] ?? $saved['cubeMouldReservedPages'] ?? $saved['isiCubeReservedPages'] ?? 1) : 0, $reservation['reserved'] ?? 0);
    if ($sequenceCount > $reserved) {
        $numbers = numberedCertificatePageNumbers($slug, $first, $sequenceCount);
        $next = $prefix . str_pad((string)($current + 1), 2, '0', STR_PAD_LEFT);
        if ($numbers[$reserved] !== $next) {
            throw new DomainException('The consecutive numbers for additional pages are already in use. Create a new report for the larger quantity.');
        }

        $db->prepare('UPDATE certificate_counter SET current_no = ?, current_year = ?, current_month = ? WHERE id = ?')
            ->execute([$current + $sequenceCount - $reserved, $currentYear, $currentMonth, $counter['id']]);
    }
    $db->commit();
} catch (DomainException | InvalidArgumentException $e) {
    if ($db->inTransaction()) $db->rollBack();
    jsonResponse(false, $e->getMessage(), [], 409);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('Certificate page number reservation: ' . $e->getMessage());
    jsonResponse(false, 'Could not reserve certificate numbers.', [], 500);
}

foreach ($_SESSION['isi_cube_reservations'] ?? [] as $key => $entry) {
    if ($entry['expires'] < time()) {
        unset($_SESSION['isi_cube_reservations'][$key]);
    }
}
$_SESSION['isi_cube_reservations'][$token] = [
    'cert_id' => $certId,
    'slug' => $slug,
    'first' => $first,
    'count' => $count,
    'reserved' => max($sequenceCount, $reserved),
    'expires' => time() + 1800,
];
jsonResponse(true, 'Certificate numbers reserved.', ['reservation' => $token, 'cert_number' => $first]);
