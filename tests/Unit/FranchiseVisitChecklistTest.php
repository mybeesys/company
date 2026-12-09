<?php

namespace Tests\Unit;

use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseVisitChecklistCatalog;
use Modules\Franchise\Support\FranchiseVisitResults;
use Modules\Franchise\Support\FranchiseVisitStatuses;
use Modules\Franchise\Support\FranchiseeRolePermissions;
use PHPUnit\Framework\TestCase;

class FranchiseVisitChecklistTest extends TestCase
{
    public function test_catalog_matches_source_lists_and_stable_keys(): void
    {
        $payload = FranchiseVisitChecklistCatalog::payload();
        $this->assertSame('mybee_ops_v1', $payload['code']);
        $this->assertSame(1, $payload['version']);

        $items = FranchiseVisitChecklistCatalog::flattenItems($payload);
        $this->assertGreaterThanOrEqual(70, count($items));
        $keys = array_column($items, 'key');
        $this->assertSame(count($keys), count(array_unique($keys)));
        $this->assertContains('cleanliness.tables', $keys);
        $this->assertContains('hospitality.greet', $keys);
        $this->assertContains('followup.open_shown', $keys);
        $this->assertContains('devices.pay', $keys);

        $byKey = FranchiseVisitChecklistCatalog::itemsByKey($payload);
        $this->assertTrue($byKey['product.temp']['requires_note']);
        $this->assertTrue($byKey['kitchen_prep.separation']['critical']);
    }

    public function test_grantor_custom_lists_merge_without_touching_standard_keys(): void
    {
        $payload = FranchiseVisitChecklistCatalog::payload();
        $before = array_column(FranchiseVisitChecklistCatalog::flattenItems($payload), 'key');

        $custom = FranchiseVisitChecklistCatalog::snapshotListsFromLibrary([
            [
                'id' => 12,
                'title_ar' => 'تسليم الدراجات',
                'title_en' => 'Bike delivery',
                'items' => [
                    ['id' => 3, 'label_ar' => 'الخوذة سليمة', 'label_en' => 'Helmet intact', 'is_critical' => true, 'requires_note' => false],
                    ['id' => 4, 'label_ar' => 'الحقيبة نظيفة', 'label_en' => '', 'is_critical' => false, 'requires_note' => true],
                ],
            ],
        ]);
        $this->assertSame('c12', $custom[0]['id']);
        $this->assertSame('c12i3', $custom[0]['items'][0]['key']);
        $this->assertTrue($custom[0]['items'][0]['critical']);
        $this->assertSame('الحقيبة نظيفة', $custom[0]['items'][1]['label_en']);

        $merged = FranchiseVisitChecklistCatalog::mergeCustomLists($payload, $custom);
        $after = FranchiseVisitChecklistCatalog::flattenItems($merged);
        $afterKeys = array_column($after, 'key');
        foreach ($before as $key) {
            $this->assertContains($key, $afterKeys);
        }
        $this->assertContains('c12i3', $afterKeys);
        $this->assertTrue(FranchiseVisitChecklistCatalog::isCustomListId('c12'));
        $this->assertFalse(FranchiseVisitChecklistCatalog::isCustomListId('cleanliness'));
        $this->assertTrue(FranchiseVisitChecklistCatalog::isCustomItemKey('c12i3'));
        $this->assertFalse(FranchiseVisitChecklistCatalog::isCustomItemKey('cleanliness.tables'));
        $this->assertSame(12, FranchiseVisitChecklistCatalog::libraryIdFromListId('c12'));

        $cleared = FranchiseVisitChecklistCatalog::mergeCustomLists($merged, []);
        $this->assertSame($before, array_column(FranchiseVisitChecklistCatalog::flattenItems($cleared), 'key'));
    }

    public function test_extra_items_append_to_existing_standard_list(): void
    {
        $payload = FranchiseVisitChecklistCatalog::payload();
        $located = FranchiseVisitChecklistCatalog::findList($payload, 'cleanliness');
        $this->assertNotNull($located);
        $this->assertSame('champs', $located['group_id']);

        $extra = FranchiseVisitChecklistCatalog::snapshotListsFromLibrary([
            [
                'id' => 9,
                'title_ar' => 'النظافة',
                'items' => [
                    ['id' => 1, 'label_ar' => 'واجهة الفرع دون ملصقات تالفة', 'is_critical' => false, 'requires_note' => false],
                ],
            ],
        ]);
        $withExtra = FranchiseVisitChecklistCatalog::appendItemsToList($payload, 'cleanliness', $extra[0]['items']);
        $keys = array_column(FranchiseVisitChecklistCatalog::flattenItems($withExtra) , 'key');
        $this->assertContains('cleanliness.tables', $keys);
        $this->assertContains('c9i1', $keys);

        $cleanliness = FranchiseVisitChecklistCatalog::findList($withExtra, 'cleanliness')['list'];
        $last = $cleanliness['items'][count($cleanliness['items']) - 1];
        $this->assertTrue($last['custom']);
        $this->assertSame('c9i1', $last['key']);

        $removed = FranchiseVisitChecklistCatalog::removeItemFromSnapshot($withExtra, 'c9i1');
        $this->assertNotContains('c9i1', array_column(FranchiseVisitChecklistCatalog::flattenItems($removed), 'key'));
        $this->assertContains('cleanliness.tables', array_column(FranchiseVisitChecklistCatalog::flattenItems($removed), 'key'));
    }

    public function test_notes_required_for_follow_up_and_reading_items(): void
    {
        $this->assertTrue(FranchiseVisitResults::requiresNote(FranchiseVisitResults::FOLLOW_UP));
        $this->assertTrue(FranchiseVisitResults::requiresNote(FranchiseVisitResults::UNVERIFIED));
        $this->assertFalse(FranchiseVisitResults::requiresNote(FranchiseVisitResults::NA, true));
        $this->assertTrue(FranchiseVisitResults::requiresNote(FranchiseVisitResults::PASS, true));
        $this->assertFalse(FranchiseVisitResults::requiresNote(FranchiseVisitResults::PASS, false));

        $answers = [];
        foreach (FranchiseVisitChecklistCatalog::flattenItems() as $item) {
            $answers[$item['key']] = [
                'result' => FranchiseVisitResults::PASS,
                'notes' => $item['requires_note'] ? 'reading' : '',
            ];
        }
        $this->assertSame([], FranchiseVisitChecklistCatalog::validationErrors($answers));

        $first = FranchiseVisitChecklistCatalog::flattenItems()[0]['key'];
        $answers[$first] = ['result' => FranchiseVisitResults::FOLLOW_UP, 'notes' => ''];
        $this->assertContains($first, FranchiseVisitChecklistCatalog::validationErrors($answers));
    }

    public function test_visit_status_and_permissions(): void
    {
        $this->assertTrue(FranchiseVisitStatuses::canTransition('draft', 'submitted'));
        $this->assertTrue(FranchiseVisitStatuses::canTransition('submitted', 'approved'));
        $this->assertFalse(FranchiseVisitStatuses::canTransition('approved', 'draft'));

        $crud = FranchisePermissions::crud('Visits');
        $this->assertSame(FranchisePermissions::VISITS_SHOW, $crud['show']);
        $this->assertContains(FranchisePermissions::VISITS_SHOW, FranchisePermissions::menuShowAny());
        $this->assertContains('Visits', FranchisePermissions::tabEntities());
        $this->assertContains('OpsVisits', FranchisePermissions::tabEntities());
        $this->assertSame(FranchisePermissions::OPS_VISITS_SHOW, FranchisePermissions::crud('OpsVisits')['show']);

        $denied = FranchiseeRolePermissions::deniedNamePrefixes();
        $this->assertFalse(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::OPS_VISITS_SHOW, $p)
        ));
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::OPS_VISITS_CREATE, $p)
        ));
        foreach ($denied as $prefix) {
            $this->assertFalse(str_starts_with(FranchisePermissions::VISITS_SHOW, $prefix));
        }
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::VISITS_CREATE, $p)
        ));
        $this->assertTrue(collect($denied)->contains(
            fn ($p) => str_starts_with(FranchisePermissions::VISITS_UPDATE, $p)
        ));
    }
}
