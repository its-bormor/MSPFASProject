<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$user = require_login();
$action = $_GET['action'] ?? 'list';

const ALLOWED_DOC_TYPES = [
    'signed_proposal'       => 'แบบคำขอกู้ยืม (กทบ.๐๑/๐๒) ลงนามแล้ว',
    'signed_contract'       => 'สัญญากู้ยืมเงิน (กทบ.๐๔) ลงนามแล้ว',
    'signed_guarantor'      => 'สัญญาค้ำประกัน (กทบ.๐๕) ลงนามแล้ว',
    'signed_spouse_consent' => 'หนังสือยินยอมคู่สมรส (กทบ.๐๓) ลงนามแล้ว',
    'signed_all_in_one'     => 'ชุดสัญญาสแกนรวม (กทบ.๐๔+๐๕+๐๓)',
    'id_card'               => 'สำเนาบัตรประชาชน',
    'house_reg'             => 'สำเนาทะเบียนบ้าน',
    'land_deed'             => 'เอกสารสิทธิที่ดิน / หลักประกัน',
    'other'                 => 'เอกสารเพิ่มเติมอื่นๆ',
];

const ALLOWED_MIME_EXT = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'application/pdf' => 'pdf',
];

const MAX_DOC_BYTES = 5 * 1024 * 1024; // 5 MB

function docAudit(PDO $pdo, array $user, string $action, string $details, ?int $actingFor = null): void {
    $pdo->prepare('INSERT INTO audit_logs(user_id,acting_for_member_id,action,details,ip_address) VALUES(?,?,?,?,?)')
        ->execute([$user['id'], $actingFor, $action, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
}

function docStorageRoot(): string {
    $root = __DIR__ . '/../storage/documents';
    if (!is_dir($root)) {
        mkdir($root, 0755, true);
    }
    $htaccess = $root . '/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Options -Indexes\nRequire all denied\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
    }
    return $root;
}

function canManageDocuments(array $user): bool {
    return in_array($user['role'] ?? '', ['committee', 'president'], true);
}

function resolveSafeDocPath(string $storedFileName): ?string {
    $clean = ltrim(str_replace('\\', '/', $storedFileName), '/');
    if ($clean === '' || str_contains($clean, '..')) {
        return null;
    }
    $rootReal = realpath(docStorageRoot());
    if ($rootReal === false) {
        return null;
    }
    $full = realpath($rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean));
    if ($full === false || !is_file($full)) {
        return null;
    }
    $rootPrefix = rtrim($rootReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($full, $rootPrefix)) {
        return null;
    }
    return $full;
}

function normalizeUploadFiles(string $field): array {
    if (!isset($_FILES[$field])) {
        return [];
    }
    $raw = $_FILES[$field];
    if (!is_array($raw['name'])) {
        return [$raw];
    }
    $files = [];
    $count = count($raw['name']);
    for ($i = 0; $i < $count; $i++) {
        $files[] = [
            'name'     => $raw['name'][$i],
            'type'     => $raw['type'][$i] ?? '',
            'tmp_name' => $raw['tmp_name'][$i],
            'error'    => $raw['error'][$i],
            'size'     => $raw['size'][$i],
        ];
    }
    return $files;
}

try {
    $pdo = db();

    if ($action === 'list') {
        $requestId = (int)($_GET['request_id'] ?? 0);
        if ($requestId <= 0) {
            json_response(['status' => 'error', 'message' => 'กรุณาระบุเลขคำขอ'], 422);
        }
        $reqStmt = $pdo->prepare('SELECT r.id, r.member_id, r.status, r.amount_requested, r.created_at, m.fullname AS member_name, m.marital_status, fy.year_be FROM requests r JOIN members m ON m.id = r.member_id LEFT JOIN fiscal_years fy ON fy.id = r.fiscal_year_id WHERE r.id = ?');
        $reqStmt->execute([$requestId]);
        $req = $reqStmt->fetch();
        if (!$req) {
            json_response(['status' => 'error', 'message' => 'ไม่พบคำขอ'], 404);
        }
        if ($user['role'] === 'member' && (int)$req['member_id'] !== (int)$user['id']) {
            json_response(['status' => 'error', 'message' => 'ไม่มีสิทธิ์เข้าถึงเอกสารของคำขอนี้'], 403);
        }

        $stmt = $pdo->prepare("
            SELECT d.id, d.request_id, d.document_type, d.page_no, d.file_name, d.original_name,
                   d.mime_type, d.file_size, d.status, d.note, d.uploaded_by, d.verified_by,
                   d.verified_at, d.created_at, d.updated_at,
                   u.fullname AS uploaded_by_name
            FROM request_documents d
            LEFT JOIN members u ON u.id = d.uploaded_by
            WHERE d.request_id = ? AND d.file_name IS NOT NULL AND d.file_name <> ''
            ORDER BY d.document_type ASC, d.page_no ASC, d.id ASC
        ");
        $stmt->execute([$requestId]);
        json_response([
            'status' => 'success',
            'request' => $req,
            'data' => $stmt->fetchAll(),
            'can_manage' => canManageDocuments($user),
        ]);
    }

    if ($action === 'archive') {
        require_role(['committee', 'president']);
        $yearBe = (int)($_GET['year'] ?? 0);
        $filter = trim((string)($_GET['filter'] ?? 'all'));
        $search = trim((string)($_GET['q'] ?? ''));

        $params = [];
        $where = [];
        if ($yearBe > 0) {
            $where[] = 'fy.year_be = ?';
            $params[] = $yearBe;
        }
        if ($search !== '') {
            $where[] = '(m.fullname LIKE ? OR m.username LIKE ? OR CAST(r.id AS CHAR) = ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = ltrim($search, '#');
        }

        $sql = "
            SELECT r.id, r.member_id, r.amount_requested, r.status, r.created_at,
                   m.fullname, m.username, m.marital_status,
                   fy.year_be,
                   COUNT(DISTINCT CASE WHEN d.file_name IS NOT NULL AND d.file_name <> '' THEN d.id END) AS doc_count,
                   SUM(CASE WHEN d.document_type IN ('signed_contract','signed_all_in_one') AND d.file_name IS NOT NULL AND d.file_name <> '' THEN 1 ELSE 0 END) AS has_contract_count,
                   SUM(CASE WHEN d.document_type = 'signed_proposal' AND d.file_name IS NOT NULL AND d.file_name <> '' THEN 1 ELSE 0 END) AS has_proposal_count,
                   SUM(CASE WHEN d.document_type IN ('signed_guarantor','signed_all_in_one') AND d.file_name IS NOT NULL AND d.file_name <> '' THEN 1 ELSE 0 END) AS has_guarantor_count,
                   SUM(CASE WHEN d.document_type IN ('signed_spouse_consent','signed_all_in_one') AND d.file_name IS NOT NULL AND d.file_name <> '' THEN 1 ELSE 0 END) AS has_spouse_count,
                   MAX(d.created_at) AS last_uploaded_at
            FROM requests r
            JOIN members m ON m.id = r.member_id
            LEFT JOIN fiscal_years fy ON fy.id = r.fiscal_year_id
            LEFT JOIN request_documents d ON d.request_id = r.id
        ";
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' GROUP BY r.id, r.member_id, r.amount_requested, r.status, r.created_at, m.fullname, m.username, m.marital_status, fy.year_be';

        if ($filter === 'missing') {
            $sql .= ' HAVING doc_count = 0';
        } elseif ($filter === 'no_contract') {
            $sql .= ' HAVING has_contract_count = 0';
        } elseif ($filter === 'attached') {
            $sql .= ' HAVING doc_count > 0';
        }
        $sql .= ' ORDER BY r.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $totalCount = count($rows);
        $attachedCount = 0;
        $hasContractTotal = 0;
        foreach ($rows as $row) {
            if ((int)$row['doc_count'] > 0) $attachedCount++;
            if ((int)$row['has_contract_count'] > 0) $hasContractTotal++;
        }

        $yearsStmt = $pdo->query('SELECT year_be FROM fiscal_years ORDER BY year_be DESC');
        $years = $yearsStmt->fetchAll(PDO::FETCH_COLUMN);

        json_response([
            'status' => 'success',
            'data' => $rows,
            'years' => $years,
            'summary' => [
                'total' => $totalCount,
                'attached' => $attachedCount,
                'missing' => $totalCount - $attachedCount,
                'with_contract' => $hasContractTotal,
            ],
        ]);
    }

    if ($action === 'upload') {
        require_role(['committee', 'president']);
        $requestId = (int)($_POST['request_id'] ?? 0);
        $docType = trim((string)($_POST['document_type'] ?? ''));
        $note = trim((string)($_POST['note'] ?? ''));

        if ($requestId <= 0 || !isset(ALLOWED_DOC_TYPES[$docType])) {
            json_response(['status' => 'error', 'message' => 'ข้อมูลคำขอหรือประเภทเอกสารไม่ถูกต้อง'], 422);
        }

        $reqStmt = $pdo->prepare('SELECT r.id, r.member_id, fy.year_be FROM requests r LEFT JOIN fiscal_years fy ON fy.id = r.fiscal_year_id WHERE r.id = ?');
        $reqStmt->execute([$requestId]);
        $req = $reqStmt->fetch();
        if (!$req) {
            json_response(['status' => 'error', 'message' => 'ไม่พบคำขอที่ระบุ'], 404);
        }

        $files = normalizeUploadFiles('files');
        if (!$files) {
            $files = normalizeUploadFiles('file');
        }
        if (!$files) {
            json_response(['status' => 'error', 'message' => 'กรุณาถ่ายรูปหรือเลือกไฟล์เอกสารอย่างน้อย 1 ไฟล์'], 422);
        }
        if (count($files) > 20) {
            json_response(['status' => 'error', 'message' => 'อัปโหลดได้สูงสุด 20 หน้าต่อครั้ง'], 422);
        }

        $yearFolder = (string)($req['year_be'] ?: ((int)date('Y') + 543));
        $yearFolder = preg_replace('/[^0-9]/', '', $yearFolder) ?: (string)((int)date('Y') + 543);
        $subDirRel = $yearFolder . '/req_' . $requestId;
        $targetDir = docStorageRoot() . DIRECTORY_SEPARATOR . $yearFolder . DIRECTORY_SEPARATOR . 'req_' . $requestId;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            json_response(['status' => 'error', 'message' => 'ไม่สามารถสร้างโฟลเดอร์จัดเก็บเอกสารได้'], 500);
        }

        $pageStmt = $pdo->prepare('SELECT COALESCE(MAX(page_no), 0) FROM request_documents WHERE request_id = ? AND document_type = ?');
        $pageStmt->execute([$requestId, $docType]);
        $nextPage = (int)$pageStmt->fetchColumn() + 1;

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $savedDocs = [];
        $savedPaths = [];

        $pdo->beginTransaction();
        foreach ($files as $idx => $f) {
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $pdo->rollBack();
                foreach ($savedPaths as $p) @unlink($p);
                json_response(['status' => 'error', 'message' => 'ไฟล์ที่ ' . ($idx + 1) . ' อัปโหลดไม่สำเร็จ'], 422);
            }
            $size = (int)($f['size'] ?? 0);
            if ($size <= 0 || $size > MAX_DOC_BYTES) {
                $pdo->rollBack();
                foreach ($savedPaths as $p) @unlink($p);
                json_response(['status' => 'error', 'message' => 'ไฟล์ที่ ' . ($idx + 1) . ' ต้องมีขนาดไม่เกิน 5 MB'], 422);
            }
            $mime = (string)$finfo->file($f['tmp_name']);
            if (!isset(ALLOWED_MIME_EXT[$mime])) {
                $pdo->rollBack();
                foreach ($savedPaths as $p) @unlink($p);
                json_response(['status' => 'error', 'message' => 'รองรับเฉพาะไฟล์รูปภาพ (JPG, PNG, WEBP) หรือ PDF เท่านั้น'], 422);
            }

            $ext = ALLOWED_MIME_EXT[$mime];
            $randomName = bin2hex(random_bytes(16)) . '.' . $ext;
            $storedRel = $subDirRel . '/' . $randomName;
            $destPath = $targetDir . DIRECTORY_SEPARATOR . $randomName;

            if (!move_uploaded_file($f['tmp_name'], $destPath)) {
                $pdo->rollBack();
                foreach ($savedPaths as $p) @unlink($p);
                json_response(['status' => 'error', 'message' => 'ไม่สามารถบันทึกไฟล์เอกสารได้'], 500);
            }
            $savedPaths[] = $destPath;

            $origName = basename((string)($f['name'] ?? ($docType . '_' . $nextPage . '.' . $ext)));
            if (mb_strlen($origName) > 250) {
                $origName = mb_substr($origName, 0, 250);
            }

            $ins = $pdo->prepare("
                INSERT INTO request_documents
                    (request_id, document_type, page_no, file_name, original_name, mime_type, file_size, status, note, uploaded_by, verified_by, verified_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'verified', ?, ?, ?, NOW())
            ");
            $ins->execute([
                $requestId,
                $docType,
                $nextPage,
                $storedRel,
                $origName,
                $mime,
                $size,
                $note !== '' ? $note : null,
                $user['id'],
                $user['id'],
            ]);
            $savedDocs[] = [
                'id' => (int)$pdo->lastInsertId(),
                'page_no' => $nextPage,
                'original_name' => $origName,
                'mime_type' => $mime,
                'file_size' => $size,
            ];
            $nextPage++;
        }
        $pdo->commit();

        docAudit(
            $pdo,
            $user,
            'document_upload',
            'แนบเอกสาร ' . ALLOWED_DOC_TYPES[$docType] . ' จำนวน ' . count($savedDocs) . ' ไฟล์ สำหรับคำขอ #' . $requestId,
            (int)$req['member_id']
        );

        json_response([
            'status' => 'success',
            'message' => 'บันทึกเอกสารเรียบร้อยแล้ว (' . count($savedDocs) . ' หน้า)',
            'data' => $savedDocs,
        ]);
    }

    if ($action === 'file') {
        $docId = (int)($_GET['id'] ?? 0);
        if ($docId <= 0) {
            json_response(['status' => 'error', 'message' => 'ไม่พบรหัสเอกสาร'], 404);
        }
        $stmt = $pdo->prepare('SELECT d.id, d.request_id, d.document_type, d.page_no, d.file_name, d.original_name, d.mime_type, r.member_id FROM request_documents d JOIN requests r ON r.id = d.request_id WHERE d.id = ?');
        $stmt->execute([$docId]);
        $doc = $stmt->fetch();
        if (!$doc || empty($doc['file_name'])) {
            json_response(['status' => 'error', 'message' => 'ไม่พบไฟล์เอกสาร'], 404);
        }
        if ($user['role'] === 'member' && (int)$doc['member_id'] !== (int)$user['id']) {
            json_response(['status' => 'error', 'message' => 'ไม่มีสิทธิ์เข้าถึงเอกสารนี้'], 403);
        }

        $fullPath = resolveSafeDocPath((string)$doc['file_name']);
        if ($fullPath === null) {
            json_response(['status' => 'error', 'message' => 'ไม่พบไฟล์บนเซิร์ฟเวอร์'], 404);
        }

        $mime = (string)($doc['mime_type'] ?? '');
        if (!isset(ALLOWED_MIME_EXT[$mime])) {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($fullPath) ?: 'application/octet-stream';
        }
        $ext = ALLOWED_MIME_EXT[$mime] ?? 'bin';
        $safeDownloadName = 'req' . (int)$doc['request_id'] . '_' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$doc['document_type']) . '_p' . (int)$doc['page_no'] . '.' . $ext;
        $disposition = !empty($_GET['download']) ? 'attachment' : 'inline';

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($fullPath));
        header('Content-Disposition: ' . $disposition . '; filename="' . $safeDownloadName . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        readfile($fullPath);
        exit;
    }

    if ($action === 'update') {
        require_role(['committee', 'president']);
        $d = json_input();
        $docId = (int)($d['id'] ?? 0);
        if ($docId <= 0) {
            json_response(['status' => 'error', 'message' => 'ไม่พบรหัสเอกสาร'], 422);
        }
        $stmt = $pdo->prepare('SELECT d.id, d.request_id, d.document_type, r.member_id FROM request_documents d JOIN requests r ON r.id = d.request_id WHERE d.id = ?');
        $stmt->execute([$docId]);
        $doc = $stmt->fetch();
        if (!$doc) {
            json_response(['status' => 'error', 'message' => 'ไม่พบเอกสาร'], 404);
        }

        $sets = [];
        $params = [];
        if (array_key_exists('note', $d)) {
            $noteVal = trim((string)$d['note']);
            $sets[] = 'note = ?';
            $params[] = $noteVal !== '' ? $noteVal : null;
        }
        if (array_key_exists('page_no', $d)) {
            $pageNo = max(1, min(999, (int)$d['page_no']));
            $sets[] = 'page_no = ?';
            $params[] = $pageNo;
        }
        if (!$sets) {
            json_response(['status' => 'error', 'message' => 'ไม่มีข้อมูลที่ต้องการแก้ไข'], 422);
        }
        $params[] = $docId;
        $pdo->prepare('UPDATE request_documents SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);

        docAudit($pdo, $user, 'document_update', 'แก้ไขข้อมูลเอกสาร #' . $docId . ' ของคำขอ #' . $doc['request_id'], (int)$doc['member_id']);
        json_response(['status' => 'success', 'message' => 'อัปเดตข้อมูลเอกสารเรียบร้อยแล้ว']);
    }

    if ($action === 'delete') {
        require_role(['committee', 'president']);
        $d = json_input();
        $docId = (int)($d['id'] ?? 0);
        if ($docId <= 0) {
            json_response(['status' => 'error', 'message' => 'ไม่พบรหัสเอกสาร'], 422);
        }
        $stmt = $pdo->prepare('SELECT d.id, d.request_id, d.document_type, d.page_no, d.file_name, r.member_id FROM request_documents d JOIN requests r ON r.id = d.request_id WHERE d.id = ?');
        $stmt->execute([$docId]);
        $doc = $stmt->fetch();
        if (!$doc) {
            json_response(['status' => 'error', 'message' => 'ไม่พบเอกสาร'], 404);
        }

        if (!empty($doc['file_name'])) {
            $fullPath = resolveSafeDocPath((string)$doc['file_name']);
            if ($fullPath !== null) {
                @unlink($fullPath);
            }
        }
        $pdo->prepare('DELETE FROM request_documents WHERE id = ?')->execute([$docId]);

        $label = ALLOWED_DOC_TYPES[$doc['document_type']] ?? $doc['document_type'];
        docAudit($pdo, $user, 'document_delete', 'ลบเอกสาร ' . $label . ' หน้า ' . $doc['page_no'] . ' จากคำขอ #' . $doc['request_id'], (int)$doc['member_id']);
        json_response(['status' => 'success', 'message' => 'ลบเอกสารเรียบร้อยแล้ว']);
    }

    json_response(['status' => 'error', 'message' => 'ไม่พบคำสั่ง'], 400);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    json_response(['status' => 'error', 'message' => 'เกิดข้อผิดพลาดของระบบ'], 500);
}
