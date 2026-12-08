<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

final class ApiException extends RuntimeException
{
    public int $httpStatus;

    public function __construct(string $message, int $httpStatus = 400)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

function respond(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body(): array
{
    if (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'multipart/form-data') === 0) {
        return $_POST;
    }
    $decoded = json_decode(file_get_contents('php://input'), true);
    if (!is_array($decoded)) {
        throw new ApiException('Isi permintaan tidak valid.');
    }
    return $decoded;
}

function requireMethod(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        throw new ApiException('Metode permintaan tidak diizinkan.', 405);
    }
}

function requireUser(?string $role = null): array
{
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        throw new ApiException('Silakan masuk untuk melanjutkan.', 401);
    }
    if ($role !== null && $user['role'] !== $role) {
        throw new ApiException('Anda tidak memiliki izin untuk melakukan tindakan ini.', 403);
    }
    return $user;
}

function requireCsrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($expected) || $expected === '' || !is_string($token) || $token === '' || !hash_equals($expected, $token)) {
        throw new ApiException('Sesi Anda berakhir. Muat ulang halaman, lalu coba lagi.', 403);
    }
}

function fieldLabel(string $key): string
{
    $labels = [
        'location_name' => 'Nama lokasi',
        'type_name' => 'Nama jenis sampah',
        'description' => 'Keterangan',
        'address' => 'Alamat',
        'waste_volume' => 'volume sampah',
        'full_name' => 'Nama lengkap',
        'phone_number' => 'Nomor telepon',
        'report_description' => 'Keterangan laporan',
    ];
    return $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
}

function textValue(array $input, string $key, int $maxLength, bool $required = true): string
{
    $rawValue = $input[$key] ?? '';
    $label = fieldLabel($key);
    if (!is_string($rawValue) && !is_numeric($rawValue)) {
        throw new ApiException($label . ' harus berupa teks.');
    }
    $value = trim((string)$rawValue);
    if ($required && $value === '') {
        throw new ApiException($label . ' wajib diisi.');
    }
    $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    if ($length > $maxLength) {
        throw new ApiException($label . ' terlalu panjang.');
    }
    return $value;
}

function positiveNumber(array $input, string $key, float $maximum): float
{
    $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_FLOAT);
    if ($value === false || $value <= 0 || $value > $maximum) {
        throw new ApiException('Masukkan ' . fieldLabel($key) . ' yang valid.');
    }
    return (float)$value;
}

function saveUploadedImage(string $field, bool $required): ?string
{
    $file = $_FILES[$field] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new ApiException('Foto wajib diunggah.');
        }
        return null;
    }
    if (in_array($file['error'] ?? UPLOAD_ERR_NO_FILE, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new ApiException('Ukuran foto maksimal 5 MB.');
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new ApiException('Unggahan foto gagal. Silakan coba kembali.');
    }
    if (($file['size'] ?? 0) < 1 || $file['size'] > 5 * 1024 * 1024) {
        throw new ApiException('Ukuran foto maksimal 5 MB.');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) {
        throw new RuntimeException('Pemeriksaan tipe foto tidak tersedia.');
    }
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $imageInfo = @getimagesize($file['tmp_name']);
    if (
        !isset($extensions[$mime]) || !$imageInfo || ($imageInfo['mime'] ?? '') !== $mime
        || $imageInfo[0] > 10000 || $imageInfo[1] > 10000 || $imageInfo[0] * $imageInfo[1] > 40000000
    ) {
        throw new ApiException('Format foto harus JPG, PNG, atau WebP.');
    }

    $directory = __DIR__ . '/../uploads/waste';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan foto tidak dapat dibuat.');
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('Folder penyimpanan foto tidak dapat ditulisi.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Foto gagal disimpan.');
    }
    $path = 'uploads/waste/' . $filename;
    $GLOBALS['savedUploads'][] = $path;
    return $path;
}

function deleteUploadedFiles(array $paths): void
{
    foreach ($paths as $path) {
        if (is_string($path) && preg_match('#^uploads/waste/[a-f0-9]{32}\.(jpg|png|webp)$#', $path)) {
            $fullPath = __DIR__ . '/../' . $path;
            if (is_file($fullPath)) {
                unlink($fullPath);
            }
        }
    }
}

function badgeCatalog(): array
{
    return [
        'warga_peduli' => ['label' => 'Warga Peduli', 'points' => 10],
        'pejuang_kebersihan' => ['label' => 'Pejuang Kebersihan', 'points' => 50],
        'pahlawan_pangkalpinang' => ['label' => 'Pahlawan Pangkalpinang', 'points' => 100],
    ];
}

function awardPoints(PDO $pdo, int $userId, int $points): void
{
    $statement = $pdo->prepare('UPDATE users SET points = points + ? WHERE user_id = ?');
    $statement->execute([$points, $userId]);
    $statement = $pdo->prepare('SELECT points FROM users WHERE user_id = ?');
    $statement->execute([$userId]);
    $total = (int)$statement->fetchColumn();
    $insertBadge = $pdo->prepare('INSERT IGNORE INTO user_badges (user_id, badge_key) VALUES (?, ?)');
    foreach (badgeCatalog() as $key => $badge) {
        if ($total >= $badge['points']) {
            $insertBadge->execute([$userId, $key]);
        }
    }
}

function updateReportersForStatus(PDO $pdo, int $locationId, string $newStatus, string $oldStatus): void
{
    if ($newStatus === $oldStatus) {
        return;
    }
    $statement = $pdo->prepare(
        'SELECT report_id, user_id, completion_bonus_awarded, report_status
         FROM waste_reports WHERE location_id = ? FOR UPDATE'
    );
    $statement->execute([$locationId]);
    $reports = $statement->fetchAll();
    $notification = $pdo->prepare(
        'INSERT INTO notifications (user_id, report_id, status, message) VALUES (?, ?, ?, ?)'
    );
    foreach ($reports as $report) {
        $statusLabel = [
            'belum_ditangani' => 'Belum Ditangani',
            'proses' => 'Sedang Ditangani',
            'selesai' => 'Selesai',
        ][$newStatus] ?? $newStatus;
        $notification->execute([
            (int)$report['user_id'],
            (int)$report['report_id'],
            $newStatus,
            'Status penanganan laporan Anda berubah menjadi ' . $statusLabel . '.',
        ]);
        if ($newStatus === 'selesai' && $report['report_status'] !== 'ditolak' && !(int)$report['completion_bonus_awarded']) {
            $bonus = $pdo->prepare(
                'UPDATE waste_reports SET completion_bonus_awarded = 1
                 WHERE report_id = ? AND completion_bonus_awarded = 0'
            );
            $bonus->execute([(int)$report['report_id']]);
            if ($bonus->rowCount() === 1) {
                awardPoints($pdo, (int)$report['user_id'], 20);
            }
        }
    }
}

function coordinates(array $input): array
{
    $lat = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($lat === false || $lng === false || $lat < -2.35 || $lat > -1.95 || $lng < 105.9 || $lng > 106.3) {
        throw new ApiException('Pilih titik lokasi yang valid di wilayah Pangkalpinang.');
    }
    return [(float)$lat, (float)$lng];
}

function statusValue(string $status): bool
{
    return in_array($status, ['belum_ditangani', 'proses', 'selesai'], true);
}

function mapData(PDO $pdo): array
{
    $conditions = [];
    $params = [];
    $status = trim((string)($_GET['status'] ?? ''));
    $typeId = filter_var($_GET['type_id'] ?? null, FILTER_VALIDATE_INT);
    if ($status !== '' && statusValue($status)) {
        $conditions[] = 'wl.status = :status';
        $params['status'] = $status;
    }
    if ($typeId !== false && $typeId !== null && $typeId > 0) {
        $conditions[] = 'wl.type_id = :type_id';
        $params['type_id'] = $typeId;
    }

    $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    $sort = (string)($_GET['sort'] ?? '') === 'confirmations'
        ? 'confirmation_count DESC, wl.created_at DESC'
        : 'wl.created_at DESC';
    $statement = $pdo->prepare(
        "SELECT wl.location_id, wl.type_id, wl.location_name, wl.address, wl.waste_volume,
                wl.status, ST_X(wl.location) AS longitude, ST_Y(wl.location) AS latitude,
                wt.type_name, wl.created_at, wl.before_photo, wl.after_photo,
                wr.report_id,
                (SELECT COUNT(*) FROM report_confirmations rc WHERE rc.report_id = wr.report_id) AS confirmation_count,
                CASE WHEN EXISTS (
                    SELECT 1 FROM report_confirmations rc
                    WHERE rc.report_id = wr.report_id AND rc.user_id = " . (int)($_SESSION['user']['user_id'] ?? 0) . "
                ) THEN 1 ELSE 0 END AS confirmed_by_me,
                CASE WHEN wt.type_name IN ('Hazardous (B3)', 'Berbahaya (B3)')
                    OR (wl.status = 'belum_ditangani' AND TIMESTAMPDIFF(HOUR, wl.created_at, NOW()) >= 72)
                    THEN 1 ELSE 0 END AS urgent
         FROM waste_locations wl
         JOIN waste_types wt ON wt.type_id = wl.type_id
         LEFT JOIN waste_reports wr ON wr.report_id = (
            SELECT MIN(report_id) FROM waste_reports WHERE location_id = wl.location_id
         )
         {$where}
         ORDER BY {$sort}"
    );
    $statement->execute($params);
    $counts = $pdo->query(
        "SELECT status, COUNT(*) AS total FROM waste_locations GROUP BY status"
    )->fetchAll();
    $stats = ['total' => 0, 'belum_ditangani' => 0, 'proses' => 0, 'selesai' => 0];
    foreach ($counts as $row) {
        $stats[$row['status']] = (int)$row['total'];
        $stats['total'] += (int)$row['total'];
    }
    return [
        'points' => $statement->fetchAll(),
        'stats' => $stats,
        'types' => $pdo->query('SELECT type_id, type_name FROM waste_types ORDER BY type_name')->fetchAll(),
    ];
}

function userProfile(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare('SELECT points FROM users WHERE user_id = ?');
    $statement->execute([$userId]);
    $points = (int)$statement->fetchColumn();
    $statement = $pdo->prepare('SELECT badge_key FROM user_badges WHERE user_id = ? ORDER BY awarded_at');
    $statement->execute([$userId]);
    return ['points' => $points, 'badges' => $statement->fetchAll(PDO::FETCH_COLUMN)];
}

function reportRows(PDO $pdo, bool $officerOnly = false): array
{
    $conditions = [];
    $params = [];
    if ($officerOnly) {
        $conditions[] = "wl.status IN ('belum_ditangani', 'proses')";
    }
    $status = trim((string)($_GET['status'] ?? ''));
    if ($status !== '' && statusValue($status)) {
        $conditions[] = 'wl.status = ?';
        $params[] = $status;
    }
    $typeId = filter_var($_GET['type_id'] ?? null, FILTER_VALIDATE_INT);
    if ($typeId !== false && $typeId !== null && $typeId > 0) {
        $conditions[] = 'wl.type_id = ?';
        $params[] = $typeId;
    }
    $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    $statement = $pdo->prepare(
        "SELECT wr.report_id, wr.report_date, wr.report_description, wr.report_status,
                wl.location_id, wl.location_name, wl.address, wl.waste_volume, wl.status,
                wl.before_photo, wl.after_photo, wt.type_name,
                ST_X(wl.location) AS longitude, ST_Y(wl.location) AS latitude,
                (SELECT COUNT(*) FROM report_confirmations rc WHERE rc.report_id = wr.report_id) AS confirmation_count,
                CASE WHEN wt.type_name IN ('Hazardous (B3)', 'Berbahaya (B3)')
                    OR (wl.status = 'belum_ditangani' AND TIMESTAMPDIFF(HOUR, wl.created_at, NOW()) >= 72)
                    THEN 1 ELSE 0 END AS urgent
         FROM waste_reports wr
         JOIN waste_locations wl ON wl.location_id = wr.location_id
         JOIN waste_types wt ON wt.type_id = wl.type_id
         {$where}
         ORDER BY wr.report_date DESC"
    );
    $statement->execute($params);
    return $statement->fetchAll();
}

function leaderboard(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT u.user_id, u.full_name, u.points,
                GROUP_CONCAT(ub.badge_key ORDER BY ub.badge_key SEPARATOR ',') AS badge_keys
         FROM users u
         LEFT JOIN user_badges ub ON ub.user_id = u.user_id
         WHERE u.role = 'masyarakat'
         GROUP BY u.user_id, u.full_name, u.points
         ORDER BY u.points DESC, u.full_name ASC
         LIMIT 10"
    )->fetchAll();
    foreach ($rows as &$row) {
        $row['badge_keys'] = $row['badge_keys'] ? explode(',', $row['badge_keys']) : [];
    }
    unset($row);
    return $rows;
}

function notificationStatusLabel(string $status): string
{
    return [
        'belum_ditangani' => 'Belum Ditangani',
        'proses' => 'Sedang Ditangani',
        'selesai' => 'Selesai',
        'diverifikasi' => 'Terverifikasi',
        'ditolak' => 'Ditolak',
    ][$status] ?? $status;
}

function csvText(string $value): string
{
    return preg_match('/^[\t\r ]*[=+\-@]/', $value) ? "'" . $value : $value;
}

function createVerificationNotification(PDO $pdo, int $reportId, int $userId, string $status): void
{
    $statement = $pdo->prepare(
        'INSERT INTO notifications (user_id, report_id, status, message) VALUES (?, ?, ?, ?)'
    );
    $statement->execute([
        $userId,
        $reportId,
        $status,
        'Laporan Anda telah ' . ($status === 'diverifikasi' ? 'diverifikasi' : 'ditolak') . '.',
    ]);
}

function exportReports(PDO $pdo, bool $officerOnly, bool $asCsv): void
{
    $rows = reportRows($pdo, $officerOnly);
    $headers = ['ID Laporan', 'Tanggal', 'Nama Lokasi', 'Alamat', 'Lintang', 'Bujur', 'Jenis Sampah', 'Status', 'Konfirmasi', 'Prioritas'];
    if ($asCsv) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="titikbersih-laporan.csv"');
        header('Cache-Control: no-store');
        $output = fopen('php://output', 'wb');
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, $headers);
        foreach ($rows as $row) {
            fputcsv($output, [
                $row['report_id'],
                $row['report_date'],
                csvText($row['location_name']),
                csvText($row['address']),
                $row['latitude'],
                $row['longitude'],
                csvText($row['type_name']),
                notificationStatusLabel($row['status']),
                $row['confirmation_count'],
                (int)$row['urgent'] === 1 ? 'Mendesak' : 'Normal',
            ]);
        }
        fclose($output);
        exit;
    }

    $escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>Laporan TitikBersih</title>';
    echo '<style>body{font:12px Arial,sans-serif;color:#17231f;margin:24px}h1{font-size:20px}p{color:#52635a}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cbd5cf;padding:7px;text-align:left}th{background:#edf5ef}@media print{button{display:none}body{margin:0}}</style>';
    echo '<h1>Laporan TitikBersih</h1><p>Data dibuat ' . $escape(date('d/m/Y H:i')) . ' · Pangkalpinang</p><button onclick="window.print()">Cetak / Simpan PDF</button><table><thead><tr>';
    foreach ($headers as $headerLabel) {
        echo '<th>' . $escape($headerLabel) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $values = [
            $row['report_id'], $row['report_date'], $row['location_name'], $row['address'],
            $row['latitude'], $row['longitude'], $row['type_name'],
            notificationStatusLabel($row['status']), $row['confirmation_count'],
            (int)$row['urgent'] === 1 ? 'Mendesak' : 'Normal',
        ];
        echo '<tr>';
        foreach ($values as $value) {
            echo '<td>' . $escape($value) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></html>';
    exit;
}

function adminOverview(PDO $pdo): array
{
    $stats = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM waste_reports) AS reports,
            (SELECT COUNT(*) FROM waste_locations) AS total,
            (SELECT COUNT(*) FROM waste_locations WHERE status = 'belum_ditangani') AS unhandled,
            (SELECT COUNT(*) FROM waste_locations WHERE status = 'proses') AS in_progress,
            (SELECT COUNT(*) FROM waste_locations WHERE status = 'selesai') AS completed,
            (SELECT COUNT(*) FROM collection_records) AS collections"
    )->fetch();
    $conditions = [];
    $params = [];
    $status = trim((string)($_GET['status'] ?? ''));
    if ($status !== '' && statusValue($status)) {
        $conditions[] = 'wl.status = ?';
        $params[] = $status;
    }
    $typeId = filter_var($_GET['type_id'] ?? null, FILTER_VALIDATE_INT);
    if ($typeId !== false && $typeId !== null && $typeId > 0) {
        $conditions[] = 'wl.type_id = ?';
        $params[] = $typeId;
    }
    $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    $reportQuery = $pdo->prepare(
        "SELECT wr.report_id, wr.report_description, wr.report_date, wr.report_status,
                u.full_name, u.phone_number,
                wl.location_id, wl.location_name, wl.address, wl.status, wl.before_photo, wl.after_photo, wt.type_name,
                (SELECT COUNT(*) FROM report_confirmations rc WHERE rc.report_id = wr.report_id) AS confirmation_count,
                CASE WHEN wt.type_name IN ('Hazardous (B3)', 'Berbahaya (B3)')
                    OR (wl.status = 'belum_ditangani' AND TIMESTAMPDIFF(HOUR, wl.created_at, NOW()) >= 72)
                    THEN 1 ELSE 0 END AS urgent
         FROM waste_reports wr
         JOIN users u ON u.user_id = wr.user_id
         JOIN waste_locations wl ON wl.location_id = wr.location_id
         JOIN waste_types wt ON wt.type_id = wl.type_id
         {$where}
         ORDER BY wr.report_date DESC LIMIT 100"
    );
    $reportQuery->execute($params);
    $reports = $reportQuery->fetchAll();
    return ['stats' => $stats, 'reports' => $reports];
}

function adminData(PDO $pdo): array
{
    $users = $pdo->query(
        'SELECT user_id, full_name, phone_number, role, created_at FROM users ORDER BY full_name'
    )->fetchAll();
    $types = $pdo->query('SELECT type_id, type_name, description FROM waste_types ORDER BY type_name')->fetchAll();
    $locations = $pdo->query(
        "SELECT location_id, type_id, location_name, address, waste_volume, status,
                ST_X(location) AS longitude, ST_Y(location) AS latitude
         FROM waste_locations ORDER BY created_at DESC"
    )->fetchAll();
    return ['users' => $users, 'types' => $types, 'locations' => $locations];
}

function saveAdminRecord(PDO $pdo, array $input): array
{
    $entity = (string)($input['entity'] ?? '');
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
    $id = $id === false ? null : $id;

    if ($entity === 'type') {
        $name = textValue($input, 'type_name', 100);
        $description = textValue($input, 'description', 10000, false);
        if ($id) {
            $statement = $pdo->prepare('UPDATE waste_types SET type_name = ?, description = ? WHERE type_id = ?');
            $statement->execute([$name, $description, $id]);
        } else {
            $statement = $pdo->prepare('INSERT INTO waste_types (type_name, description) VALUES (?, ?)');
            $statement->execute([$name, $description]);
        }
    } elseif ($entity === 'location') {
        $name = textValue($input, 'location_name', 100);
        $address = textValue($input, 'address', 2000);
        $volume = positiveNumber($input, 'waste_volume', 1000000);
        [$lat, $lng] = coordinates($input);
        $typeId = filter_var($input['type_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($input['status'] ?? '');
        if ($typeId === false || $typeId < 1 || !statusValue($status)) {
            throw new ApiException('Pilih jenis sampah dan status yang valid.');
        }
        $pdo->beginTransaction();
        $oldStatus = 'belum_ditangani';
        $oldAfterPhoto = null;
        if ($id) {
            $lock = $pdo->prepare('SELECT status, after_photo FROM waste_locations WHERE location_id = ? FOR UPDATE');
            $lock->execute([$id]);
            $existing = $lock->fetch();
            if (!$existing) {
                throw new ApiException('Titik sampah tidak ditemukan.', 404);
            }
            $oldStatus = $existing['status'];
            $oldAfterPhoto = $existing['after_photo'];
        }
        $afterPhoto = saveUploadedImage('after_photo', $status === 'selesai' && $oldStatus !== 'selesai');
        if ($id) {
            $statement = $pdo->prepare(
                'UPDATE waste_locations SET type_id = ?, location_name = ?, address = ?, waste_volume = ?, status = ?,
                 location = ST_GeomFromText(?), after_photo = COALESCE(?, after_photo) WHERE location_id = ?'
            );
            $statement->execute([$typeId, $name, $address, $volume, $status, "POINT({$lng} {$lat})", $afterPhoto, $id]);
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO waste_locations (type_id, location_name, address, waste_volume, status, location, after_photo)
                 VALUES (?, ?, ?, ?, ?, ST_GeomFromText(?), ?)'
            );
            $statement->execute([$typeId, $name, $address, $volume, $status, "POINT({$lng} {$lat})", $afterPhoto]);
        }
        $locationId = $id ? (int)$id : (int)$pdo->lastInsertId();
        updateReportersForStatus($pdo, $locationId, $status, $oldStatus);
        $pdo->commit();
        if ($afterPhoto && $oldAfterPhoto) {
            deleteUploadedFiles([$oldAfterPhoto]);
        }
        return ['message' => 'Data berhasil disimpan.'];
    } elseif ($entity === 'user') {
        $name = textValue($input, 'full_name', 100);
        $phone = textValue($input, 'phone_number', 20);
        $role = (string)($input['role'] ?? '');
        $password = (string)($input['password'] ?? '');
        if (!preg_match('/^[0-9+() -]{7,20}$/', $phone) || !in_array($role, ['masyarakat', 'petugas', 'admin'], true)) {
            throw new ApiException('Masukkan nomor telepon dan peran yang valid.');
        }
        if ($id) {
            if ($password !== '') {
                if (strlen($password) < 8) {
                    throw new ApiException('Kata sandi harus terdiri dari minimal 8 karakter.');
                }
                $statement = $pdo->prepare(
                    'UPDATE users SET full_name = ?, phone_number = ?, role = ?, password = ? WHERE user_id = ?'
                );
                $statement->execute([$name, $phone, $role, password_hash($password, PASSWORD_DEFAULT), $id]);
            } else {
                $statement = $pdo->prepare(
                    'UPDATE users SET full_name = ?, phone_number = ?, role = ? WHERE user_id = ?'
                );
                $statement->execute([$name, $phone, $role, $id]);
            }
        } else {
            if (strlen($password) < 8) {
                throw new ApiException('Kata sandi harus terdiri dari minimal 8 karakter.');
            }
            $statement = $pdo->prepare(
                'INSERT INTO users (full_name, phone_number, role, password) VALUES (?, ?, ?, ?)'
            );
            $statement->execute([$name, $phone, $role, password_hash($password, PASSWORD_DEFAULT)]);
        }
    } else {
        throw new ApiException('Jenis data admin tidak dikenal.');
    }
    return ['message' => 'Data berhasil disimpan.'];
}

function deleteAdminRecord(PDO $pdo, array $input): array
{
    $entity = (string)($input['entity'] ?? '');
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        throw new ApiException('Pilih data yang valid.');
    }
    $tables = [
        'type' => ['waste_types', 'type_id'],
        'location' => ['waste_locations', 'location_id'],
        'user' => ['users', 'user_id'],
    ];
    if (!isset($tables[$entity])) {
        throw new ApiException('Jenis data admin tidak dikenal.');
    }
    [$table, $key] = $tables[$entity];
    $statement = $pdo->prepare("DELETE FROM {$table} WHERE {$key} = ?");
    $statement->execute([$id]);
    if ($statement->rowCount() === 0) {
        throw new ApiException('Data tidak ditemukan.', 404);
    }
    return ['message' => 'Data berhasil dihapus.'];
}

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();

$savedUploads = [];
try {
    $action = (string)($_GET['action'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if ($action === 'map') {
            respond(mapData(db()));
        }
        if ($action === 'session') {
            if (!isset($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
            $user = $_SESSION['user'] ?? null;
            if ($user) {
                $user['profile'] = userProfile(db(), (int)$user['user_id']);
            }
            respond(['user' => $user, 'csrf_token' => $_SESSION['csrf_token']]);
        }
        if ($action === 'leaderboard') {
            respond(['leaders' => leaderboard(db())]);
        }
        if ($action === 'notifications') {
            $user = requireUser();
            $statement = db()->prepare(
                'SELECT notification_id, report_id, status, message, is_read, created_at
                 FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 30'
            );
            $statement->execute([$user['user_id']]);
            $notifications = $statement->fetchAll();
            $unread = 0;
            foreach ($notifications as $notification) {
                if (!(int)$notification['is_read']) {
                    $unread++;
                }
            }
            $count = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
            $count->execute([$user['user_id']]);
            $unread = (int)$count->fetchColumn();
            respond(['notifications' => $notifications, 'unread_count' => $unread]);
        }
        if ($action === 'export_csv' || $action === 'export_pdf') {
            $user = requireUser();
            if (!in_array($user['role'], ['admin', 'petugas'], true)) {
                throw new ApiException('Anda tidak memiliki izin untuk mengekspor data.', 403);
            }
            exportReports(db(), $user['role'] === 'petugas', $action === 'export_csv');
        }
        if ($action === 'history') {
            $user = requireUser('masyarakat');
            $statement = db()->prepare(
                "SELECT wr.report_id, wr.report_description, wr.report_date, wr.report_status,
                        wl.location_name, wl.address, wl.status, wl.waste_volume, wl.before_photo, wl.after_photo,
                        wl.location_id, wt.type_name,
                        ST_X(wl.location) AS longitude, ST_Y(wl.location) AS latitude,
                        (SELECT COUNT(*) FROM report_confirmations rc WHERE rc.report_id = wr.report_id) AS confirmation_count,
                        CASE WHEN wt.type_name IN ('Hazardous (B3)', 'Berbahaya (B3)')
                            OR (wl.status = 'belum_ditangani' AND TIMESTAMPDIFF(HOUR, wl.created_at, NOW()) >= 72)
                            THEN 1 ELSE 0 END AS urgent
                 FROM waste_reports wr
                 JOIN waste_locations wl ON wl.location_id = wr.location_id
                 JOIN waste_types wt ON wt.type_id = wl.type_id
                 WHERE wr.user_id = ? ORDER BY wr.report_date DESC"
            );
            $statement->execute([$user['user_id']]);
            respond(['reports' => $statement->fetchAll()]);
        }
        if ($action === 'report_detail') {
            $user = requireUser();
            $reportId = filter_var($_GET['report_id'] ?? null, FILTER_VALIDATE_INT);
            if ($reportId === false || $reportId < 1) {
                throw new ApiException('Pilih laporan yang valid.');
            }
            $conditions = 'wr.report_id = ?';
            $params = [$reportId];
            if ($user['role'] === 'masyarakat') {
                $conditions .= ' AND wr.user_id = ?';
                $params[] = $user['user_id'];
            }
            $statement = db()->prepare(
                "SELECT wr.report_id, wr.report_description, wr.report_date, wr.report_status,
                        wl.location_id, wl.location_name, wl.address, wl.waste_volume, wl.status,
                        wl.before_photo, wl.after_photo, wl.created_at,
                        wt.type_name, ST_X(wl.location) AS longitude, ST_Y(wl.location) AS latitude,
                        (SELECT COUNT(*) FROM report_confirmations rc WHERE rc.report_id = wr.report_id) AS confirmation_count,
                        CASE WHEN EXISTS (
                            SELECT 1 FROM report_confirmations rc
                            WHERE rc.report_id = wr.report_id AND rc.user_id = " . (int)$user['user_id'] . "
                        ) THEN 1 ELSE 0 END AS confirmed_by_me,
                        CASE WHEN wt.type_name IN ('Hazardous (B3)', 'Berbahaya (B3)')
                            OR (wl.status = 'belum_ditangani' AND TIMESTAMPDIFF(HOUR, wl.created_at, NOW()) >= 72)
                            THEN 1 ELSE 0 END AS urgent
                 FROM waste_reports wr
                 JOIN waste_locations wl ON wl.location_id = wr.location_id
                 JOIN waste_types wt ON wt.type_id = wl.type_id
                 WHERE {$conditions}"
            );
            $statement->execute($params);
            $report = $statement->fetch();
            if (!$report) {
                throw new ApiException('Laporan tidak ditemukan.', 404);
            }
            respond(['report' => $report]);
        }
        if ($action === 'officer_tasks') {
            requireUser('petugas');
            $conditions = ["wl.status IN ('belum_ditangani', 'proses')"];
            $params = [];
            $status = trim((string)($_GET['status'] ?? ''));
            if ($status !== '' && in_array($status, ['belum_ditangani', 'proses'], true)) {
                $conditions[] = 'wl.status = ?';
                $params[] = $status;
            }
            $typeId = filter_var($_GET['type_id'] ?? null, FILTER_VALIDATE_INT);
            if ($typeId !== false && $typeId !== null && $typeId > 0) {
                $conditions[] = 'wl.type_id = ?';
                $params[] = $typeId;
            }
            $taskQuery = db()->prepare(
                "SELECT wl.location_id, wl.location_name, wl.address, wl.waste_volume, wl.status,
                        ST_X(wl.location) AS longitude, ST_Y(wl.location) AS latitude,
                        wt.type_name, wl.created_at, wl.before_photo, wl.after_photo,
                        (SELECT MIN(report_id) FROM waste_reports WHERE location_id = wl.location_id) AS report_id,
                        CASE WHEN wt.type_name IN ('Hazardous (B3)', 'Berbahaya (B3)')
                            OR (wl.status = 'belum_ditangani' AND TIMESTAMPDIFF(HOUR, wl.created_at, NOW()) >= 72)
                            THEN 1 ELSE 0 END AS urgent
                 FROM waste_locations wl JOIN waste_types wt ON wt.type_id = wl.type_id
                 WHERE " . implode(' AND ', $conditions) . " ORDER BY wl.created_at"
            );
            $taskQuery->execute($params);
            $tasks = $taskQuery->fetchAll();
            respond(['tasks' => $tasks, 'types' => db()->query('SELECT type_id, type_name FROM waste_types ORDER BY type_name')->fetchAll()]);
        }
        if ($action === 'admin_overview') {
            requireUser('admin');
            respond(adminOverview(db()));
        }
        if ($action === 'admin_data') {
            requireUser('admin');
            respond(adminData(db()));
        }
        throw new ApiException('Tindakan tidak dikenal.', 404);
    }

    requireMethod('POST');
    requireCsrf();
    $input = body();
    $pdo = db();
    if ($action === 'login') {
        $phone = textValue($input, 'phone_number', 20);
        $password = (string)($input['password'] ?? '');
        $statement = $pdo->prepare(
            'SELECT user_id, full_name, phone_number, role, password FROM users WHERE phone_number = ?'
        );
        $statement->execute([$phone]);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, $user['password'])) {
            throw new ApiException('Nomor telepon atau kata sandi salah.', 401);
        }
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'user_id' => (int)$user['user_id'],
            'full_name' => $user['full_name'],
            'phone_number' => $user['phone_number'],
            'role' => $user['role'],
        ];
        $_SESSION['user']['profile'] = userProfile($pdo, (int)$user['user_id']);
        respond(['user' => $_SESSION['user']]);
    }
    if ($action === 'logout') {
        unset($_SESSION['user']);
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        respond(['message' => 'Anda telah keluar.', 'csrf_token' => $_SESSION['csrf_token']]);
    }

    if ($action === 'submit_report') {
        $user = requireUser('masyarakat');
        $name = textValue($input, 'location_name', 100);
        $address = textValue($input, 'address', 2000);
        $description = textValue($input, 'report_description', 10000);
        $volume = positiveNumber($input, 'waste_volume', 1000000);
        $typeId = filter_var($input['type_id'] ?? null, FILTER_VALIDATE_INT);
        if ($typeId === false || $typeId < 1) {
            throw new ApiException('Pilih jenis sampah yang valid.');
        }
        [$lat, $lng] = coordinates($input);
        $typeCheck = $pdo->prepare('SELECT type_id FROM waste_types WHERE type_id = ?');
        $typeCheck->execute([$typeId]);
        if (!$typeCheck->fetch()) {
            throw new ApiException('Jenis sampah tidak ditemukan.', 404);
        }
        $beforePhoto = saveUploadedImage('before_photo', true);
        $pdo->beginTransaction();
        $statement = $pdo->prepare(
            "INSERT INTO waste_locations (type_id, location_name, address, waste_volume, status, location, before_photo)
             VALUES (?, ?, ?, ?, 'belum_ditangani', ST_GeomFromText(?), ?)"
        );
        $statement->execute([$typeId, $name, $address, $volume, "POINT({$lng} {$lat})", $beforePhoto]);
        $locationId = (int)$pdo->lastInsertId();
        $statement = $pdo->prepare(
            "INSERT INTO waste_reports (user_id, location_id, report_description, report_status)
             VALUES (?, ?, ?, 'menunggu')"
        );
        $statement->execute([$user['user_id'], $locationId, $description]);
        $reportId = (int)$pdo->lastInsertId();
        $pdo->commit();
        respond([
            'message' => 'Laporan Anda berhasil dikirim.',
            'location_id' => $locationId,
            'report_id' => $reportId,
            'profile' => userProfile($pdo, (int)$user['user_id']),
        ], 201);
    }

    if ($action === 'collection_update') {
        $user = requireUser('petugas');
        $locationId = filter_var($input['location_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($input['status'] ?? '');
        if ($locationId === false || $locationId < 1 || !in_array($status, ['proses', 'selesai'], true)) {
            throw new ApiException('Pilih tugas dan status penanganan yang valid.');
        }
        $notes = textValue($input, 'description', 5000, false);
        $collectionDate = trim((string)($input['collection_date'] ?? ''));
        $date = DateTime::createFromFormat('Y-m-d\TH:i', $collectionDate);
        if (!$date) {
            throw new ApiException('Pilih tanggal dan waktu penanganan yang valid.');
        }
        $pdo->beginTransaction();
        $lock = $pdo->prepare("SELECT status FROM waste_locations WHERE location_id = ? FOR UPDATE");
        $lock->execute([$locationId]);
        $lockedLocation = $lock->fetch();
        if (!$lockedLocation) {
            $pdo->rollBack();
            throw new ApiException('Titik sampah tidak ditemukan.', 404);
        }
        if (!in_array($lockedLocation['status'], ['belum_ditangani', 'proses'], true)) {
            $pdo->rollBack();
            throw new ApiException('Titik sampah ini sudah selesai ditangani.', 409);
        }
        $afterPhoto = saveUploadedImage('after_photo', $status === 'selesai' && $lockedLocation['status'] !== 'selesai');
        $statement = $pdo->prepare(
            'INSERT INTO collection_records (location_id, user_id, collection_date, description, status)
             VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([$locationId, $user['user_id'], $date->format('Y-m-d H:i:s'), $notes, $status]);
        $statement = $pdo->prepare('UPDATE waste_locations SET status = ?, after_photo = COALESCE(?, after_photo) WHERE location_id = ?');
        $statement->execute([$status, $afterPhoto, $locationId]);
        updateReportersForStatus($pdo, $locationId, $status, $lockedLocation['status']);
        $pdo->commit();
        respond(['message' => 'Pembaruan penanganan berhasil disimpan.']);
    }

    if ($action === 'verify_report') {
        requireUser('admin');
        $reportId = filter_var($input['report_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($input['report_status'] ?? '');
        if ($reportId === false || $reportId < 1 || !in_array($status, ['diverifikasi', 'ditolak'], true)) {
            throw new ApiException('Pilih laporan dan status verifikasi yang valid.');
        }
        $pdo->beginTransaction();
        $check = $pdo->prepare(
            'SELECT user_id, report_status, submission_points_awarded FROM waste_reports WHERE report_id = ? FOR UPDATE'
        );
        $check->execute([$reportId]);
        $report = $check->fetch();
        if (!$report) {
            throw new ApiException('Laporan tidak ditemukan.', 404);
        }
        if ($report['report_status'] !== $status) {
            $pointsAwarded = $status === 'diverifikasi' ? 1 : (int)$report['submission_points_awarded'];
            $statement = $pdo->prepare(
                'UPDATE waste_reports SET report_status = ?, submission_points_awarded = ? WHERE report_id = ?'
            );
            $statement->execute([$status, $pointsAwarded, $reportId]);
            createVerificationNotification($pdo, $reportId, (int)$report['user_id'], $status);
            if ($status === 'diverifikasi' && !(int)$report['submission_points_awarded']) {
                awardPoints($pdo, (int)$report['user_id'], 10);
            }
        }
        $pdo->commit();
        respond(['message' => 'Status verifikasi laporan berhasil diperbarui.']);
    }

    if ($action === 'confirm_report') {
        $user = requireUser();
        $reportId = filter_var($input['report_id'] ?? null, FILTER_VALIDATE_INT);
        if ($reportId === false || $reportId < 1) {
            throw new ApiException('Pilih laporan yang valid.');
        }
        $pdo->beginTransaction();
        $report = $pdo->prepare('SELECT report_id FROM waste_reports WHERE report_id = ? FOR UPDATE');
        $report->execute([$reportId]);
        if (!$report->fetch()) {
            throw new ApiException('Laporan tidak ditemukan.', 404);
        }
        $vote = $pdo->prepare('INSERT IGNORE INTO report_confirmations (report_id, user_id) VALUES (?, ?)');
        $vote->execute([$reportId, $user['user_id']]);
        if ($vote->rowCount() !== 1) {
            throw new ApiException('Anda sudah mengonfirmasi laporan ini.', 409);
        }
        awardPoints($pdo, (int)$user['user_id'], 2);
        $count = $pdo->prepare('SELECT COUNT(*) FROM report_confirmations WHERE report_id = ?');
        $count->execute([$reportId]);
        $confirmationCount = (int)$count->fetchColumn();
        $pdo->commit();
        respond([
            'message' => 'Terima kasih atas konfirmasi Anda.',
            'confirmation_count' => $confirmationCount,
            'profile' => userProfile($pdo, (int)$user['user_id']),
        ]);
    }

    if ($action === 'notification_read') {
        $user = requireUser();
        $notificationId = filter_var($input['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if ($notificationId === false || $notificationId < 1) {
            throw new ApiException('Pilih notifikasi yang valid.');
        }
        $statement = $pdo->prepare(
            'UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?'
        );
        $statement->execute([$notificationId, $user['user_id']]);
        $lookup = $pdo->prepare(
            'SELECT report_id FROM notifications WHERE notification_id = ? AND user_id = ?'
        );
        $lookup->execute([$notificationId, $user['user_id']]);
        $reportId = $lookup->fetchColumn();
        if ($reportId === false) {
            throw new ApiException('Notifikasi tidak ditemukan.', 404);
        }
        respond([
            'report_id' => (int)$reportId,
            'profile' => userProfile($pdo, (int)$user['user_id']),
        ]);
    }

    if ($action === 'admin_save') {
        requireUser('admin');
        respond(saveAdminRecord($pdo, $input));
    }
    if ($action === 'admin_delete') {
        requireUser('admin');
        respond(deleteAdminRecord($pdo, $input));
    }
    throw new ApiException('Tindakan tidak dikenal.', 404);
} catch (ApiException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    deleteUploadedFiles($savedUploads);
    respond(['error' => $exception->getMessage()], $exception->httpStatus);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    deleteUploadedFiles($savedUploads);
    error_log('TitikBersih API database error: ' . $exception->getMessage());
    respond(['error' => 'Permintaan tidak dapat diproses. Periksa kemungkinan data duplikat atau keterkaitan dengan data lain.'], 409);
} catch (RuntimeException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    deleteUploadedFiles($savedUploads);
    error_log('TitikBersih API configuration error: ' . $exception->getMessage());
    respond(['error' => $exception->getMessage()], 503);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    deleteUploadedFiles($savedUploads);
    error_log('TitikBersih API error: ' . $exception->getMessage());
    respond(['error' => 'Terjadi kesalahan. Silakan coba lagi.'], 500);
}
