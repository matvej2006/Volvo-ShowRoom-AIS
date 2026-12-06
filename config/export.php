<?php

declare(strict_types=1);

/**
 * Экспорт сводных таблиц дашборда в DOCX, XLSX и PDF.
 *
 * DOCX/XLSX собираются как OOXML-пакеты (ZIP) без внешних библиотек.
 * PDF формируется через TCPDF из lib/tcpdf.
 */

require_once __DIR__ . '/i18n.php';

function export_money(float $value): string
{
    return number_format($value, 0, ',', ' ') . ' Br';
}

function export_date(?string $value): string
{
    return $value !== null && $value !== '' ? date('d.m.Y H:i', strtotime($value)) : '—';
}

/**
 * Данные дашборда в едином виде для всех форматов.
 */
function dashboard_export_data(PDO $pdo): array
{
    $carsByStatus = [];
    foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM cars GROUP BY status')->fetchAll() as $row) {
        $carsByStatus[$row['status']] = (int) $row['c'];
    }
    $totalCars     = array_sum($carsByStatus);
    $availableCars = $carsByStatus['available'] ?? 0;

    $usersByRole = [];
    foreach ($pdo->query('SELECT role, COUNT(*) AS c FROM users GROUP BY role')->fetchAll() as $row) {
        $usersByRole[$row['role']] = (int) $row['c'];
    }
    $totalUsers = array_sum($usersByRole);

    $salesAgg = $pdo->query(
        'SELECT COUNT(*) AS c, COALESCE(SUM(price), 0) AS total FROM sales'
    )->fetch();
    $salesCount = (int) ($salesAgg['c'] ?? 0);
    $salesTotal = (float) ($salesAgg['total'] ?? 0);

    $monthSales = $pdo->query(
        "SELECT COUNT(*) AS c, COALESCE(SUM(price), 0) AS total
           FROM sales
          WHERE sold_at >= DATE_FORMAT(NOW(), '%Y-%m-01')"
    )->fetch();
    $monthSalesCount = (int) ($monthSales['c'] ?? 0);
    $monthRevenue    = (float) ($monthSales['total'] ?? 0);

    $newLeads       = (int) $pdo->query("SELECT COUNT(*) FROM test_drives WHERE status = 'new'")->fetchColumn();
    $totalLeads     = (int) $pdo->query('SELECT COUNT(*) FROM test_drives')->fetchColumn();
    $activeBookings = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status IN ('new', 'confirmed')")->fetchColumn();
    $totalBookings  = (int) $pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();

    $recentSales = $pdo->query(
        'SELECT s.id, s.contract_number, s.price, s.payment_type, s.sold_at,
                m.name AS model_name, c.year, cl.name AS client_name
           FROM sales s
           JOIN cars c        ON c.id  = s.car_id
           JOIN car_models m  ON m.id  = c.model_id
           JOIN users cl      ON cl.id = s.client_id
       ORDER BY s.sold_at DESC, s.id DESC
          LIMIT 6'
    )->fetchAll();

    $recentActivity = $pdo->query(
        'SELECT al.action, al.entity, al.entity_id, al.created_at, u.name AS user_name
           FROM activity_log al
      LEFT JOIN users u ON u.id = al.user_id
       ORDER BY al.created_at DESC, al.id DESC
          LIMIT 12'
    )->fetchAll();

    $monthlyRows = $pdo->query(
        "SELECT DATE_FORMAT(sold_at, '%Y-%m') AS ym, COUNT(*) AS c, COALESCE(SUM(price), 0) AS total
           FROM sales
          WHERE sold_at >= DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 5 MONTH), '%Y-%m-01')
       GROUP BY ym
       ORDER BY ym"
    )->fetchAll();

    $byMonth = [];
    foreach ($monthlyRows as $row) {
        $byMonth[$row['ym']] = ['count' => (int) $row['c'], 'total' => (float) $row['total']];
    }

    $monthNames = [1 => 'Янв', 2 => 'Фев', 3 => 'Мар', 4 => 'Апр', 5 => 'Май', 6 => 'Июн',
                   7 => 'Июл', 8 => 'Авг', 9 => 'Сен', 10 => 'Окт', 11 => 'Ноя', 12 => 'Дек'];

    $monthly = [];
    $cursor = (new DateTimeImmutable('first day of this month'))->modify('-5 months');
    for ($i = 0; $i < 6; $i++) {
        $d   = $cursor->modify('+' . $i . ' months');
        $key = $d->format('Y-m');
        $monthly[] = [
            t($monthNames[(int) $d->format('n')]),
            $byMonth[$key]['count'] ?? 0,
            $byMonth[$key]['total'] ?? 0.0,
        ];
    }

    $statusLabels = [
        'available' => 'В наличии',
        'reserved'  => 'Забронирован',
        'sold'      => 'Продан',
        'service'   => 'На обслуживании',
    ];

    $roleLabels = [
        'admin'   => 'Администратор',
        'manager' => 'Менеджер',
        'client'  => 'Клиент',
    ];

    $paymentLabels = [
        'cash'    => 'Наличные',
        'credit'  => 'Кредит',
        'leasing' => 'Лизинг',
        'card'    => 'Карта',
    ];

    $actionLabels = [
        'user.login'         => 'Вход',
        'user.logout'        => 'Выход',
        'user.register'      => 'Регистрация',
        'booking.create'     => 'Бронирование',
        'test_drive.create'  => 'Тест-драйв',
        'test_drive.approve' => 'Тест-драйв одобрен',
        'test_drive.done'    => 'Тест-драйв пройден',
        'test_drive.cancel'  => 'Тест-драйв отменён',
        'sale.create'        => 'Продажа',
    ];

    $kpi = [
        [t('В наличии'), $availableCars, t('всего авто в базе: ') . $totalCars],
        [t('Продажи'), $salesCount, t('за этот месяц: ') . $monthSalesCount],
        [t('Выручка'), $salesTotal, t('за этот месяц: ') . export_money($monthRevenue)],
        [t('Новые заявки'), $newLeads, t('всего заявок: ') . $totalLeads],
        [t('Активные брони'), $activeBookings, t('всего броней: ') . $totalBookings],
        [t('Пользователи'), $totalUsers, t('клиентов: ') . ($usersByRole['client'] ?? 0)],
    ];

    $carsStatusRows = [];
    foreach ($statusLabels as $key => $label) {
        $carsStatusRows[] = [t($label), $carsByStatus[$key] ?? 0];
    }

    $rolesRows = [];
    foreach ($roleLabels as $key => $label) {
        $rolesRows[] = [t($label), $usersByRole[$key] ?? 0];
    }

    $salesRows = [];
    foreach ($recentSales as $sale) {
        $salesRows[] = [
            (string) $sale['contract_number'],
            'Volvo ' . $sale['model_name'] . ', ' . $sale['year'],
            (string) $sale['client_name'],
            (float) $sale['price'],
            t($paymentLabels[$sale['payment_type']] ?? (string) $sale['payment_type']),
            export_date($sale['sold_at']),
        ];
    }

    $activityRows = [];
    foreach ($recentActivity as $log) {
        $entity = '';
        if (!empty($log['entity'])) {
            $entity = (string) $log['entity'];
            if ($log['entity_id'] !== null) {
                $entity .= ' #' . (int) $log['entity_id'];
            }
        }

        $activityRows[] = [
            export_date($log['created_at']),
            $log['user_name'] !== null && $log['user_name'] !== '' ? (string) $log['user_name'] : t('Гость'),
            t($actionLabels[$log['action']] ?? (string) $log['action']),
            $entity !== '' ? $entity : '—',
        ];
    }

    return [
        'title'     => t('Сводка по автосалону'),
        'generated' => t('Сформировано:') . ' ' . date('d.m.Y H:i'),
        'sections'  => [
            [
                'title'   => t('Ключевые показатели'),
                'headers' => [t('Показатель'), t('Значение'), t('Комментарий')],
                'types'   => ['text', 'number', 'text'],
                'rows'    => $kpi,
            ],
            [
                'title'   => t('Продажи за 6 месяцев'),
                'headers' => [t('Месяц'), t('Продажи'), t('Выручка')],
                'types'   => ['text', 'number', 'money'],
                'rows'    => $monthly,
            ],
            [
                'title'   => t('Автомобили по статусам'),
                'headers' => [t('Статус'), t('Количество')],
                'types'   => ['text', 'number'],
                'rows'    => $carsStatusRows,
            ],
            [
                'title'   => t('Пользователи по ролям'),
                'headers' => [t('Роль'), t('Количество')],
                'types'   => ['text', 'number'],
                'rows'    => $rolesRows,
            ],
            [
                'title'   => t('Последние продажи'),
                'headers' => [t('Договор'), t('Автомобиль'), t('Клиент'), t('Сумма'), t('Оплата'), t('Дата')],
                'types'   => ['text', 'text', 'text', 'money', 'text', 'text'],
                'rows'    => $salesRows,
            ],
            [
                'title'   => t('Последние действия сотрудников'),
                'headers' => [t('Время'), t('Пользователь'), t('Действие'), t('Объект')],
                'types'   => ['text', 'text', 'text', 'text'],
                'rows'    => $activityRows,
            ],
        ],
    ];
}

// ---------------------------------------------------------------------------
// Общие помощники
// ---------------------------------------------------------------------------

function export_xml(string $value): string
{
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function export_html(string $value): string
{
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

    return htmlspecialchars($value, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function export_cell_text(mixed $value, string $type): string
{
    if ($type === 'money') {
        return export_money((float) $value);
    }
    if ($type === 'number') {
        return number_format((float) $value, 0, ',', ' ');
    }

    return (string) $value;
}

function export_numeric(mixed $value): string
{
    if (is_int($value)) {
        return (string) $value;
    }

    $text = number_format((float) $value, 2, '.', '');
    $text = rtrim(rtrim($text, '0'), '.');

    return $text === '' ? '0' : $text;
}

function export_col_letter(int $number): string
{
    $letters = '';
    while ($number > 0) {
        $number--;
        $letters = chr(65 + ($number % 26)) . $letters;
        $number = intdiv($number, 26);
    }

    return $letters;
}

/**
 * Минимальный ZIP-архив (метод store) без расширения zip.
 *
 * @param array<string, string> $files
 */
function export_zip(array $files): string
{
    $localFormat   = 'V' . str_repeat('v', 5) . str_repeat('V', 3) . str_repeat('v', 2);
    $centralFormat = 'V' . str_repeat('v', 6) . str_repeat('V', 3) . str_repeat('v', 5) . str_repeat('V', 2);
    $eocdFormat    = 'V' . str_repeat('v', 4) . str_repeat('V', 2) . 'v';

    $now = getdate();
    $dosTime = (($now['hours'] & 0x1F) << 11) | (($now['minutes'] & 0x3F) << 5) | (($now['seconds'] >> 1) & 0x1F);
    $dosDate = ((($now['year'] - 1980) & 0x7F) << 9) | (($now['mon'] & 0x0F) << 5) | ($now['mday'] & 0x1F);

    $local   = '';
    $central = '';
    $offset  = 0;

    foreach ($files as $name => $data) {
        $name = str_replace('\\', '/', (string) $name);
        $crc  = crc32($data);
        $size = strlen($data);

        $entry = pack(
            $localFormat,
            0x04034b50,
            20,
            0,
            0,
            $dosTime,
            $dosDate,
            $crc,
            $size,
            $size,
            strlen($name),
            0
        ) . $name . $data;

        $local .= $entry;

        $central .= pack(
            $centralFormat,
            0x02014b50,
            20,
            20,
            0,
            0,
            $dosTime,
            $dosDate,
            $crc,
            $size,
            $size,
            strlen($name),
            0,
            0,
            0,
            0,
            0,
            $offset
        ) . $name;

        $offset += strlen($entry);
    }

    $count = count($files);

    return $local . $central . pack(
        $eocdFormat,
        0x06054b50,
        0,
        0,
        $count,
        $count,
        strlen($central),
        $offset,
        0
    );
}

function export_send(string $content, string $mime, string $filename): never
{
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($content));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    echo $content;
    exit;
}

// ---------------------------------------------------------------------------
// DOCX
// ---------------------------------------------------------------------------

function export_docx(array $report): string
{
    $body = '';

    $body .= '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="120"/></w:pPr>'
        . '<w:r><w:rPr><w:b/><w:sz w:val="32"/></w:rPr><w:t xml:space="preserve">'
        . export_xml($report['title']) . '</w:t></w:r></w:p>';

    $body .= '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="240"/></w:pPr>'
        . '<w:r><w:rPr><w:sz w:val="18"/><w:color w:val="666666"/></w:rPr><w:t xml:space="preserve">'
        . export_xml($report['generated']) . '</w:t></w:r></w:p>';

    foreach ($report['sections'] as $section) {
        $columns = count($section['headers']);
        $width   = max(1200, intdiv(15000, max(1, $columns)));

        $body .= '<w:p><w:pPr><w:spacing w:before="240" w:after="120"/></w:pPr>'
            . '<w:r><w:rPr><w:b/><w:sz w:val="26"/></w:rPr><w:t xml:space="preserve">'
            . export_xml($section['title']) . '</w:t></w:r></w:p>';

        $body .= '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/><w:tblW w:w="5000" w:type="pct"/>'
            . '<w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="1" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/>'
            . '</w:tblPr><w:tblGrid>';

        for ($i = 0; $i < $columns; $i++) {
            $body .= '<w:gridCol w:w="' . $width . '"/>';
        }
        $body .= '</w:tblGrid>';

        $body .= '<w:tr><w:trPr><w:tblHeader/></w:trPr>';
        foreach ($section['headers'] as $header) {
            $body .= '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="D9E2F3"/></w:tcPr>'
                . '<w:p><w:r><w:rPr><w:b/><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">'
                . export_xml((string) $header) . '</w:t></w:r></w:p></w:tc>';
        }
        $body .= '</w:tr>';

        foreach ($section['rows'] as $row) {
            $body .= '<w:tr>';
            foreach ($row as $index => $value) {
                $type = $section['types'][$index] ?? 'text';
                $body .= '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/></w:tcPr>'
                    . '<w:p><w:r><w:rPr><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">'
                    . export_xml(export_cell_text($value, $type)) . '</w:t></w:r></w:p></w:tc>';
            }
            $body .= '</w:tr>';
        }

        $body .= '</w:tbl>';
    }

    $body .= '<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>'
        . '<w:pgMar w:top="720" w:right="720" w:bottom="720" w:left="720" w:header="360" w:footer="360" w:gutter="0"/>'
        . '</w:sectPr>';

    $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body>' . $body . '</w:body></w:document>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/>'
        . '<w:sz w:val="20"/><w:lang w:val="ru-RU" w:eastAsia="ru-RU"/></w:rPr></w:rPrDefault>'
        . '<w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
        . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
        . '<w:style w:type="table" w:styleId="TableGrid"><w:name w:val="Table Grid"/><w:basedOn w:val="TableNormal"/>'
        . '<w:tblPr><w:tblBorders>'
        . '<w:top w:val="single" w:sz="4" w:space="0" w:color="808080"/>'
        . '<w:left w:val="single" w:sz="4" w:space="0" w:color="808080"/>'
        . '<w:bottom w:val="single" w:sz="4" w:space="0" w:color="808080"/>'
        . '<w:right w:val="single" w:sz="4" w:space="0" w:color="808080"/>'
        . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="808080"/>'
        . '<w:insideV w:val="single" w:sz="4" w:space="0" w:color="808080"/>'
        . '</w:tblBorders><w:tblCellMar><w:top w:w="60" w:type="dxa"/><w:left w:w="90" w:type="dxa"/>'
        . '<w:bottom w:w="60" w:type="dxa"/><w:right w:w="90" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
        . '<w:style w:type="table" w:default="1" w:styleId="TableNormal"><w:name w:val="Normal Table"/>'
        . '<w:tblPr><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="108" w:type="dxa"/>'
        . '<w:bottom w:w="0" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
        . '</w:styles>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>';

    $documentRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $now = gmdate('Y-m-d\TH:i:s\Z');

    $core = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
        . ' xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/"'
        . ' xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . export_xml($report['title']) . '</dc:title>'
        . '<dc:creator>VolvoCarsBy</dc:creator><cp:lastModifiedBy>VolvoCarsBy</cp:lastModifiedBy>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
        . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
        . '</cp:coreProperties>';

    $app = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"'
        . ' xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
        . '<Application>VolvoCarsBy</Application></Properties>';

    return export_zip([
        '[Content_Types].xml'          => $contentTypes,
        '_rels/.rels'                  => $rootRels,
        'docProps/core.xml'            => $core,
        'docProps/app.xml'             => $app,
        'word/document.xml'            => $document,
        'word/styles.xml'              => $styles,
        'word/_rels/document.xml.rels' => $documentRels,
    ]);
}

// ---------------------------------------------------------------------------
// XLSX
// ---------------------------------------------------------------------------

function export_xlsx_sheet(array $section): string
{
    $headers = $section['headers'];
    $types   = $section['types'];
    $columns = count($headers);

    $cols = '';
    for ($i = 0; $i < $columns; $i++) {
        $width = $i === 0 ? 26 : 20;
        $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
    }

    $rowsXml = '<row r="1">';
    foreach ($headers as $i => $header) {
        $rowsXml .= '<c r="' . export_col_letter($i + 1) . '1" s="1" t="inlineStr"><is><t xml:space="preserve">'
            . export_xml((string) $header) . '</t></is></c>';
    }
    $rowsXml .= '</row>';

    $rowNumber = 2;
    foreach ($section['rows'] as $row) {
        $rowsXml .= '<row r="' . $rowNumber . '">';
        foreach ($row as $i => $value) {
            $type = $types[$i] ?? 'text';
            $ref  = export_col_letter($i + 1) . $rowNumber;

            if ($type === 'money') {
                $rowsXml .= '<c r="' . $ref . '" s="2"><v>' . export_numeric($value) . '</v></c>';
            } elseif ($type === 'number') {
                $rowsXml .= '<c r="' . $ref . '" s="3"><v>' . export_numeric($value) . '</v></c>';
            } else {
                $rowsXml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
                    . export_xml((string) $value) . '</t></is></c>';
            }
        }
        $rowsXml .= '</row>';
        $rowNumber++;
    }

    $lastRow = max(1, $rowNumber - 1);
    $lastCol = export_col_letter($columns);

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<dimension ref="A1:' . $lastCol . $lastRow . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . '<cols>' . $cols . '</cols>'
        . '<sheetData>' . $rowsXml . '</sheetData>'
        . '<autoFilter ref="A1:' . $lastCol . $lastRow . '"/>'
        . '</worksheet>';
}

function export_xlsx(array $report): string
{
    $sheetFiles    = [];
    $sheetRels     = '';
    $contentSheets = '';
    $sheetEntries  = '';

    $usedNames = [];

    foreach ($report['sections'] as $index => $section) {
        $number = $index + 1;
        $path   = 'xl/worksheets/sheet' . $number . '.xml';
        $sheetFiles[$path] = export_xlsx_sheet($section);

        $sheetRels .= '<Relationship Id="rId' . $number . '"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
            . ' Target="worksheets/sheet' . $number . '.xml"/>';

        $contentSheets .= '<Override PartName="/' . $path . '"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';

        $name = preg_replace('/[\\\\\\/\\*\\?\\:\\[\\]]/', ' ', (string) $section['title']) ?? (string) $section['title'];
        $name = trim(mb_substr($name, 0, 31));
        if ($name === '') {
            $name = 'Sheet ' . $number;
        }
        $base = $name;
        $suffix = 2;
        while (isset($usedNames[mb_strtolower($name)])) {
            $suffixText = ' ' . $suffix++;
            $name = mb_substr($base, 0, 31 - mb_strlen($suffixText)) . $suffixText;
        }
        $usedNames[mb_strtolower($name)] = true;

        $sheetEntries .= '<sheet name="' . export_xml($name) . '" sheetId="' . $number . '" r:id="rId' . $number . '"/>';
    }

    $stylesRelId = count($report['sections']) + 1;
    $sheetRels .= '<Relationship Id="rId' . $stylesRelId . '"'
        . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $sheetEntries . '</sheets></workbook>';

    $stylesheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0 &quot;Br&quot;"/></numFmts>'
        . '<fonts count="2">'
        . '<font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
        . '<font><b/><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFD9E2F3"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . $contentSheets
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . $sheetRels . '</Relationships>';

    $now = gmdate('Y-m-d\TH:i:s\Z');

    $core = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
        . ' xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/"'
        . ' xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . export_xml($report['title']) . '</dc:title>'
        . '<dc:creator>VolvoCarsBy</dc:creator><cp:lastModifiedBy>VolvoCarsBy</cp:lastModifiedBy>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
        . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
        . '</cp:coreProperties>';

    $app = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"'
        . ' xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
        . '<Application>VolvoCarsBy</Application></Properties>';

    return export_zip([
        '[Content_Types].xml'        => $contentTypes,
        '_rels/.rels'                => $rootRels,
        'docProps/core.xml'          => $core,
        'docProps/app.xml'           => $app,
        'xl/workbook.xml'            => $workbook,
        'xl/_rels/workbook.xml.rels' => $workbookRels,
        'xl/styles.xml'              => $stylesheet,
    ] + $sheetFiles);
}

// ---------------------------------------------------------------------------
// PDF
// ---------------------------------------------------------------------------

function export_pdf(array $report): string
{
    if (!class_exists('TCPDF')) {
        require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';
    }

    $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('VolvoCarsBy');
    $pdf->SetAuthor('VolvoCarsBy');
    $pdf->SetTitle($report['title']);
    $pdf->SetSubject($report['title']);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(true, 10);
    $pdf->setFontSubsetting(true);
    $pdf->SetFont('dejavusans', '', 9);
    $pdf->AddPage();

    $html = '<h1 style="font-size:18px;font-weight:bold;text-align:center;color:#111111;">'
        . export_html($report['title']) . '</h1>'
        . '<p style="font-size:9px;text-align:center;color:#666666;">'
        . export_html($report['generated']) . '</p>';

    foreach ($report['sections'] as $section) {
        $html .= '<h2 style="font-size:12px;font-weight:bold;color:#1f2a3a;margin-top:10px;">'
            . export_html($section['title']) . '</h2>';

        $html .= '<table border="1" cellpadding="4" cellspacing="0" style="font-size:8.5px;border-color:#b8c2cc;">'
            . '<thead><tr style="background-color:#d9e2f3;font-weight:bold;">';

        foreach ($section['headers'] as $header) {
            $html .= '<th style="background-color:#d9e2f3;font-weight:bold;">'
                . export_html((string) $header) . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($section['rows'] as $row) {
            $html .= '<tr>';
            foreach ($row as $index => $value) {
                $type = $section['types'][$index] ?? 'text';
                $html .= '<td>' . export_html(export_cell_text($value, $type)) . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';
    }

    $pdf->writeHTML($html, true, false, true, false, '');

    return $pdf->Output('volvo-dashboard.pdf', 'S');
}
