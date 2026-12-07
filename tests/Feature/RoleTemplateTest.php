<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\RolePermission;
use App\Models\RoleTemplate;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserPermission;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Role templates (Haroon, 2026-12-06, Phase 3): one-click presets.
 * super_admin creates/edits templates; applying one to a user sets
 * their role, writes the role-level toggles for that role (so they
 * apply to EVERYONE with the role), and replaces that user's extra
 * rights with the template's grants. Seeded template: "Security Head".
 *
 * Conventions copied from RoleRightsTest: RefreshDatabase (phpunit.xml
 * SQLite in-memory), actingAs() per role, makeEmployee() / makeUser()
 * helpers (role is NOT mass-assignable - explicit assignment only).
 */
class RoleTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptSecurity;
    protected Shift $shift;
    protected Employee $adminEmployee;
    protected Employee $superAdminEmployee;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptSecurity = Department::create(['name' => 'Security']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $this->superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User', $this->deptLabs);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $this->superAdminEmployee, 'super_admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name, Department $dept): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        return $employee->fresh();
    }

    protected function makeUser(string $email, Employee $employee, string $role): User
    {
        $user = User::factory()->create([
            'name' => $employee->name,
            'email' => $email,
            'employee_id' => $employee->id,
        ]);
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function makeTemplate(string $name = 'Security Head'): RoleTemplate
    {
        $roleRights = [];
        foreach (RolePermission::toggleDefinitions('department_manager') as $key => $meta) {
            $roleRights[$key] = (bool) ($meta['default'] ?? false);
        }

        return RoleTemplate::create([
            'name' => $name,
            'role' => 'department_manager',
            'description' => 'Test template',
            'rights' => [
                'role' => $roleRights,
                'user' => ['view-leave-balances', 'view-audit-log', 'view-holidays-nav', 'view-reports'],
            ],
            'created_by' => $this->superAdminUser->id,
        ]);
    }

    public function test_seeded_security_head_template_has_the_exact_contents(): void
    {
        $this->seed(RoleTemplateSeeder::class);

        $template = RoleTemplate::where('name', 'Security Head')->firstOrFail();
        $this->assertSame('department_manager', $template->role);

        // Order-insensitive: the stored array follows the toggle
        // definition order, which is not part of the contract.
        $rights = $template->roleRights();
        ksort($rights);
        $expected = [
            'view-department-employees' => true,
            'approve-leaves' => true,
            'manage-punch-corrections' => true,
            'manage-shift-changes' => true,
            'security-roster' => true,
            'view-reports' => false,
            'file-overtime' => true,
            'view-leave-encashment' => true,
            'view-leave-balances' => false,
            'view-audit-log' => false,
            // Department directory (Haroon, 2026-12-06): the DM
            // default is ON, so the seeded template carries it too.
            'view-department-cards' => true,
        ];
        ksort($expected);
        $this->assertSame($expected, $rights);

        $this->assertSame(
            ['view-leave-balances', 'view-audit-log', 'view-holidays-nav', 'view-reports'],
            $template->userGrants()
        );
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(RoleTemplateSeeder::class);
        $this->seed(RoleTemplateSeeder::class);

        $this->assertSame(1, RoleTemplate::where('name', 'Security Head')->count());
    }

    public function test_only_super_admin_can_create_a_template(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('role-templates.store'), [
                'name' => 'Try',
                'role' => 'department_manager',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('role_templates', ['name' => 'Try']);
    }

    public function test_super_admin_can_create_a_template_from_the_form(): void
    {
        $this->actingAs($this->superAdminUser)
            ->post(route('role-templates.store', ['role' => 'department_manager']), [
                'name' => 'Night Head',
                'description' => 'For night duty heads',
                'role_rights' => [
                    'view-department-employees' => 1,
                    'approve-leaves' => 1,
                    'manage-punch-corrections' => 0,
                    'manage-shift-changes' => 0,
                    'security-roster' => 1,
                    'view-reports' => 0,
                    'file-overtime' => 1,
                    'view-leave-encashment' => 0,
                    'view-leave-balances' => 0,
                    'view-audit-log' => 0,
                ],
                'user_grants' => [
                    'view-leave-balances' => 1,
                    'view-audit-log' => 0,
                    'view-holidays-nav' => 0,
                    'view-reports' => 1,
                ],
            ])
            ->assertRedirect(route('role-rights.index'));

        $template = RoleTemplate::where('name', 'Night Head')->firstOrFail();
        $this->assertSame('department_manager', $template->role);
        $this->assertTrue($template->roleRights()['view-department-employees']);
        $this->assertFalse($template->roleRights()['manage-punch-corrections']);
        $this->assertSame(['view-leave-balances', 'view-reports'], $template->userGrants());
        $this->assertDatabaseHas('audit_logs', ['action' => 'role_template.created']);
    }

    public function test_apply_sets_role_grants_and_role_toggles_and_audits(): void
    {
        $template = $this->makeTemplate();

        $this->actingAs($this->superAdminUser)
            ->post(route('users.apply-template', $this->staffUser), [
                'template_id' => $template->id,
            ])
            ->assertRedirect(route('users.edit', $this->staffUser));

        // Role set on the login AND the linked employee record.
        $this->assertSame('department_manager', $this->staffUser->fresh()->role);
        $this->assertSame('department_manager', $this->staffEmployee->fresh()->role);

        // Role-level toggles written (visible to everyone with the role).
        $this->assertTrue(RolePermission::allowsForUser($this->staffUser, 'view-department-employees'));

        // Per-user grants landed exactly as the template says.
        $this->assertTrue(UserPermission::isGranted($this->staffUser->id, 'view-leave-balances'));
        $this->assertTrue(UserPermission::isGranted($this->staffUser->id, 'view-audit-log'));
        $this->assertTrue(UserPermission::isGranted($this->staffUser->id, 'view-holidays-nav'));
        $this->assertTrue(UserPermission::isGranted($this->staffUser->id, 'view-reports'));

        $this->assertDatabaseHas('audit_logs', ['action' => 'role_template.applied']);
    }

    public function test_apply_replaces_existing_grants(): void
    {
        // The staff user already holds an extra grant the template
        // does NOT include - applying must take it away.
        UserPermission::setGrants($this->staffUser->id, 'employee', ['view-department-employees' => true]);
        $this->assertTrue(UserPermission::isGranted($this->staffUser->id, 'view-department-employees'));

        $template = $this->makeTemplate();

        $this->actingAs($this->superAdminUser)
            ->post(route('users.apply-template', $this->staffUser), ['template_id' => $template->id])
            ->assertRedirect();

        // department_manager's checklist has no
        // view-department-employees key (it is a role-level right
        // for a Head), so the old grant is gone.
        $this->assertFalse(UserPermission::isGranted($this->staffUser->id, 'view-department-employees'));
        $this->assertTrue(UserPermission::isGranted($this->staffUser->id, 'view-leave-balances'));
    }

    public function test_apply_to_an_admin_target_is_refused(): void
    {
        $template = $this->makeTemplate();

        $this->actingAs($this->superAdminUser)
            ->post(route('users.apply-template', $this->adminUser), ['template_id' => $template->id])
            ->assertSessionHasErrors('template');

        $this->assertSame('admin', $this->adminUser->fresh()->role);
    }

    public function test_non_super_admin_cannot_apply_a_template(): void
    {
        $template = $this->makeTemplate();

        $this->actingAs($this->adminUser)
            ->post(route('users.apply-template', $this->staffUser), ['template_id' => $template->id])
            ->assertForbidden();

        $this->assertSame('employee', $this->staffUser->fresh()->role);
    }
}
