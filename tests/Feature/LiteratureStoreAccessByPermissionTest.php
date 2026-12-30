<?php

namespace Tests\Feature;

/**
 * The same recorded access, with literature switched to permissions: every
 * role must be able to do exactly what it can do today.
 */
class LiteratureStoreAccessByPermissionTest extends LiteratureStoreAccessTest
{
    private const FULFIL = ['literature-requests.committee', 'literature-requests.committee.edit', 'literature-requests.committee.update', 'literature-requests.archive',
        'literature-requests.pdf | own cart', 'literature-requests.pdf | other cart', 'literature-requests.pdf | own invoice', 'literature-requests.pdf | other invoice'];

    private const COMMITTEE_ORDERS = ['committee-literature.index', 'committee-literature.create', 'committee-literature.store', 'committee-literature.issue-slip',
        'committee-literature.show | own', 'committee-literature.show | other', 'committee-literature.acknowledge | own', 'committee-literature.acknowledge | other',
        'committee-literature.slip-pdf | own', 'committee-literature.slip-pdf | other'];

    /** The one planned change is that seeing the stock no longer includes reconciling it. */
    protected const PERMISSION_OPENS = [
        'view lit inventory' => ['lit.index', 'lit.damage'],
        'reconcile literature' => ['lit.reconciliation', 'lit.reconciliation.return'],
        'manage committee literature' => self::COMMITTEE_ORDERS,
        'fulfil literature requests' => self::FULFIL,
        'view group literature requests' => ['literature-requests.archive'],
        'manage literature requests' => [],
        'edit literature requests' => [],
        'approve literature requests' => [],
    ] + parent::PERMISSION_OPENS;

    protected function setUp(): void
    {
        parent::setUp();

        config(['access.by_permission' => ['literature']]);
    }
}
