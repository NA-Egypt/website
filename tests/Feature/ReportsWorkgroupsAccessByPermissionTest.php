<?php

namespace Tests\Feature;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\Support\LiveRoles;

/**
 * The same recorded access with reports and workgroups switched to
 * permissions: every role must be able to do exactly what it can do today.
 */
class ReportsWorkgroupsAccessByPermissionTest extends ReportsWorkgroupsAccessTest
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['access.by_permission' => ['reports']]);

        // The one known difference has its own test; for the rest this person is given the permission.
        User::findOrFail($this->people[LiveRoles::NO_ROLE])->givePermissionTo('read reports before release day');
    }

    /** They wait for release day like groups do, and get the same list. */
    public function test_someone_with_no_role_reads_reports_before_release_day(): void
    {
        $nobody = User::factory()->create();

        $this->assertSame('no', $this->attempt($nobody, 'committee-reports.show | no committee | other, submitted'));
        $this->assertSame('yes', $this->attempt($nobody, 'committee-reports.show | no committee | other, released'));
        $this->assertSame('yes', $this->attempt($nobody, 'committee-reports.index | no committee | other, released'));
    }

    /** Now they do: each permission opens its part, for someone with no role and no committee. */
    public function test_no_permission_opens_anything_by_itself(): void
    {
        $opens = [
            'review committee reports' => [
                'committee-reports.index | no committee | other, submitted', 'committee-reports.show | no committee | other, submitted',
                'committee-reports.edit | no committee | other, submitted', 'committee-reports.update | no committee | other, draft',
                'committee-reports.approveAndSend | no committee | other, submitted', 'committee-reports.returnToDraft | no committee | other, submitted',
                'api.v1.committee-reports.index | no committee | other, submitted', 'api.v1.committee-reports.update | no committee | other, draft',
            ],
            'manage reports archive' => [
                'committee-reports.archive.onedriveConnect | no committee', 'committee-reports.archive.onedriveToken | no committee',
                'committee-reports.archive.sync | no committee', 'committee-reports.archive.upload | no committee', 'committee-reports.archive.createFolder | no committee',
                'committee-reports.archive.rename | no committee', 'committee-reports.archive.delete | no committee',
            ],
            'read reports before release day' => ['committee-reports.show | no committee | other, submitted'],
            'manage workgroups' => ['workgroup.index | committee', 'workgroup.store | committee | own', 'workgroup.update | committee | child', 'workgroup.destroy | committee | child'],
        ];
        // Reviewing includes reading early.
        $also = ['review committee reports' => $opens['read reports before release day']];

        foreach (array_keys($opens) as $permission) {
            $user = User::factory()->create();
            $user->givePermissionTo(Permission::findByName($permission, 'web'));
            $expected = $actual = [];
            foreach ($opens as $cases) {
                foreach ($cases as $case) {
                    $expected[$case] = in_array($case, [...$opens[$permission], ...$also[$permission] ?? []], true) ? 'yes' : 'no';
                    $actual[$case] = $this->attempt($user, $case);
                }
            }
            $this->assertSame($expected, $actual, $permission);
        }
    }

    /** Which workgroup it is still depends on the committee the person runs. */
    public function test_managing_workgroups_does_not_reach_another_committees_workgroup(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('manage workgroups');

        foreach (['show', 'edit', 'update', 'destroy'] as $page) {
            $this->assertSame('no', $this->attempt($user, "workgroup.$page | committee | other child"));
        }
    }
}
