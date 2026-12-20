<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$pdo = db();

// Ensure request_documents table exists first (for fresh/older environments)
$pdo->exec("CREATE TABLE IF NOT EXISTS request_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    document_type VARCHAR(80) NOT NULL,
    page_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    file_name VARCHAR(255) NULL,
    original_name VARCHAR(255) NULL,
    mime_type VARCHAR(100) NULL,
    file_size INT UNSIGNED NULL,
    status ENUM('missing','submitted','verified','rejected') NOT NULL DEFAULT 'missing',
    note TEXT NULL,
    uploaded_by INT UNSIGNED NULL,
    verified_by INT UNSIGNED NULL,
    verified_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_request_documents_request (request_id),
    INDEX idx_req_docs_type (request_id, document_type, page_no),
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);
    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        echo "Added column {$table}.{$column}\n";
    } else {
        echo "Column {$table}.{$column} already exists\n";
    }
}

function ensureIndex(PDO $pdo, string $table, string $indexName, string $columns): void {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND INDEX_NAME = ?
    ");
    $stmt->execute([$table, $indexName]);
    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$columns})");
        echo "Added index {$indexName} on {$table}\n";
    } else {
        echo "Index {$indexName} on {$table} already exists\n";
    }
}

ensureColumn($pdo, 'request_documents', 'page_no', "SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER document_type");
ensureColumn($pdo, 'request_documents', 'original_name', "VARCHAR(255) NULL AFTER file_name");
ensureColumn($pdo, 'request_documents', 'mime_type', "VARCHAR(100) NULL AFTER original_name");
ensureColumn($pdo, 'request_documents', 'file_size', "INT UNSIGNED NULL AFTER mime_type");
ensureColumn($pdo, 'request_documents', 'uploaded_by', "INT UNSIGNED NULL AFTER note");
ensureColumn($pdo, 'request_documents', 'verified_by', "INT UNSIGNED NULL AFTER uploaded_by");
ensureColumn($pdo, 'request_documents', 'verified_at', "DATETIME NULL AFTER verified_by");
ensureIndex($pdo, 'request_documents', 'idx_req_docs_type', '`request_id`, `document_type`, `page_no`');

// Update default president name only when it is still a placeholder or contains redundant role suffix
$updatePres = $pdo->prepare("
    UPDATE members
    SET fullname = 'นายสมเกียรติ ยางตาล'
    WHERE username = 'admin'
      AND role = 'president'
      AND fullname IN ('ผู้ดูแลระบบ', 'นายสมเกียรติ ยางตาล (ประธานกองทุน)')
");
$updatePres->execute();
if ($updatePres->rowCount() > 0) {
    echo "Updated admin president fullname to นายสมเกียรติ ยางตาล\n";
} else {
    echo "Admin president fullname unchanged (already customized or not found)\n";
}

// Ensure storage/documents directory exists locally
$storageDir = __DIR__ . '/../storage/documents';
if (!is_dir($storageDir)) {
    mkdir($storageDir, 0755, true);
    echo "Created storage/documents directory\n";
}

echo "Migration v5 (signed documents & president name) completed.\n";
