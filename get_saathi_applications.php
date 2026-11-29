<?php
/**
 * get_saathi_applications.php — every Solar Saathi "Apply now" application for
 * the dashboard's Documents section: the customer (from saathi_leads), the
 * application status and connection details, and each application's document
 * list (metadata only; the files themselves come from saathi_document_file.php,
 * which logs every view).
 *
 *   GET get_saathi_applications.php            → { applications: [...], statuses, labels }
 *
 * Owner login only (see require_owner_login in saathi_docs_lib.php): these are
 * customers' ID and bank papers, so the shared X-Admin-Key is not enough.
 * Uses the existing tables created by saathi_apply.php — no new table.
 */
require __DIR__ . '/db.php';
send_cors_headers();
require __DIR__ . '/saathi_docs_lib.php';
require_owner_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

saathi_docs_tables($pdo);

// Railway MySQL runs in UTC; send the DB's offset with each date so the
// dashboard shows local time (same approach as get_saathi_leads.php).
$offset = (string) $pdo->query("SELECT TIME_FORMAT(TIMEDIFF(NOW(), UTC_TIMESTAMP()), '%H:%i')")->fetchColumn();
$offset = ($offset !== '' && $offset[0] !== '-' ? '+' : '') . $offset;
$iso = static fn($d) => $d ? str_replace(' ', 'T', $d) . $offset : null;

$apps = $pdo->query(
    "SELECT a.*, l.name AS lead_name, l.mobile, l.email, l.district, l.state, l.booking_id,
            l.system_kw, l.status AS lead_status
       FROM saathi_applications a
       LEFT JOIN saathi_leads l ON l.journey_id = a.journey_id
      ORDER BY (a.submitted_at IS NULL), a.submitted_at DESC, a.updated_at DESC"
)->fetchAll();

$docsByJourney = [];
if ($apps) {
    $ids = array_column($apps, 'journey_id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM saathi_documents WHERE journey_id IN ($in) ORDER BY id");
    $st->execute($ids);
    foreach ($st->fetchAll() as $d) {
        $j = saathi_doc_json($d);
        $j['uploaded'] = $iso($d['uploaded_at']);
        $docsByJourney[$d['journey_id']][] = $j;
    }
}

$out = [];
foreach ($apps as $a) {
    $docs = $docsByJourney[$a['journey_id']] ?? [];
    $out[] = [
        'journeyId'   => $a['journey_id'],
        'status'      => $a['status'],
        'customer'    => [
            'name'      => $a['lead_name'] ?: $a['name_on_bill'],
            'mobile'    => (string) ($a['mobile'] ?? ''),
            'email'     => (string) ($a['email'] ?? ''),
            'place'     => implode(', ', array_filter([$a['district'] ?? '', $a['state'] ?? ''])),
            'bookingId' => (string) ($a['booking_id'] ?? ''),
            'systemKw'  => $a['system_kw'] !== null ? (float) $a['system_kw'] : null,
        ],
        'discom'      => $a['discom'],
        'consumerNo'  => $a['consumer_no'],
        'nameOnBill'  => $a['name_on_bill'],
        'language'    => $a['language'],
        'submittedAt' => $iso($a['submitted_at']),
        'updatedAt'   => $iso($a['updated_at']),
        'createdAt'   => $iso($a['created_at']),
        'documents'   => $docs,
        'missing'     => saathi_missing_docs($pdo, $a['journey_id']),
        'counts'      => [
            'total'    => count($docs),
            'verified' => count(array_filter($docs, fn($d) => $d['status'] === 'Verified')),
            'reupload' => count(array_filter($docs, fn($d) => $d['status'] === 'Re-upload')),
        ],
    ];
}

echo json_encode([
    'applications' => $out,
    'statuses'     => SAATHI_APP_STATUSES,
    'labels'       => array_map(static fn($d) => $d[0], SAATHI_DOCS),
]);
