<?php
declare(strict_types=1);

/**
 * Perhitungan Data Laporan LPJ Keuangan (Shared untuk laporan.php, laporan_cetak.php, export_csv.php)
 */

function resolve_report_period(array $query): array
{
    $mode = (string) ($query['mode'] ?? 'month');
    $allowedModes = ['month', 'quarter', 'semester', 'year', 'custom'];
    if (!in_array($mode, $allowedModes, true)) {
        $mode = 'month';
    }

    $year = max(2000, min(2100, (int) ($query['year'] ?? date('Y'))));
    $month = max(1, min(12, (int) ($query['month'] ?? date('n'))));
    $quarter = max(1, min(4, (int) ($query['quarter'] ?? ceil((int) date('n') / 3))));
    $semester = max(1, min(2, (int) ($query['semester'] ?? ((int) date('n') <= 6 ? 1 : 2))));

    $startDate = '';
    $endDate = '';
    $label = '';

    switch ($mode) {
        case 'quarter':
            $mStart = ($quarter - 1) * 3 + 1;
            $mEnd = $mStart + 2;
            $startDate = sprintf('%04d-%02d-01', $year, $mStart);
            $endDate = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $mEnd)));
            $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'][$quarter];
            $label = "Triwulan $roman Tahun $year (" . bulan_indonesia($mStart) . ' – ' . bulan_indonesia($mEnd) . ')';
            break;

        case 'semester':
            $mStart = $semester === 1 ? 1 : 7;
            $mEnd = $semester === 1 ? 6 : 12;
            $startDate = sprintf('%04d-%02d-01', $year, $mStart);
            $endDate = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $mEnd)));
            $label = "Semester $semester Tahun $year (" . bulan_indonesia($mStart) . ' – ' . bulan_indonesia($mEnd) . ')';
            break;

        case 'year':
            $startDate = sprintf('%04d-01-01', $year);
            $endDate = sprintf('%04d-12-31', $year);
            $label = "Tahun Buku $year";
            break;

        case 'custom':
            $s = trim((string) ($query['start_date'] ?? ''));
            $e = trim((string) ($query['end_date'] ?? ''));
            $startDate = is_valid_date($s) ? $s : date('Y-m-01');
            $endDate = is_valid_date($e) ? $e : date('Y-m-t');
            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }
            $label = tanggal_indo($startDate) . ' s.d. ' . tanggal_indo($endDate);
            break;

        case 'month':
        default:
            $startDate = sprintf('%04d-%02d-01', $year, $month);
            $endDate = date('Y-m-t', strtotime($startDate));
            $label = bulan_indonesia($month) . ' ' . $year;
            break;
    }

    $type = (string) ($query['type'] ?? '');
    if (!in_array($type, ['pemasukan', 'pengeluaran'], true)) {
        $type = '';
    }

    $categoryId = (int) ($query['category_id'] ?? 0);
    if ($categoryId < 0) {
        $categoryId = 0;
    }

    $keyword = trim((string) ($query['q'] ?? ''));

    return [
        'mode'        => $mode,
        'year'        => $year,
        'month'       => $month,
        'quarter'     => $quarter,
        'semester'    => $semester,
        'start_date'  => $startDate,
        'end_date'    => $endDate,
        'label'       => $label,
        'type'        => $type,
        'category_id' => $categoryId,
        'q'           => $keyword,
    ];
}

function build_lpj_report(array $filter): array
{
    $pdo = get_db();

    $startDate = $filter['start_date'];
    $endDate = $filter['end_date'];
    $type = $filter['type'];
    $categoryId = (int) $filter['category_id'];
    $q = (string) $filter['q'];

    // Saldo awal periode dihitung dari saldo awal organisasi + mutasi sebelum start_date
    $isFilteredSubset = ($type !== '' || $categoryId > 0 || $q !== '');
    $openingBalance = ($type === '' && $q === '')
        ? get_balance_before($startDate, $categoryId > 0 ? $categoryId : null)
        : 0.0;

    $where = ['t.transaction_date BETWEEN :s AND :e'];
    $params = [':s' => $startDate, ':e' => $endDate];

    if ($type !== '') {
        $where[] = 't.type = :type';
        $params[':type'] = $type;
    }
    if ($categoryId > 0) {
        $where[] = 't.category_id = :cat';
        $params[':cat'] = $categoryId;
    }
    if ($q !== '') {
        $where[] = '(t.receipt_number LIKE :q1 OR t.title LIKE :q2 OR t.counterparty LIKE :q3)';
        $like = '%' . $q . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);

    $stmt = $pdo->prepare(
        "SELECT t.id, t.receipt_number, t.transaction_date, t.type, t.title, t.counterparty,
                t.payment_method, t.amount, t.notes, t.proof_path, t.category_id,
                c.name AS category_name, c.code AS category_code
         FROM transactions t
         INNER JOIN categories c ON c.id = t.category_id
         $whereSql
         ORDER BY t.transaction_date ASC, t.id ASC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $running = $openingBalance;
    $totalIn = 0.0;
    $totalOut = 0.0;
    $recapIn = [];
    $recapOut = [];

    foreach ($rows as &$row) {
        $amt = (float) $row['amount'];
        if ($row['type'] === 'pemasukan') {
            $running += $amt;
            $totalIn += $amt;
            $key = (int) $row['category_id'];
            if (!isset($recapIn[$key])) {
                $recapIn[$key] = ['code' => $row['category_code'], 'name' => $row['category_name'], 'count' => 0, 'total' => 0.0];
            }
            $recapIn[$key]['count']++;
            $recapIn[$key]['total'] += $amt;
        } else {
            $running -= $amt;
            $totalOut += $amt;
            $key = (int) $row['category_id'];
            if (!isset($recapOut[$key])) {
                $recapOut[$key] = ['code' => $row['category_code'], 'name' => $row['category_name'], 'count' => 0, 'total' => 0.0];
            }
            $recapOut[$key]['count']++;
            $recapOut[$key]['total'] += $amt;
        }
        $row['running_balance'] = $running;
    }
    unset($row);

    usort($recapIn, fn($a, $b) => $b['total'] <=> $a['total']);
    usort($recapOut, fn($a, $b) => $b['total'] <=> $a['total']);

    $surplusDefisit = $totalIn - $totalOut;
    $closingBalance = $openingBalance + $surplusDefisit;

    return [
        'filter'             => $filter,
        'is_filtered_subset' => $isFilteredSubset,
        'opening_balance'    => $openingBalance,
        'total_in'           => $totalIn,
        'total_out'          => $totalOut,
        'surplus_defisit'    => $surplusDefisit,
        'closing_balance'    => $closingBalance,
        'transactions'       => $rows,
        'recap_in'           => $recapIn,
        'recap_out'          => $recapOut,
    ];
}
