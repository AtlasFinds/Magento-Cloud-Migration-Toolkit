<?php
/**
 * DEMO HAZARD MODULE: Intentionally demonstrates self-hosted Magento anti-patterns
 * that break on Adobe Commerce Cloud's read-only application filesystem and managed DB.
 *
 * Do NOT deploy this pattern to production.
 */

declare(strict_types=1);

namespace Acme\LegacyExport\Model;

class CsvExporter
{
    /**
     * Cloud blocker #1: Writing files inside app/code/ (read-only after build on Adobe Commerce Cloud).
     * Cloud blocker #2: Hardcoded local filesystem path /var/www/html/pub/exports.
     */
    public function exportRows(array $rows): string
    {
        $appPath = BP . '/app/code/Acme/LegacyExport/last_export.csv';
        $lines = array_map(static fn (array $r): string => implode(',', $r), $rows);

        file_put_contents($appPath, implode("\n", $lines));

        $legacyPublicDir = '/var/www/html/pub/exports';
        if (!is_dir($legacyPublicDir)) {
            mkdir($legacyPublicDir, 0777, true);
        }

        return $appPath;
    }

    /**
     * Cloud blocker #3: Bypassing Magento ResourceConnection with direct mysqli_connect().
     */
    public function legacyCount(): int
    {
        $conn = mysqli_connect('127.0.0.1', 'root', '', 'magento');
        if (!$conn) {
            return 0;
        }
        $conn->close();
        return 1;
    }
}
