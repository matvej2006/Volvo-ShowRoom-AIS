<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/export.php';

require_admin();

$format = strtolower((string) ($_GET['format'] ?? ''));

if (!in_array($format, ['docx', 'pdf', 'xlsx'], true)) {
    http_response_code(400);
    exit('Unsupported export format.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

$report = dashboard_export_data(db());
$name   = 'volvo-dashboard-' . date('Y-m-d');

switch ($format) {
    case 'docx':
        export_send(
            export_docx($report),
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $name . '.docx'
        );

    case 'xlsx':
        export_send(
            export_xlsx($report),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $name . '.xlsx'
        );

    case 'pdf':
        export_send(
            export_pdf($report),
            'application/pdf',
            $name . '.pdf'
        );
}
