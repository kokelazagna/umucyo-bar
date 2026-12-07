<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\OrganizationController;
use App\Support\Admin\OrganizationExport;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;
use ZipArchive;

class AuditAndOrganizationTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    public function test_the_audit_viewer_filters_pages_and_shows_only_the_session_organization(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $other = $this->organization();
        $rows = [
            ['zz_alpha', $owner->id, '2026-01-05 10:00:00'],
            ['zz_beta', $owner->id, '2026-01-06 09:00:00'],
            ['zz_alpha', null, '2026-01-06 23:59:59'],
            ['zz_alpha', $owner->id, '2026-01-07 00:00:00'],
        ];
        foreach ($rows as [$action, $user, $at]) {
            DB::table('audit_logs')->insert(['organization_id' => $org->id, 'user_id' => $user, 'action' => $action, 'details' => $action.' '.$at, 'created_at' => $at]);
        }
        DB::table('audit_logs')->insert(['organization_id' => $other->id, 'user_id' => null, 'action' => 'zz_alpha', 'details' => 'other org', 'created_at' => '2026-01-06 10:00:00']);
        DB::table('audit_logs')->insert(['organization_id' => null, 'user_id' => null, 'action' => 'zz_alpha', 'details' => 'platform', 'created_at' => '2026-01-06 10:00:00']);

        $get = fn (array $q) => $this->api()->getJson('/api/v1/audit-logs?'.http_build_query($q))->assertOk();
        $details = fn (array $q) => array_column($get($q)->json('data'), 'details');

        $this->assertSame(['zz_alpha 2026-01-07 00:00:00', 'zz_alpha 2026-01-06 23:59:59', 'zz_alpha 2026-01-05 10:00:00'], $details(['action' => 'zz_alpha']));
        $this->assertSame(['zz_alpha 2026-01-06 23:59:59', 'zz_beta 2026-01-06 09:00:00'], $details(['from' => '2026-01-06', 'to' => '2026-01-06']));
        $this->assertSame(['zz_alpha 2026-01-07 00:00:00', 'zz_beta 2026-01-06 09:00:00', 'zz_alpha 2026-01-05 10:00:00'],
            $details(['user' => $owner->id, 'from' => '2026-01-01', 'to' => '2026-01-31']));
        $this->assertCount(3, $details(['action' => 'zz_alpha', 'from' => '06/01/2026', 'to' => 'bad']), 'invalid dates are ignored (legacy looks_like_date)');

        $page = $get(['action' => 'zz_alpha', 'per_page' => 2, 'page' => 2]);
        $this->assertSame([2, 2, 3, 2], [$page->json('meta.current_page'), $page->json('meta.per_page'), $page->json('meta.total'), $page->json('meta.last_page')]);
        $this->assertSame(200, $get(['per_page' => 5000])->json('meta.per_page'), 'at most 200 per page');
        $this->assertSame($owner->full_name, $get(['action' => 'zz_beta'])->json('data.0.full_name'));

        $actions = $this->api()->getJson('/api/v1/audit-logs/actions')->assertOk()->json('data');
        $this->assertContains('zz_alpha', $actions);
        $this->assertSame($actions, array_values(array_unique($actions)));
        $this->assertSame(0, DB::table('audit_logs')->whereNull('organization_id')->where('action', 'login')->where('user_id', $owner->id)->count());
    }

    public function test_show_and_rename_the_session_organization(): void
    {
        [, $org] = $this->actingMember('owner');
        $this->api()->getJson('/api/v1/organization')->assertOk()->assertJsonPath('data.id', $org->id)->assertJsonPath('data.members', 1);

        foreach (['', 'A', str_repeat('x', 151)] as $bad) {
            $this->assertSame([OrganizationController::NAME], $this->errors($this->api()->putJson('/api/v1/organization', ['name' => $bad])));
        }
        $old = $org->name;
        $this->api()->putJson('/api/v1/organization', ['name' => '  Umucyo Lounge  ', 'id' => 1, 'status' => 'suspended'])
            ->assertOk()->assertJsonPath('data.name', 'Umucyo Lounge')->assertJsonPath('data.status', 'active');
        $this->api()->putJson('/api/v1/organization', ['name' => 'Umucyo Lounge'])->assertOk();
        $this->assertSame([$old.' -> Umucyo Lounge'], $this->audits($org->id, 'organization_update'), 'one row; an unchanged name is not audited');
        $this->assertSame('Umucyo Lounge', DB::table('organizations')->where('id', $org->id)->value('name'));
    }

    public function test_the_export_holds_every_table_of_the_organization_and_nothing_else(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $category = $this->newCategory('Export cat '.$this->token());
        $mine = $this->newProduct($category, ['name' => 'Export mine '.$this->token()]);
        $this->createUser();

        // another organization with known rows that must never appear
        [$stranger, $otherOrg] = $this->actingMember('owner');
        $marker = 'Foreign secret '.$this->token();
        $this->newProduct($this->newCategory($marker.' cat'), ['name' => $marker]);
        $this->loginAs($owner);

        $response = $this->api()->get('/api/v1/organization/export')->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $this->assertMatchesRegularExpression('/bssbms_export_[a-z0-9-]+_\d{8}_\d{6}\.zip/', (string) $response->headers->get('Content-Disposition'));
        $path = $response->baseResponse->getFile()->getPathname();
        $copy = tempnam(sys_get_temp_dir(), 'exptest');
        copy($path, $copy);

        ob_start();
        $response->baseResponse->sendContent();
        ob_end_clean();
        $this->assertFileDoesNotExist($path, 'the temporary export file is deleted after sending');

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($copy));
        $tables = OrganizationExport::tables();
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $this->assertSame([...array_map(fn ($t) => $t.'.csv', $tables), 'README.txt'], $names);
        $this->assertNotContains('platform_admins.csv', $names);
        $this->assertNotContains('migrations.csv', $names);

        foreach ($tables as $table) {
            $csv = (string) $zip->getFromName($table.'.csv');
            $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
            $this->assertStringNotContainsString($marker, $csv, "{$table}: another organization's row");
            $this->assertStringNotContainsString($stranger->username, $csv, "{$table}: another organization's user");
            $this->assertStringNotContainsString('$2y$', $csv, "{$table}: a password hash");
            [$from, $bindings] = OrganizationExport::scope($table, $org->id);
            $expected = (int) DB::selectOne('SELECT COUNT(*) AS n FROM '.$from, $bindings)->n
                - ($table === 'audit_logs' ? 1 : 0); // the organization_export row is written after the file
            $lines = array_filter(explode("\n", trim(substr($csv, 3))), 'strlen');
            $this->assertSame($expected + 1, count($lines), "{$table}: row count (+ header)");
        }
        $this->assertStringContainsString($mine['name'], (string) $zip->getFromName('products.csv'));
        $this->assertStringNotContainsString('password_hash', (string) $zip->getFromName('users.csv'));
        $this->assertStringContainsString('Organization: '.$org->name, (string) $zip->getFromName('README.txt'));
        $zip->close();
        @unlink($copy);

        $this->assertCount(1, $this->audits($org->id, 'organization_export'));
        $this->assertCount(0, $this->audits($otherOrg->id, 'organization_export'));
    }
}
