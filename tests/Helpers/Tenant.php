<?php

declare(strict_types=1);

namespace Umucyo\Bar\Tenant;

/**
 * Cross-tenant seed helper for automated tier tests.
 *
 * A test starts one or more "tenant" organizations after the base
 * application data exists in the default organization. Every assertion
 * that must be tenant-isolated creates rows in the second organization and
 * then verifies that the first organization cannot see them.
 *
 * Usage (drop-in for legacy tests):
 *
 *   require_once BASE_PATH . '/tests/Helpers/Tenant.php';
 *   Tenant::bootstrap($conn);
 *   Tenant::addOrganization($conn, 'te2', 'Second Organization');
 *   Tenant::addLocation($conn, 'te2', 'Second location', 'SEC');
 *
 *   ... drive the real application through $conn ...
 *
 *   Tenant::cleanup();
 */
final class Tenant
{
    private const SECOND_ORG_SLUG = 'te2';
    private const SECOND_ORG_NAME = 'Second Organization';

    /** @var array<int, string> */
    private static array $secondLocations = [];

    private function __construct()
    {
    }

    /**
     * Ensure the base application is bootstrapped, then create the second
     * organization (and its location). Safe to call more than once.
     *
     * @param resource $conn already-connected mysqli connection
     * @return int the id of the second organization
     */
    public static function bootstrapAndAddOrganization($conn, string $slug = self::SECOND_ORG_SLUG, string $name = self::SECOND_ORG_NAME): int
    {
        self::bootstrap($conn);

        $existing = self::findOrganizationBySlug($conn, $slug);
        if ($existing !== null) {
            return (int)$existing['id'];
        }

        $orgId = self::createOrganization($conn, $slug, $name);
        self::createLocation($conn, $orgId, 'Main location', 'SEC');

        return $orgId;
    }

    /**
     * Ensure the base application is bootstrapped (idempotent, safe across
     * suites). The default organization and location come from migration 001.
     */
    public static function bootstrap($conn): void
    {
        // Migration 001 already exists in the local database, so we only need
        // to confirm the default organization is present. If it is not, the
        // installation is operating on an un-migrated database and the test
        // suite must be re-run after migrating.
        $exists = self::organizationExists($conn, 1);
        if (!$exists) {
            throw new \RuntimeException(
                'Default organization is missing. Run database/migrations/20261115_001_multitenancy_foundation.sql first.'
            );
        }
    }

    /**
     * Delete every row created by this helper so tests do not leave
     * cross-tenant debris behind.
     */
    public static function cleanup(): void
    {
        self::deleteScope('locations', 'code', 'SEC');
        self::deleteScope('organizations', 'slug', self::SECOND_ORG_SLUG);
    }

    // ---------------------------------------------------------------------------
    // Internal helpers
    // ---------------------------------------------------------------------------

    private static function findOrganizationBySlug($conn, string $slug): ?array
    {
        $q = "SELECT id, name, status FROM organizations WHERE slug = '" . $conn->real_escape_string($slug) . "' LIMIT 1";
        $r = $conn->query($q);
        if (!$r || $r->num_rows === 0) {
            return null;
        }

        return $r->fetch_assoc();
    }

    private static function organizationExists($conn, int $id): bool
    {
        $r = $conn->query("SELECT id FROM organizations WHERE id = $id");
        return $r !== false && $r->num_rows > 0;
    }

    private static function createOrganization($conn, string $slug, string $name): int
    {
        $stmt = $conn->prepare("INSERT INTO organizations (name, slug, status) VALUES (?, ?, 'active')");
        $stmt->bind_param('ss', $name, $slug);
        $stmt->execute();

        return (int)$stmt->insert_id;
    }

    private static function createLocation($conn, int $orgId, string $name, string $code): void
    {
        $stmt = $conn->prepare("INSERT INTO locations (organization_id, name, code, active) VALUES (?, ?, ?, 1)");
        $stmt->bind_param('iss', $orgId, $name, $code);
        $stmt->execute();

        self::$secondLocations[] = $code;
    }

    private static function deleteScope(string $table, string $column, string $value): void
    {
        $q = "DELETE FROM `$table` WHERE `$column` = '" . $conn->real_escape_string($value) . "'";
        $conn->query($q);
    }
}
