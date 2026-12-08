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
    $statement = $pdo->prepare(
        "SELECT wl.location_id, wl.type_id, wl.location_name, wl.address, wl.waste_volume,
                wl.status, ST_X(wl.location) AS longitude, ST_Y(wl.location) AS latitude,
                wt.type_name, wl.created_at
         FROM waste_locations wl
         JOIN waste_types wt ON wt.type_id = wl.type_id
         {$where}
         ORDER BY wl.created_at DESC"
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
    $reports = $pdo->query(
        "SELECT wr.report_id, wr.report_description, wr.report_date, wr.report_status,
                u.full_name, u.phone_number,
                wl.location_id, wl.location_name, wl.address, wt.type_name
         FROM waste_reports wr
         JOIN users u ON u.user_id = wr.user_id
         JOIN waste_locations wl ON wl.location_id = wr.location_id
         JOIN waste_types wt ON wt.type_id = wl.type_id
         ORDER BY wr.report_date DESC LIMIT 100"
    )->fetchAll();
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
        if ($id) {
            $statement = $pdo->prepare(
                'UPDATE waste_locations SET type_id = ?, location_name = ?, address = ?, waste_volume = ?, status = ?,
                 location = ST_GeomFromText(?) WHERE location_id = ?'
            );
            $statement->execute([$typeId, $name, $address, $volume, $status, "POINT({$lng} {$lat})", $id]);
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO waste_locations (type_id, location_name, address, waste_volume, status, location)
                 VALUES (?, ?, ?, ?, ?, ST_GeomFromText(?))'
            );
            $statement->execute([$typeId, $name, $address, $volume, $status, "POINT({$lng} {$lat})"]);
        }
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
            respond(['user' => $_SESSION['user'] ?? null, 'csrf_token' => $_SESSION['csrf_token']]);
        }
        if ($action === 'history') {
            $user = requireUser('masyarakat');
            $statement = db()->prepare(
                "SELECT wr.report_id, wr.report_description, wr.report_date, wr.report_status,
                        wl.location_name, wl.address, wl.status, wt.type_name
                 FROM waste_reports wr
                 JOIN waste_locations wl ON wl.location_id = wr.location_id
                 JOIN waste_types wt ON wt.type_id = wl.type_id
                 WHERE wr.user_id = ? ORDER BY wr.report_date DESC"
            );
            $statement->execute([$user['user_id']]);
            respond(['reports' => $statement->fetchAll()]);
        }
        if ($action === 'officer_tasks') {
            requireUser('petugas');
            $tasks = db()->query(
                "SELECT wl.location_id, wl.location_name, wl.address, wl.waste_volume, wl.status,
                        ST_X(wl.location) AS longitude, ST_Y(wl.location) AS latitude,
                        wt.type_name, wl.created_at
                 FROM waste_locations wl JOIN waste_types wt ON wt.type_id = wl.type_id
                 WHERE wl.status IN ('belum_ditangani', 'proses') ORDER BY wl.created_at"
            )->fetchAll();
            respond(['tasks' => $tasks]);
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
        respond(['user' => $_SESSION['user']]);
    }
    if ($action === 'logout') {
        unset($_SESSION['user']);
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        respond(['message' => 'Signed out.', 'csrf_token' => $_SESSION['csrf_token']]);
    }

    if ($action === 'submit_report') {
        $user = requireUser('masyarakat');
        $name = textValue($input, 'location_name', 100);
        $address = textValue($input, 'address', 2000);
        $description = textValue($input, 'report_description', 10000);
        $volume = positiveNumber($input, 'waste_volume', 1000000);
        $typeId = filter_var($input['type_id'] ?? null, FILTER_VALIDATE_INT);
        if ($typeId === false || $typeId < 1) {
            throw new ApiException('Choose a waste type.');
        }
        [$lat, $lng] = coordinates($input);
        $pdo->beginTransaction();
        $statement = $pdo->prepare(
            "INSERT INTO waste_locations (type_id, location_name, address, waste_volume, status, location)
             VALUES (?, ?, ?, ?, 'belum_ditangani', ST_GeomFromText(?))"
        );
        $statement->execute([$typeId, $name, $address, $volume, "POINT({$lng} {$lat})"]);
        $locationId = (int)$pdo->lastInsertId();
        $statement = $pdo->prepare(
            "INSERT INTO waste_reports (user_id, location_id, report_description, report_status)
             VALUES (?, ?, ?, 'menunggu')"
        );
        $statement->execute([$user['user_id'], $locationId, $description]);
        $pdo->commit();
        respond(['message' => 'Laporan Anda berhasil dikirim.', 'location_id' => $locationId], 201);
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
            throw new ApiException('Waste point not found.', 404);
        }
        if (!in_array($lockedLocation['status'], ['belum_ditangani', 'proses'], true)) {
            $pdo->rollBack();
            throw new ApiException('Titik sampah ini sudah selesai ditangani.', 409);
        }
        $statement = $pdo->prepare(
            'INSERT INTO collection_records (location_id, user_id, collection_date, description, status)
             VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([$locationId, $user['user_id'], $date->format('Y-m-d H:i:s'), $notes, $status]);
        $statement = $pdo->prepare('UPDATE waste_locations SET status = ? WHERE location_id = ?');
        $statement->execute([$status, $locationId]);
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
        $statement = $pdo->prepare('UPDATE waste_reports SET report_status = ? WHERE report_id = ?');
        $statement->execute([$status, $reportId]);
        if ($statement->rowCount() === 0) {
            $check = $pdo->prepare('SELECT report_id FROM waste_reports WHERE report_id = ?');
            $check->execute([$reportId]);
            if (!$check->fetch()) {
                throw new ApiException('Report not found.', 404);
            }
        }
        respond(['message' => 'Status verifikasi laporan berhasil diperbarui.']);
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
    respond(['error' => $exception->getMessage()], $exception->httpStatus);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('TitikBersih API database error: ' . $exception->getMessage());
    respond(['error' => 'Permintaan tidak dapat diproses. Periksa kemungkinan data duplikat atau keterkaitan dengan data lain.'], 409);
} catch (RuntimeException $exception) {
    error_log('TitikBersih API configuration error: ' . $exception->getMessage());
    respond(['error' => $exception->getMessage()], 503);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('TitikBersih API error: ' . $exception->getMessage());
    respond(['error' => 'Terjadi kesalahan. Silakan coba lagi.'], 500);
}
