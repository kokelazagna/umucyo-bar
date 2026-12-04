<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pure rules of the database guard (no application, no database).
 */
class DatabaseGuardRulesTest extends TestCase
{
    public function test_copy_database_rule(): void
    {
        $this->assertTrue(AppServiceProvider::isCopyDatabase('umucyo_dev'));
        $this->assertTrue(AppServiceProvider::isCopyDatabase('umucyo_laravel_test'));
        $this->assertFalse(AppServiceProvider::isCopyDatabase('bar_management_db'));
        $this->assertFalse(AppServiceProvider::isCopyDatabase('umucyo_test_backup'));
        $this->assertFalse(AppServiceProvider::isCopyDatabase(''));
    }

    public function test_live_database_is_forbidden_in_any_letter_case(): void
    {
        $this->assertTrue(AppServiceProvider::isForbidden('bar_management_db'));
        $this->assertTrue(AppServiceProvider::isForbidden('BAR_MANAGEMENT_DB'));
        $this->assertFalse(AppServiceProvider::isForbidden('umucyo_dev'));
    }

    public function test_drop_statements_are_stripped_from_any_dump(): void
    {
        $dir = sys_get_temp_dir().'/umucyo_b1_'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/mariadb-schema.sql', "SET x=1;\nDROP TABLE IF EXISTS `sales`;\nCREATE TABLE `sales` (id int);\nDROP VIEW IF EXISTS `v`;\n");

        AppServiceProvider::stripDropStatements($dir);

        $this->assertSame("SET x=1;\nCREATE TABLE `sales` (id int);\n", file_get_contents($dir.'/mariadb-schema.sql'));
        unlink($dir.'/mariadb-schema.sql');
        rmdir($dir);
    }
}
