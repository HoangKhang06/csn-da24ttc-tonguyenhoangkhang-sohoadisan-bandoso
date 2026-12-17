<?php
declare(strict_types=1);

/**
 * Tự động nâng cấp bảng SU_KIEN_VAN_HOA nếu database cũ chưa có cột LoaiLich.
 */
function ensureEventSchema(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM SU_KIEN_VAN_HOA")->fetchAll(PDO::FETCH_ASSOC);
        $colMap = [];
        foreach ($cols as $col) {
            $colMap[$col['Field']] = $col;
        }

        if (isset($colMap['MaDiSan']) && strtoupper((string)$colMap['MaDiSan']['Null']) !== 'YES') {
            $pdo->exec("ALTER TABLE SU_KIEN_VAN_HOA MODIFY MaDiSan INT NULL");
        }
        if (!isset($colMap['LoaiLich'])) {
            $pdo->exec("ALTER TABLE SU_KIEN_VAN_HOA ADD COLUMN LoaiLich VARCHAR(20) NOT NULL DEFAULT 'duong_lich' AFTER NgayKetThuc");
        }
    } catch (Throwable $e) {
        // Bỏ qua nếu quyền ALTER bị giới hạn
    }
}

/**
 * Tạo DateTimeImmutable an toàn cho một năm mục tiêu từ chuỗi ngày YYYY-MM-DD (xử lý cả 29/02).
 */
function projectDateToYear(string $dateStr, int $targetYear): ?DateTimeImmutable {
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return null;
    }
    $month = (int)date('m', $ts);
    $day = (int)date('d', $ts);
    if (!checkdate($month, $day, $targetYear)) {
        $day = 28;
    }
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $targetYear, $month, $day));
}

/**
 * Tính toán ngày hiển thị theo thời gian thực ngoài đời:
 * - Sự kiện mặc định lặp lại mỗi năm: nếu năm lưu trong DB nhỏ hơn năm thực tế hiện tại,
 *   hệ thống tự động chuyển sang năm hiện tại và làm mới trạng thái.
 * - Nếu nhập sẵn lịch cho năm hiện tại (2026) hoặc các năm tiếp theo (2027, 2028...),
 *   hệ thống giữ nguyên năm tương ứng để tách riêng từng nhóm năm.
 */
function resolveEventSchedule(array $event, ?DateTimeImmutable $today = null): array {
    $today = $today ?? new DateTimeImmutable('today');
    $realCurrentYear = (int)$today->format('Y');
    $calType = ($event['LoaiLich'] ?? 'duong_lich') === 'am_lich' ? 'am_lich' : 'duong_lich';
    $calBadgeText = $calType === 'am_lich' ? 'Âm lịch' : 'Dương lịch';

    if (empty($event['NgayBatDau'])) {
        return [
            'status_text'    => 'Chưa công bố ngày',
            'badge_tone'     => 'secondary',
            'status_key'     => 'unscheduled',
            'date_label'     => 'Chưa cập nhật ngày',
            'calendar_type'  => $calType,
            'calendar_label' => $calBadgeText,
            'sort_date'      => '9999-12-31',
            'year'           => 0,
            'year_group'     => 'Chưa xác định năm',
        ];
    }

    try {
        $rawStart = new DateTimeImmutable($event['NgayBatDau']);
        $rawEnd = !empty($event['NgayKetThuc']) ? new DateTimeImmutable($event['NgayKetThuc']) : $rawStart;
        if ($rawEnd < $rawStart) {
            $rawEnd = $rawStart;
        }
    } catch (Throwable $e) {
        return [
            'status_text'    => 'Chưa xác định',
            'badge_tone'     => 'secondary',
            'status_key'     => 'unscheduled',
            'date_label'     => 'Chưa cập nhật ngày',
            'calendar_type'  => $calType,
            'calendar_label' => $calBadgeText,
            'sort_date'      => '9999-12-31',
            'year'           => 0,
            'year_group'     => 'Chưa xác định năm',
        ];
    }

    $storedStartYear = (int)$rawStart->format('Y');
    if ($storedStartYear < $realCurrentYear) {
        $start = projectDateToYear($rawStart->format('Y-m-d'), $realCurrentYear) ?? $rawStart;
        $yearSpan = (int)$rawEnd->format('Y') - $storedStartYear;
        $endYear = $realCurrentYear + max(0, $yearSpan);
        $end = projectDateToYear($rawEnd->format('Y-m-d'), $endYear) ?? $start;
        if ($end < $start) {
            $end = $start;
        }
    } else {
        $start = $rawStart;
        $end = $rawEnd;
    }

    $displayYear = (int)$start->format('Y');
    $dateLabel = $start->format('d/m/Y');
    if ($end > $start) {
        $dateLabel .= ' – ' . $end->format('d/m/Y');
    }

    if ($today < $start) {
        $statusText = 'Sắp diễn ra';
        $badgeTone = 'warning';
        $statusKey = 'upcoming';
    } elseif ($today <= $end) {
        $statusText = 'Đang diễn ra';
        $badgeTone = 'success';
        $statusKey = 'ongoing';
    } else {
        $statusText = 'Đã diễn ra';
        $badgeTone = 'dark';
        $statusKey = 'past';
    }

    return [
        'status_text'    => $statusText,
        'badge_tone'     => $badgeTone,
        'status_key'     => $statusKey,
        'date_label'     => $dateLabel,
        'calendar_type'  => $calType,
        'calendar_label' => $calBadgeText,
        'sort_date'      => $start->format('Y-m-d'),
        'year'           => $displayYear,
        'year_group'     => 'Năm ' . $displayYear,
    ];
}

/**
 * Sắp xếp danh sách sự kiện tăng dần theo thời gian và gom nhóm riêng theo từng năm.
 */
function sortAndGroupEventsByYear(array $events, ?DateTimeImmutable $today = null): array {
    $today = $today ?? new DateTimeImmutable('today');

    foreach ($events as &$ev) {
        $ev['_schedule'] = resolveEventSchedule($ev, $today);
    }
    unset($ev);

    usort($events, static function (array $a, array $b): int {
        $cmp = strcmp($a['_schedule']['sort_date'], $b['_schedule']['sort_date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return ((int)($a['MaSuKien'] ?? 0)) <=> ((int)($b['MaSuKien'] ?? 0));
    });

    $grouped = [];
    foreach ($events as $ev) {
        $yearKey = $ev['_schedule']['year'];
        if (!isset($grouped[$yearKey])) {
            $grouped[$yearKey] = [
                'year'  => $yearKey,
                'label' => $ev['_schedule']['year_group'],
                'items' => [],
            ];
        }
        $grouped[$yearKey]['items'][] = $ev;
    }

    uksort($grouped, static function (int $ya, int $yb): int {
        if ($ya === 0) return 1;
        if ($yb === 0) return -1;
        return $ya <=> $yb;
    });

    return [
        'sorted'  => $events,
        'grouped' => array_values($grouped),
    ];
}
