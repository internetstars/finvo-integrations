<?php
/**
 * Copyright since 2026 Finvo
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the GNU General Public License (GPL 2.0)
 * that is bundled with this package in the file LICENSE.
 * It is also available through the world-wide-web at this URL:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @author    Finvo <support@finvo.pl>
 * @copyright Since 2026 Finvo
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License (GPL 2.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class FinvoPsRepository
{
    public const TABLE = 'finvo_order_document';

    private const ALLOWED_STRING_FIELDS = [
        'invoice_id',
        'invoice_number',
        'invoice_kind',
        'public_pdf_url',
        'proforma_id',
        'proforma_number',
        'ksef_number',
        'ksef_status',
        'corrections_json',
        'last_error',
    ];

    public static function createTable(): bool
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
            `id_order` INT(10) UNSIGNED NOT NULL,
            `id_shop` INT(10) UNSIGNED NOT NULL DEFAULT 1,
            `invoice_id` VARCHAR(128) NULL,
            `invoice_number` VARCHAR(128) NULL,
            `invoice_kind` VARCHAR(32) NULL,
            `public_pdf_url` VARCHAR(512) NULL,
            `proforma_id` VARCHAR(128) NULL,
            `proforma_number` VARCHAR(128) NULL,
            `ksef_number` VARCHAR(128) NULL,
            `ksef_status` VARCHAR(64) NULL,
            `corrections_json` TEXT NULL,
            `last_error` TEXT NULL,
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_order`),
            KEY `idx_finvo_invoice_id` (`invoice_id`),
            KEY `idx_finvo_proforma_id` (`proforma_id`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';

        return (bool) Db::getInstance()->execute($sql);
    }

    public static function dropTable(): bool
    {
        $sql = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`;';

        return (bool) Db::getInstance()->execute($sql);
    }

    public static function findByOrderId(int $orderId): ?array
    {
        $cleanOrderId = (int) $orderId;
        if ($cleanOrderId <= 0) {
            return null;
        }

        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_order` = ' . $cleanOrderId;
        $row = Db::getInstance()->getRow($sql);
        if (!is_array($row) || empty($row)) {
            return null;
        }

        $row['id_order'] = (int) ($row['id_order'] ?? $cleanOrderId);
        $row['id_shop'] = (int) ($row['id_shop'] ?? 1);
        $row['corrections'] = self::decodeCorrections((string) ($row['corrections_json'] ?? ''));

        return $row;
    }

    public static function upsert(int $orderId, array $fields): bool
    {
        $cleanOrderId = (int) $orderId;
        if ($cleanOrderId <= 0) {
            return false;
        }

        $now = gmdate('Y-m-d H:i:s');
        $data = [];

        if (isset($fields['id_shop'])) {
            $data['id_shop'] = max(1, (int) $fields['id_shop']);
        }

        foreach (self::ALLOWED_STRING_FIELDS as $field) {
            if (array_key_exists($field, $fields)) {
                $val = $fields[$field];
                $data[$field] = null === $val ? null : pSQL((string) $val, false);
            }
        }

        $data['date_upd'] = pSQL($now);

        $existing = self::findByOrderId($cleanOrderId);
        if (null !== $existing) {
            return (bool) Db::getInstance()->update(
                self::TABLE,
                $data,
                '`id_order` = ' . $cleanOrderId,
                0,
                true,
            );
        }

        $data['id_order'] = $cleanOrderId;
        if (!isset($data['id_shop'])) {
            $data['id_shop'] = 1;
        }
        $data['date_add'] = pSQL($now);

        return (bool) Db::getInstance()->insert(self::TABLE, $data, true);
    }

    public static function getCorrections(int $orderId): array
    {
        $row = self::findByOrderId($orderId);
        if (null === $row) {
            return [];
        }

        return is_array($row['corrections'] ?? null) ? $row['corrections'] : [];
    }

    public static function addCorrection(int $orderId, array $correction): bool
    {
        $cleanOrderId = (int) $orderId;
        if ($cleanOrderId <= 0) {
            return false;
        }

        $corrections = self::getCorrections($cleanOrderId);
        $slipId = isset($correction['slipId']) ? (int) $correction['slipId'] : 0;
        $externalRefundId = trim((string) ($correction['externalRefundId'] ?? ''));
        $correctionId = trim((string) ($correction['correctionId'] ?? ($correction['id'] ?? '')));

        $updated = false;
        foreach ($corrections as $idx => $existing) {
            if (!is_array($existing)) {
                continue;
            }
            $sameSlip = $slipId > 0 && (int) ($existing['slipId'] ?? 0) === $slipId;
            $sameExternal = '' !== $externalRefundId && (string) ($existing['externalRefundId'] ?? '') === $externalRefundId;
            $sameId = '' !== $correctionId && (string) ($existing['correctionId'] ?? ($existing['id'] ?? '')) === $correctionId;

            if ($sameSlip || $sameExternal || $sameId) {
                $corrections[$idx] = array_merge($existing, $correction);
                $updated = true;
                break;
            }
        }

        if (!$updated) {
            $corrections[] = $correction;
        }

        $encoded = json_encode(array_values($corrections), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $encoded) {
            return false;
        }

        return self::upsert($cleanOrderId, [
            'corrections_json' => $encoded,
            'last_error' => null,
        ]);
    }

    public static function orderOwnsInvoiceId(int $orderId, string $invoiceId): bool
    {
        $cleanId = trim($invoiceId);
        if ($orderId <= 0 || '' === $cleanId) {
            return false;
        }

        $row = self::findByOrderId($orderId);
        if (null === $row) {
            return false;
        }

        if ($cleanId === trim((string) ($row['invoice_id'] ?? ''))) {
            return true;
        }

        if ($cleanId === trim((string) ($row['proforma_id'] ?? ''))) {
            return true;
        }

        foreach ($row['corrections'] ?? [] as $correction) {
            if (!is_array($correction)) {
                continue;
            }
            $corrId = trim((string) ($correction['correctionId'] ?? ($correction['id'] ?? '')));
            if ('' !== $corrId && $cleanId === $corrId) {
                return true;
            }
        }

        return false;
    }

    private static function decodeCorrections(string $raw): array
    {
        $trimmed = trim($raw);
        if ('' === $trimmed) {
            return [];
        }

        $decoded = json_decode($trimmed, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }
}
