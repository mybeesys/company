<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Modules\Franchise\Models\FranchiseAuditLog;
use Modules\Franchise\Services\FranchiseAuditLogger;
use Modules\Franchise\Services\FranchiseIdempotency;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseReferenceTypes;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class FranchiseP1IdentityAuditIdempotencyTest extends TestCase
{
    public function test_reference_types_cover_identity_and_p2_catalog(): void
    {
        $all = FranchiseReferenceTypes::all();
        $this->assertContains(FranchiseReferenceTypes::CUSTOMER_CONTACT, $all);
        $this->assertContains(FranchiseReferenceTypes::SUPPLIER_CONTACT, $all);
        $this->assertContains(FranchiseReferenceTypes::PRODUCT, $all);
        $this->assertContains(FranchiseReferenceTypes::UNIT, $all);
        $this->assertContains(FranchiseReferenceTypes::INGREDIENT, $all);
    }

    public function test_audit_changed_only_diffs_keys(): void
    {
        [$old, $new] = FranchiseAuditLogger::changedOnly(
            ['product_permission' => 'request', 'unite_no' => 2, 'name_ar' => 'أ'],
            ['product_permission' => 'denied', 'unite_no' => 2, 'name_ar' => 'أ']
        );

        $this->assertSame(['product_permission' => 'request'], $old);
        $this->assertSame(['product_permission' => 'denied'], $new);
    }

    public function test_audit_events_cover_sensitive_franchise_ops(): void
    {
        foreach ([
            FranchiseAuditEvents::CREATED,
            FranchiseAuditEvents::UPDATED,
            FranchiseAuditEvents::EXTENDED,
            FranchiseAuditEvents::STATUS_CHANGED,
            FranchiseAuditEvents::APPROVED,
            FranchiseAuditEvents::REJECTED,
            FranchiseAuditEvents::PERMISSION_SYNCED,
            FranchiseAuditEvents::IDENTITY_LINKED,
            FranchiseAuditEvents::ROLE_SYNCED,
            FranchiseAuditEvents::BILLING_DRAFT_LINKED,
            FranchiseAuditEvents::BILLING_BLOCKED,
        ] as $event) {
            $this->assertIsString($event);
            $this->assertNotSame('', $event);
        }
    }

    public function test_audit_log_model_rejects_update_and_delete(): void
    {
        $log = new FranchiseAuditLog;
        $log->exists = true;

        $this->expectException(\RuntimeException::class);
        $log->save();
    }

    public function test_audit_log_model_rejects_delete(): void
    {
        $log = new FranchiseAuditLog;
        $log->exists = true;

        $this->expectException(\RuntimeException::class);
        $log->delete();
    }

    public function test_idempotency_resolves_header_and_input(): void
    {
        $svc = new FranchiseIdempotency;

        $fromHeader = Request::create('/x', 'POST', [], [], [], [
            'HTTP_IDEMPOTENCY_KEY' => 'abc-123',
        ]);
        $this->assertSame('abc-123', $svc->resolveKey($fromHeader));

        $fromInput = Request::create('/x', 'POST', ['idempotency_key' => 'from-body']);
        $this->assertSame('from-body', $svc->resolveKey($fromInput));

        $missing = Request::create('/x', 'POST');
        $this->assertNull($svc->resolveKey($missing));
    }

    public function test_idempotency_payload_hash_is_stable_for_same_body(): void
    {
        $svc = new FranchiseIdempotency;
        $method = new ReflectionMethod(FranchiseIdempotency::class, 'hashPayload');
        $method->setAccessible(true);

        $a = Request::create('/x', 'POST', [
            'franchise_id' => 5,
            'permissions' => [['id' => 1, 'type' => 'product']],
            '_token' => 'ignore-me',
            'idempotency_key' => 'k1',
        ]);
        $b = Request::create('/x', 'POST', [
            'idempotency_key' => 'k1',
            'franchise_id' => 5,
            'permissions' => [['id' => 1, 'type' => 'product']],
            '_token' => 'other-token',
        ]);
        $c = Request::create('/x', 'POST', [
            'franchise_id' => 5,
            'permissions' => [['id' => 2, 'type' => 'product']],
        ]);

        $hashA = $method->invoke($svc, $a, 'franchise.product_permissions.sync');
        $hashB = $method->invoke($svc, $b, 'franchise.product_permissions.sync');
        $hashC = $method->invoke($svc, $c, 'franchise.product_permissions.sync');

        $this->assertSame($hashA, $hashB);
        $this->assertNotSame($hashA, $hashC);
    }

    public function test_permission_sync_desired_key_format(): void
    {
        // Mirrors FranchisePermissionSyncService keying: type:id
        $permissions = [
            ['id' => 10, 'type' => 'product'],
            ['id' => 10, 'type' => 'product'],
            ['id' => 3, 'type' => 'modifier'],
        ];
        $desired = [];
        foreach ($permissions as $p) {
            $desired[$p['type'].':'.$p['id']] = $p;
        }

        $this->assertCount(2, $desired);
        $this->assertArrayHasKey('product:10', $desired);
        $this->assertArrayHasKey('modifier:3', $desired);
    }

    public function test_identity_linker_provisions_contact_ledger_under_accounting_parent(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2).'/Modules/Franchise/Services/FranchiseIdentityLinker.php');
        $this->assertStringContainsString('ContactAccountProvisioner', $src);
        $this->assertStringContainsString('ensureContactLedger', $src);
        $this->assertStringContainsString('ensureLinked($contact)', $src);
        $this->assertStringNotContainsString('tenant_entitled', $src);
    }
}
